<?php
/**
 * Every way into the bucket with the kernel, against the stand-in for S3. Run in the root of an installation:
 * php extension/exp_matrix/tests/pathtest.php
 * Reads the database, writes nothing to it: content is played by stand-ins.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
if ( function_exists( 'posix_geteuid' ) && posix_geteuid() === 0 )
    $_SERVER['argv'][] = '--allow-root-user';
require_once 'autoload.php';
$ext = dirname( __DIR__ );
foreach ( array( 'classes/expmatrixupload.php', 'classes/expmatrixrename.php', 'datatypes/expmatrix/expmatrixtype.php', 'eventtypes/event/expmatrixrename/expmatrixrenametype.php',
                 'classes/expmatrixserverfunctions.php', 'autoloads/expmatrixtemplatefunctions.php', 'tests/harness.php' ) as $file )
    require_once "$ext/$file";
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
$script->startup();
error_reporting( E_ALL );             // startup() leaves out what PHP calls deprecated
$script->initialize();

class expMatrixTestAttribute extends eZContentObjectAttribute
{
    public $f;
    public $error = '';
    public $stored = 0;
    public function __construct( array $f ) { $this->f = $f + array( 'id' => 987654321, 'version' => 2, 'data_text' => '', 'data_int' => 0, 'data_float' => 0, 'data_type_string' => 'expmatrix',
                                                                     'contentobject_id' => 0, 'object_version' => null, 'object' => null ); }
    public function attribute( $name, $noFunction = false ) { return $this->f[$name] ?? null; }
    public function hasAttribute( $name ) { return isset( $this->f[$name] ); }
    public function setAttribute( $name, $value ) { $this->f[$name] = $value; }
    public function contentClassAttribute() { return new expMatrixTestClassAttribute(); }
    public function validateIsRequired() { return !empty( $this->f['required'] ); }
    public function setValidationError( ...$a ) { $this->error = $a[0]; }
    public function store( $fieldFilters = null ) { $this->stored++; }
}
class expMatrixTestClassAttribute
{
    public function attribute( $name ) { return $name === 'data_int1' ? 1 : ''; }
}
class expMatrixTestVersion
{
    public $n;
    public $status;
    public function __construct( $n, $status ) { $this->n = $n; $this->status = $status; }
    public function attribute( $name ) { return $name === 'version' ? $this->n : $this->status; }
}
class expMatrixTestObject extends eZContentObject
{
    public $maps;
    public function __construct( array $maps ) { $this->maps = $maps; }
    public function attribute( $name, $noFunction = false ) { return array( 'id' => 0, 'current_version' => 3, 'status' => 1 )[$name] ?? null; }
    public function availableLanguages() { return array_keys( $this->maps ); }
    public function versions( $asObject = true, $parameters = array() ) { return array( new expMatrixTestVersion( 1, 3 ), new expMatrixTestVersion( 2, 3 ), new expMatrixTestVersion( 3, 1 ), new expMatrixTestVersion( 4, 0 ) ); }
    public function fetchDataMap( $version = false, $language = false ) { return $this->maps[$language][$version === 2 ? 'old' : 'new']; }
}

$t = new expMatrixTestHarness();
$local = "$t->dir/upload.txt";
file_put_contents( $local, 'hello world' );
$http = eZHTTPTool::instance();
$type = new expMatrixType();
$settings = function ( $access, array $more = array() ) use ( $t ) {
    expMatrixClient::$testSettings = $more + $t->settings( $access ) + array( 'DownloadLinks' => 'public', 'AllowedFileExtensions' => array( '*' ), 'FileSizeLimit' => 10, 'RenameAttributeIdentifier' => 'renamed' );
};
$nothing = function ( $what, $condition ) use ( $t ) {
    $sent = count( $t->requests() );
    $t->ok( "$what, 0 requests", $condition && $sent === 0, "$sent requests" );
};
$choose = function ( $name, $size = 11, $error = 0 ) use ( $local ) {
    $field = 'ContentObjectAttribute_expmatrix_file_987654321';
    unset( $GLOBALS["eZHTTPFile-$field"], $_FILES[$field] );
    if ( $name !== null )
        $_FILES[$field] = array( 'name' => $name, 'type' => 'text/plain', 'tmp_name' => $local, 'error' => $error, 'size' => $size );
};
$post = function ( $path ) use ( $http ) { $http->setPostVariable( 'ContentObjectAttribute_expmatrix_path_987654321', $path ); };
$save = function ( $attribute ) use ( $type, $http ) {
    $valid = $type->validateObjectAttributeHTTPInput( $http, 'ContentObjectAttribute', $attribute ) === eZInputValidator::STATE_ACCEPTED;
    $type->fetchObjectAttributeHTTPInput( $http, 'ContentObjectAttribute', $attribute );
    return $valid;
};
$map = function ( $path, $flag = 0 ) {
    return array( 'file' => new expMatrixTestAttribute( array( 'data_text' => $path ) ), 'renamed' => new expMatrixTestAttribute( array( 'data_type_string' => 'ezboolean', 'data_int' => $flag ) ) );
};

// ---- WriteAccess=disabled: every path
$settings( 'disabled' );
$t->seed( 'Media/old.txt', 'an old file' );
$t->seed( 'x-uploads-test/old.txt', 'an old file' );
$t->requests();
$post( '' );
$choose( 'a.txt' );
$a = new expMatrixTestAttribute( array() );
$valid = $save( $a );
$nothing( 'disabled: upload in the edit form is refused with a message', !$valid && $a->error !== '' && $a->f['data_text'] === '' );
$choose( null );
$nothing( 'disabled: the upload library', expMatrixUpload::upload( $local, 'x-uploads-test/a.txt', false, true ) !== '' );
$t->ok( 'disabled: the local file stays although it was to be removed', is_file( $local ) );
$_SERVER['REQUEST_METHOD'] = 'POST';
$answer = expMatrixServerFunctions::form( array( 987654321, 1 ) );
$nothing( 'disabled: no signed form', isset( $answer['error'] ) && !isset( $answer['fields'] ) );
$op = new expMatrixTemplateFunctions();
foreach ( array( 'aws_s3_policydoc64', 'aws_s3_sigpolicydoc' ) as $name )
{
    $value = null;
    $op->modify( null, $name, array(), '', '', $value, array( 'policydoc' => 'x' ) );
    $nothing( "the old operator $name signs nothing", $value === '' );
}
$object = new expMatrixTestObject( array( 'eng-US' => array( 'old' => $map( 'x-uploads-test/old.txt' ), 'new' => $map( 'x-uploads-test/new.txt' ) ) ) );
$lines = expMatrixRename::run( $object );
$t->ok( 'disabled: a rename writes nothing and the content points to the old file again', $t->writes() === 0 && $object->maps['eng-US']['new']['file']->f['data_text'] === 'x-uploads-test/old.txt' && strpos( $lines[0], 'failed' ) !== false, implode( $lines ) );
$run = function ( $file, array $arguments ) use ( $t, $ext ) {
    $command = array_merge( array( PHP_BINARY, "$ext/tests/runscript.php", "$ext/$file", json_encode( expMatrixClient::$testSettings ) ), $arguments, array( '--allow-root-user' ) );
    exec( implode( ' ', array_map( 'escapeshellarg', $command ) ) . ' 2>&1', $output, $code );
    return array( $code, implode( "\n", $output ) );
};
$list = "$t->dir/list.txt";
file_put_contents( $list, "$t->endpoint/fake-bucket/Media/old.txt 1\n" );
$scripts = array( 'upload.php' => array( "--file=$local", '--subdirectory=x-uploads-test/' ),
                  'upload-url.php' => array( "--url=$t->endpoint/fake-bucket/Media/old.txt", '--subdirectory=x-uploads-test/', "--storage-dir=$t->dir/import" ),
                  'upload-list.php' => array( "--list=$list", '--subdirectory=x-uploads-test/', "--storage-dir=$t->dir/import" ),
                  'upload-list-new.php' => array( "--list=$list", '--subdirectory=x-uploads-test/', "--storage-dir=$t->dir/import" ),
                  'rename-file.php' => array( '--old-path=x-uploads-test/old.txt', '--new-path=x-uploads-test/new2.txt', '--delete-old' ),
                  'rename.php' => array( '--parent-node=1', '--min=1' ),
                  'sizes.php' => array() );
foreach ( $scripts as $name => $arguments )
{
    list( $code, $output ) = $run( "bin/php/$name", $arguments );
    $writes = $t->writes();
    $clean = !preg_match( '/(Fatal|Warning|Deprecated|Parse error|Uncaught)/', $output );
    $t->ok( "disabled: $name writes nothing and runs without PHP errors", $writes === 0 && $clean && ( $code === 1 || in_array( $name, array( 'rename.php', 'sizes.php' ) ) ), "exit $code, $writes writes\n$output" );
}
list( $code, $output ) = $run( 'cronjobs/expmatrixrename.php', array() );
$t->ok( 'disabled: the cronjob writes nothing and runs without PHP errors', $t->writes() === 0 && !preg_match( '/(Fatal|Warning|Deprecated|Parse error|Uncaught)/', $output ), $output );

// ---- WriteAccess=prefix: the edit form
$settings( 'prefix' );
$choose( 'My report (final).txt' );
$a = new expMatrixTestAttribute( array() );
$t->requests();
$t->ok( 'upload in the edit form', $save( $a ) && preg_match( '#^x-uploads-test/My_report_final_.txt\z#', $a->f['data_text'] ) && $t->stored( $a->f['data_text'] ) === 'hello world', $a->error . ' ' . $a->f['data_text'] );
$t->ok( '... stores the size', $a->f['data_int'] === 11 && $a->f['data_float'] === 11.0 && $t->writes() === 1 );
foreach ( array( 'evil.php', 'evil.php.jpg', 'page.HTML', 'x.svg', '.htaccess' ) as $name )
{
    $choose( $name );
    $a = new expMatrixTestAttribute( array() );
    $nothing( "upload of $name is refused", !$save( $a ) && $a->error !== '' );
}
$choose( 'big.txt', 20000 );
$a = new expMatrixTestAttribute( array() );
$nothing( 'upload above FileSizeLimit is refused', !$save( $a ) && $a->error !== '' );
// one piece: the smallest of OnePieceLimit, FileSizeLimit, the class (1 MB here) and PHP
foreach ( array( 'below OnePieceLimit' => array( 5, 10, 5119, true ), 'at OnePieceLimit' => array( 5, 10, 5120, true ), 'above OnePieceLimit' => array( 5, 10, 5121, false ), 'no OnePieceLimit' => array( 0, 10, 10240, true ),
                 'at the limit of the class' => array( 1500, 4096, 1048576, true ), 'above the limit of the class, below OnePieceLimit' => array( 1500, 4096, 1048577, false ) ) as $what => $case )
{
    $settings( 'prefix', array( 'OnePieceLimit' => $case[0], 'FileSizeLimit' => $case[1] ) );
    $choose( 'limit.txt', $case[2] );
    $a = new expMatrixTestAttribute( array() );
    $saved = $save( $a );
    $t->ok( "a file in one piece, $what: " . ( $case[3] ? 'taken' : 'refused, says the largest size, writes nothing' ), $saved === $case[3] && $t->writes() === (int)$case[3] && ( $case[3] || strpos( $a->error, 'largest size' ) !== false ), $a->error );
}
$settings( 'prefix' );
if ( expMatrixFiles::phpLimit() < 20971520 )
    echo "NOT RUN: the size of parts, PHP takes less than 20 MB here (upload_max_filesize, post_max_size)\n";
else
    foreach ( array( 0 => 8388608, 20480 => 8388608, 5184 => 5242880, 5183 => 0, 100 => 0 ) as $limit => $size )
    {
        $settings( 'prefix', array( 'OnePieceLimit' => $limit, 'FileSizeLimit' => 1048576 ) );
        $t->ok( "OnePieceLimit=$limit: " . ( $size ? "parts of $size bytes, files up to 1 GB" : 'no parts, no file above it' ), expMatrixParts::partSize() === $size && expMatrixParts::maxSize() === ( $size ? 1073741824 : $limit * 1024 ), expMatrixParts::partSize() . ' ' . expMatrixParts::maxSize() );
    }
$settings( 'prefix' );
$t->requests();
$choose( 'a.txt', 0, UPLOAD_ERR_INI_SIZE );
$nothing( 'upload above the limit of PHP is refused with a message', !$save( $a ) && $a->error !== '' );
$choose( null );

// ---- the path field
$post( 'Media/old.txt' );
$a = new expMatrixTestAttribute( array() );
$t->ok( 'an existing path is accepted, with its size', $save( $a ) && $a->f['data_text'] === 'Media/old.txt' && $a->f['data_int'] === 11 );
$t->requests();
$content = $type->objectAttributeContent( new expMatrixTestAttribute( array( 'data_text' => 'Media/old.txt' ) ) );
$nothing( 'showing content never asks S3, also without a size', $content === 'Media/old.txt' );
$t->ok( 'title() works', $type->title( $a ) === 'Media/old.txt' );
foreach ( array( '/Media/a.txt', 'Media/../a.txt', 'Media//a.txt', 'Media/' ) as $path )
{
    $post( $path );
    $a = new expMatrixTestAttribute( array( 'data_text' => 'Media/old.txt', 'data_int' => 11 ) );
    $nothing( "the path $path is refused and not stored", !$save( $a ) && $a->f['data_text'] === 'Media/old.txt' );
}
$post( '' );
$a = new expMatrixTestAttribute( array( 'required' => true ) );
$t->ok( 'input required', !$save( $a ) );
$settings( 'prefix', array( 'DownloadLinks' => 'signed' ) );
$anonymous = eZUser::fetch( eZUser::anonymousId() );
eZUser::setCurrentlyLoggedInUser( $anonymous, $anonymous->attribute( 'contentobject_id' ), eZUser::NO_SESSION_REGENERATE );
$post( 'Media/old.txt' );
$a = new expMatrixTestAttribute( array() );
$t->ok( 'signed links: a user without the policy cannot point to an existing file', !$save( $a ) && $a->f['data_text'] === '' );
$post( 'Media/new name.txt' );
$t->ok( 'signed links: ... but can enter a new name', $save( $a ) && $a->f['data_text'] === 'Media/new name.txt' );
$t->ok( 'signed links: the page links to the view, not to the bucket', strpos( expMatrixFiles::link( $a ), 'expmatrix/download/987654321/2' ) !== false && strpos( expMatrixFiles::link( $a ), 'Signature' ) === false );
$settings( 'prefix' );
$t->ok( 'public links: the address of the file as before', expMatrixFiles::link( $a ) === "$t->endpoint/fake-bucket/Media/new%20name.txt" );
$a = new expMatrixTestAttribute( array() );
expMatrixFiles::setSize( $a, 5000000000 );
$t->ok( 'a size above 2 GB', $a->f['data_float'] === 5000000000.0 && $a->f['data_int'] === 2147483647 );

// ---- rename
$object = function ( $old, $new, $old2 = null, $new2 = null ) use ( $map ) {
    $maps = array( 'eng-US' => array( 'old' => $map( $old ), 'new' => $map( $new ) ) );
    if ( $old2 !== null )
        $maps['ger-DE'] = array( 'old' => $map( $old2 ), 'new' => $map( $new2 ) );
    return new expMatrixTestObject( $maps );
};
$path = function ( $o, $l = 'eng-US' ) { return $o->maps[$l]['new']['file']->f['data_text']; };
$flag = function ( $o, $l = 'eng-US' ) { return $o->maps[$l]['new']['renamed']->f['data_int']; };
$o = $object( 'x-uploads-test/old.txt', 'x-uploads-test/new.txt', 'x-uploads-test/old.txt', 'x-uploads-test/new.txt' );
$t->requests();
expMatrixRename::run( $o );
$t->ok( 'rename: copied once for two languages, old file stays, flag set in both', $t->stored( 'x-uploads-test/new.txt' ) === 'an old file' && $t->stored( 'x-uploads-test/old.txt' ) !== null
    && $flag( $o ) === 1 && $flag( $o, 'ger-DE' ) === 1 && $t->writes() === 1 );
$t->seed( 'x-uploads-test/taken.txt', 'something else' );
$t->requests();
$o = $object( 'x-uploads-test/old.txt', 'x-uploads-test/taken.txt' );
expMatrixRename::run( $o );
$t->ok( 'rename onto an existing file: that file is chosen, nothing is overwritten', $t->stored( 'x-uploads-test/taken.txt' ) === 'something else' && $path( $o ) === 'x-uploads-test/taken.txt' && $t->writes() === 0 );
foreach ( array( array( 'Media/old.txt', 'Media/new.txt' ), array( 'Media/old.txt', 'x-uploads-test/n.txt' ), array( 'x-uploads-test/old.txt', 'Media/n.txt' ) ) as $names )
{
    $o = $object( $names[0], $names[1] );
    $lines = expMatrixRename::run( $o );
    $t->ok( "rename $names[0] -> $names[1] is refused, the content keeps the old path", $t->writes() === 0 && $path( $o ) === $names[0] && $flag( $o ) === 0 && strpos( $lines[0], 'only files below' ) !== false );
}
$t->behave( 'copyerror' );
$o = $object( 'x-uploads-test/old.txt', 'x-uploads-test/never.txt' );
expMatrixRename::run( $o );
$t->ok( 'rename: S3 fails, the content keeps the old path', $path( $o ) === 'x-uploads-test/old.txt' && $flag( $o ) === 0 );
$t->behave( '' );
$o = $object( 'x-uploads-test/gone.txt', 'x-uploads-test/gone2.txt' );
$t->ok( 'rename: no file at all, the content is left as entered', strpos( expMatrixRename::run( $o )[0], 'missing' ) !== false && $path( $o ) === 'x-uploads-test/gone2.txt' );
$settings( 'prefix', array( 'DeleteAfterRename' => 'enabled' ) );
$o = $object( 'x-uploads-test/old.txt', 'x-uploads-test/new5.txt' );
expMatrixRename::run( $o );
$t->ok( 'DeleteAfterRename=enabled does not delete a file of somebody else', $t->stored( 'x-uploads-test/old.txt' ) !== null && $t->stored( 'x-uploads-test/new5.txt' ) !== null );
$o = $object( 'x-uploads-test/new5.txt', 'x-uploads-test/new6.txt' );
expMatrixRename::run( $o );
$t->ok( 'DeleteAfterRename=enabled deletes an own file nothing points to', $t->stored( 'x-uploads-test/new5.txt' ) === null && $t->stored( 'x-uploads-test/new6.txt' ) === 'an old file' );
$event = new expMatrixRenameType();
class expMatrixTestProcess { public function attribute( $n ) { return array( 'object_id' => 999999999, 'version' => 1 ); } }
$t->ok( 'the workflow event loads and copes with a missing object', $event->attribute( 'type_string' ) === 'event_expmatrixrename' && $event->execute( new expMatrixTestProcess(), null ) === eZWorkflowType::STATUS_WORKFLOW_CANCELLED );

// ---- scripts with WriteAccess=prefix
$settings( 'prefix' );
list( $code, $output ) = $run( 'bin/php/upload.php', $scripts['upload.php'] );
$t->ok( 'upload.php uploads', $code === 0 && $t->stored( 'x-uploads-test/upload.txt' ) === 'hello world', $output );
list( $code, $output ) = $run( 'bin/php/upload.php', $scripts['upload.php'] );
$t->ok( '... and does not overwrite the second time', $code === 1 && strpos( $output, 'exists already' ) !== false, $output );
list( $code, $output ) = $run( 'bin/php/upload.php', array( "--file=$local", '--subdirectory=Media/' ) );
$t->ok( '... nor write outside of the prefix', $code === 1 && $t->stored( 'Media/upload.txt' ) === null, $output );
list( $code, $output ) = $run( 'bin/php/rename-file.php', $scripts['rename-file.php'] );
$t->ok( 'rename-file.php copies and leaves the old file', $code === 0 && $t->stored( 'x-uploads-test/new2.txt' ) !== null && $t->stored( 'x-uploads-test/old.txt' ) !== null, $output );
list( $code, $output ) = $run( 'bin/php/upload-url.php', array( "--url=$t->endpoint/fake-bucket/none.txt", '--subdirectory=x-uploads-test/', "--storage-dir=$t->dir/import" ) );
$t->ok( 'a 404 page is not uploaded as a file', $code === 1 && $t->stored( 'x-uploads-test/none.txt' ) === null, $output );

$result = $t->finish();
$script->shutdown( $result );
