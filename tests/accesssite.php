<?php
/**
 * The site accesstest.php and filetest.php work with: a class, sections, users, roles and content in a throwaway installation,
 * and browsers that sign in over HTTP. Included by them, with $script not made yet.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once 'autoload.php';
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
error_reporting( E_ALL );             // startup() leaves out what PHP calls deprecated
$options = $script->getOptions( '[throwaway][url:][public-url:][fake:][s3-down]', '', array() );
$script->initialize();
require_once dirname( __DIR__ ) . '/classes/expmatrixmanager.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixmigration.php';
if ( !$options['throwaway'] || !$options['url'] || !is_dir( (string)$options['fake'] ) || parse_url( (string)expMatrixClient::setting( 'Endpoint' ), PHP_URL_HOST ) !== '127.0.0.1' )
{
    fwrite( STDERR, "Only for a throwaway installation with the stand-in for S3; see the head of accesstest.php\n" );
    $script->shutdown( 2 );
}

$count = 0;
$failed = 0;
$ok = function ( $what, $condition, $more = '' ) use ( &$count, &$failed ) {
    $count++;
    $failed += $condition ? 0 : 1;
    echo ( $condition ? 'PASS ' : 'FAIL ' ) . $what . ( $condition ? '' : ': ' . substr( preg_replace( '/\s+/', ' ', (string)$more ), 0, 300 ) ) . "\n";
};
$seed = function ( $key, $body, array $headers = array() ) use ( $options ) {
    $file = $options['fake'] . '/' . hash( 'sha256', $key );
    file_put_contents( "$file.body", $body );
    file_put_contents( "$file.json", json_encode( array( 'key' => $key, 'size' => strlen( $body ), 'etag' => '"' . md5( $body ) . '"', 'headers' => (object)$headers ) ) );
};
$inBucket = function ( $key ) use ( $options ) { return is_file( $options['fake'] . '/' . hash( 'sha256', $key ) . '.json' ); };
$writes = function () use ( $options ) {
    $n = 0;
    foreach ( file( $options['fake'] . '/requests.log' ) as $line )
        $n += in_array( json_decode( $line, true )['method'], array( 'GET', 'HEAD' ), true ) ? 0 : 1;
    return $n;
};

/** One browser: its cookies, its answers */
class expMatrixTestBrowser
{
    public static $url;
    public static $seen = '';
    private $curl;
    public $token = '';
    private $base;

    /** @param string $base another siteaccess than the one of --url */
    public function __construct( $login = '', $base = '' )
    {
        $this->base = $base;
        $this->curl = curl_init();
        curl_setopt_array( $this->curl, array( CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 120 ) );
        if ( $login !== '' )
            $this->ask( 'user/login', array( 'Login' => $login, 'Password' => 'Matrix-Test-1!', 'LoginButton' => 'Login' ) );
    }

    /** @return array status, headers (lower case), body, location */
    public function ask( $path, $post = null, $token = true )
    {
        if ( is_array( $post ) && $token && $this->token !== '' )
            $post['ezxform_token'] = $this->token;
        $files = is_array( $post ) && array_filter( $post, 'is_object' );
        curl_setopt_array( $this->curl, array( CURLOPT_URL => ( $this->base ?: self::$url ) . '/' . $path, CURLOPT_HTTPGET => $post === null ) );
        if ( $post !== null )
            curl_setopt( $this->curl, CURLOPT_POSTFIELDS, $files ? $post : http_build_query( $post ) );
        $answer = (string)curl_exec( $this->curl );
        $size = curl_getinfo( $this->curl, CURLINFO_HEADER_SIZE );
        $headers = strtolower( substr( $answer, 0, $size ) );
        $body = substr( $answer, $size );
        if ( preg_match( '/id="ezxform_token_js"[^>]*title="([^"]+)"|name="csrf-token" content="([^"]+)"/', $body, $m ) )
            $this->token = end( $m );
        self::$seen .= $headers . $body;
        return array( 'status' => curl_getinfo( $this->curl, CURLINFO_RESPONSE_CODE ), 'headers' => $headers, 'body' => $body,
                      'location' => preg_match( '/^Location: (\S+)/mi', substr( $answer, 0, $size ), $m ) ? $m[1] : '' );
    }
}
expMatrixTestBrowser::$url = rtrim( $options['url'], '/' );
$signed = function ( array $a ) { return $a['status'] === 302 && strpos( $a['location'], 'X-Amz-Signature=' ) !== false; };

// ---- with the stand-in stopped, as the administrator "admin" / "publish": what a page says then
if ( $options['s3-down'] )
{
    $browser = new expMatrixTestBrowser();
    $browser->ask( 'user/login', array( 'Login' => 'admin', 'Password' => 'publish', 'LoginButton' => 'Login' ) );
    foreach ( array( 'files', 'file/' . expMatrixManager::encode( 'uploads/a.txt' ), 'preview/' . expMatrixManager::encode( 'uploads/a.png' ) ) as $url )
    {
        $a = $browser->ask( "expmatrix/$url" );
        $ok( "S3 does not answer, $url: no address, bucket name or key in the page", strpos( $a['body'], parse_url( expMatrixClient::setting( 'Endpoint' ), PHP_URL_PORT ) . '' ) === false
             && strpos( $a['body'], expMatrixClient::setting( 'Bucket' ) ) === false && strpos( $a['body'], expMatrixClient::setting( 'Key' ) ) === false && ( $a['status'] === 404 || strpos( $a['body'], 'did not answer' ) !== false ), $a['status'] );
    }
    echo $failed ? "FAIL $failed of $count\n" : "PASS all $count\n";
    $script->shutdown( $failed ? 1 : 0 );
}

/** The end of a test file */
$finish = function () use ( &$count, &$failed, $script, $ok ) {
    $seen = expMatrixTestBrowser::$seen;
    $secret = (string)expMatrixClient::setting( 'SecretKey' );
    $ok( 'the secret key is in no answer', $seen !== '' && $secret !== '' && strpos( $seen, strtolower( $secret ) ) === false && strpos( $seen, $secret ) === false );
    echo ( $failed ? "FAIL $failed of $count" : "PASS all $count" ) . ' (PHP ' . PHP_VERSION . ', ' . eZDB::instance()->databaseName() . ")\n";
    $script->shutdown( $failed ? 1 : 0 );
};
/** A new draft of an object, made by a user: its version and its attributes */
$draft = function ( $object, $user ) {
    eZUser::setCurrentlyLoggedInUser( $user, $user->attribute( 'contentobject_id' ) );
    $version = $object->createNewVersionIn( 'eng-US' );
    $version->setAttribute( 'status', eZContentObjectVersion::STATUS_DRAFT );
    $version->store();
    foreach ( $version->dataMap() as $identifier => $a )
        $map[$identifier] = $a;
    return array( $version, $map );
};

// ---- the site
$db = eZDB::instance();
$run = substr( bin2hex( random_bytes( 4 ) ), 0, 6 );
$admin = eZUser::fetchByName( 'admin' );
eZUser::setCurrentlyLoggedInUser( $admin, $admin->attribute( 'contentobject_id' ) );
$section = new eZSection( array( 'name' => "Closed $run", 'identifier' => "closed_$run", 'navigation_part_identifier' => 'ezcontentnavigationpart' ) );
$section->store();
$class = eZContentClass::create( $admin->attribute( 'contentobject_id' ), array( 'identifier' => "matrix_$run", 'name' => 'Matrix test', 'contentobject_name' => '<title>', 'version' => 0 ) );
$class->store();
$attributes = array();
foreach ( array( array( 'title', 'ezstring' ), array( 'file', 'expmatrix' ) ) as $i => $row )
{
    $a = eZContentClassAttribute::create( $class->attribute( 'id' ), $row[1], array( 'identifier' => $row[0], 'name' => $row[0], 'placement' => $i + 1, 'version' => 0 ) );
    $a->dataType()->initializeClassAttribute( $a );
    $attributes[] = $a;
}
$class->storeDefined( $attributes );
eZContentClassClassGroup::create( $class->attribute( 'id' ), 0, 1, 'Content' )->store();

$role = function ( $name, array $policies ) use ( $run ) {
    $role = eZRole::create( "$name $run" );
    $role->store();
    foreach ( $policies as $policy )
        $role->appendPolicy( $policy[0], $policy[1], isset( $policy[2] ) ? $policy[2] : array() );
    return $role;
};
$user = function ( $name, array $roles ) use ( $run ) {
    $object = eZContentFunctions::createAndPublishObject( array( 'creator_id' => 14, 'class_identifier' => 'user', 'parent_node_id' => (int)eZINI::instance()->variable( 'UserSettings', 'DefaultUserPlacement' ),
        'attributes' => array( 'first_name' => $name, 'last_name' => 'Test' ) ) );
    $user = eZUser::fetch( $object->attribute( 'id' ) );
    if ( !$user )
        $user = eZUser::create( $object->attribute( 'id' ) );
    $user->setInformation( $object->attribute( 'id' ), "$name$run", "$name$run@example.com", 'Matrix-Test-1!', 'Matrix-Test-1!' );
    $user->store();
    eZUserSetting::create( $object->attribute( 'id' ), 1 )->store();
    foreach ( $roles as $role )
        $role->assignToUser( $object->attribute( 'id' ) );
    return $user;
};
$open = array( 'Section' => array( 1 ) );
$login = array( 'user', 'login' );
$memberRole = $role( 'Member', array( $login, array( 'content', 'read', $open ) ) );
$editorRole = $role( 'Editor', array( $login, array( 'content', 'read', $open ), array( 'content', 'create', $open ), array( 'content', 'edit', $open ), array( 'content', 'versionread', $open ), array( 'ezjscore', 'call' ) ) );
$readerRole = $role( 'Bucket reader', array( $login, array( 'content', 'read', $open ), array( 'expmatrix', 'read' ) ) );
$member = $user( 'member', array( $memberRole ) );
$editor = $user( 'editor', array( $editorRole ) );
$other = $user( 'other', array( $editorRole ) );
$reader = $user( 'reader', array( $readerRole ) );
$boss = $user( 'boss', array( $role( 'All', array( array( '*', '*' ) ) ) ) );
$anonymousRole = $role( 'Visitor', array( $login, array( 'content', 'read', $open ) ) );
$anonymousRole->assignToUser( eZUser::anonymousId() );
eZUser::purgeUserCacheByAnonymousId();
eZCache::clearByID( array( 'user_info_cache' ) );

$seed( "uploads/$run/open.pdf", '%PDF open' );
$seed( "uploads/$run/closed.pdf", '%PDF closed' );
$seed( "uploads/$run/other.pdf", '%PDF of nobody' );
$make = function ( $title, $key, $sectionID ) use ( $class, $admin ) {
    // a command that runs for a limited user is asked about the path, so the administrator makes the content
    $before = eZUser::currentUser();
    eZUser::setCurrentlyLoggedInUser( $admin, $admin->attribute( 'contentobject_id' ), eZUser::NO_SESSION_REGENERATE );
    $object = eZContentFunctions::createAndPublishObject( array( 'creator_id' => 14, 'class_identifier' => $class->attribute( 'identifier' ), 'parent_node_id' => 2, 'section_id' => $sectionID, 'attributes' => array( 'title' => $title, 'file' => $key ) ) );
    $object = eZContentObject::fetch( $object->attribute( 'id' ) );
    $object->setAttribute( 'section_id', $sectionID );
    $object->store();
    eZUser::setCurrentlyLoggedInUser( $before, $before->attribute( 'contentobject_id' ), eZUser::NO_SESSION_REGENERATE );
    return $object;
};
$openObject = $make( 'Open', "uploads/$run/open.pdf", 1 );
$closedObject = $make( 'Closed', "uploads/$run/closed.pdf", $section->attribute( 'id' ) );
$path = function ( $object, $name = 'file' ) { $a = $object->dataMap()[$name]; return 'expmatrix/download/' . $a->attribute( 'id' ) . '/' . $a->attribute( 'version' ); };

$anonymous = new expMatrixTestBrowser();
$browsers = array( 'visitor' => $anonymous, 'member' => new expMatrixTestBrowser( "member$run" ), 'editor' => new expMatrixTestBrowser( "editor$run" ),
                   'reader' => new expMatrixTestBrowser( "reader$run" ), 'administrator' => new expMatrixTestBrowser( "boss$run" ) );
foreach ( $browsers as $name => $browser )
    $browser->ask( '' );
$ok( 'signed in', $browsers['editor']->token !== '' && $browsers['administrator']->token !== '', 'no form token' );

