<?php
/**
 * Which file a path in content may give out, and what happens to files and content on rename, delete, import and upload.
 *
 * ONLY for a throwaway installation, set up as for accesstest.php (see its head), and:
 * - a second siteaccess that differs only in expmatrix.ini DownloadLinks=public: --public-url
 * - for the path that arrives in a web request: tests/matrixprobe copied to extension/matrixprobe and active; without it that part is
 *   left out and said so
 *   php extension/exp_matrix/tests/filetest.php --throwaway --url=... --public-url=... --fake=... --allow-root-user
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require __DIR__ . '/accesssite.php';

require_once dirname( __DIR__ ) . '/classes/expmatrixrename.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixupload.php';
require_once dirname( __DIR__ ) . '/autoloads/expmatrixtemplatefunctions.php';
$plain = rtrim( (string)$options['public-url'], '/' );
$row = function ( $object ) {
    eZContentObject::clearCache();          // the web server changed it, not this process
    $a = eZContentObject::fetch( $object->attribute( 'id' ), true )->dataMap()['file'];
    return eZContentObjectAttribute::fetch( $a->attribute( 'id' ), $a->attribute( 'version' ), false );
};
$view = function ( $object ) use ( $row ) { $a = $row( $object ); return 'expmatrix/download/' . $a['id'] . '/' . $a['version']; };
$marked = function ( $object ) use ( $row ) { return (float)$row( $object )['data_float'] < 0; };
/** A user saves a path with the edit form and publishes */
$edit = function ( $object, $key, $browser, $user, array $more = array(), $button = 'PublishButton' ) use ( $draft ) {
    list( $version, $map ) = is_array( $object ) ? $object : $draft( eZContentObject::fetch( $object->attribute( 'id' ), true ), $user );
    $id = $map['file']->attribute( 'id' );
    $t = $map['title']->attribute( 'id' );
    $post = array( 'ContentObjectAttribute_id' => array( $t, $id ), "ContentObjectAttribute_ezstring_data_text_$t" => 'P', "ContentObjectAttribute_expmatrix_path_$id" => $key, $button => '1' );
    foreach ( $more as $name )
        $post["ContentObjectAttribute_expmatrix_{$name}_$id"] = '1';
    return $browser->ask( 'content/edit/' . $version->attribute( 'contentobject_id' ) . '/' . $version->attribute( 'version' ) . '/eng-US', $post );
};
/** Nobody gets a signed address, neither the editor nor a visitor nor the administrator */
$closed = function ( $what, $object ) use ( $browsers, $view, $signed, $ok, $row ) {
    foreach ( array( 'editor', 'visitor', 'administrator' ) as $name )
        $ok( "$what, $name: no signed address", !$signed( $browsers[$name]->ask( $view( $object ) ) ), json_encode( $row( $object ) ) );
};
$opened = function ( $what, $object ) use ( $browsers, $view, $signed, $ok, $row ) {
    $a = $browsers['visitor']->ask( $view( $object ) );
    $ok( "$what: a visitor gets it", $signed( $a ), $a['status'] . json_encode( $row( $object ) ) );
};
$as = function ( $user ) { eZUser::setCurrentlyLoggedInUser( $user, $user->attribute( 'contentobject_id' ), eZUser::NO_SESSION_REGENERATE ); };
$file = $options['fake'] . '/own.txt';
file_put_contents( $file, 'hello' );
/** A file with the mark of this extension */
$own = function ( $name ) use ( $run, $file ) { $key = "uploads/$run/$name"; expMatrixClient::instance()->put( $file, $key, 'text/plain' ); return $key; };
// With $terminal the command runs at one (script of util-linux); the pipe stays open until the command has ended
$command = function ( $name, array $arguments = array(), $input = '', $terminal = false ) {
    $line = array_merge( array( PHP_BINARY, dirname( __DIR__ ) . "/bin/php/$name.php", '--allow-root-user' ), $arguments );
    if ( $terminal )
        $line = array( 'script', '-qec', implode( ' ', array_map( 'escapeshellarg', $line ) ), '/dev/null' );
    $process = proc_open( array_merge( array( 'timeout', '60' ), $line ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ), $pipes );
    fwrite( $pipes[0], $input );
    $output = stream_get_contents( $pipes[1] );
    return array( proc_close( $process ), $output );
};
$part = function ( $name, $call ) use ( $ok ) {
    try
    {
        $call();
    }
    catch ( Throwable $e )
    {
        $ok( "$name runs to its end", false, get_class( $e ) . ' ' . $e->getMessage() . ' ' . basename( $e->getFile() ) . ':' . $e->getLine() );
    }
};
$usageOf = array( 'expMatrixManager', 'encode' );

$part( 'public links', function () use ( $plain, $run, $seed, $make, $edit, $editor, $boss, $row, $view, $ok, $marked, $closed, $opened, $signed ) {
    if ( $plain === '' )
        return $ok( 'public links: --public-url is given', false );
    $visitor = new expMatrixTestBrowser( '', $plain );
    $writer = new expMatrixTestBrowser( "editor$run", $plain );
    $chief = new expMatrixTestBrowser( "boss$run", $plain );
    foreach ( array( $visitor, $writer, $chief ) as $browser )
        $browser->ask( '' );
    $key = "Private/$run/payroll.pdf";
    $seed( $key, '%PDF PRIVATE' );
    $o = $make( 'Public', "uploads/$run/open.pdf", 1 );
    $edit( $o, $key, $writer, $editor );
    $ok( 'public links: an editor may enter any path', $row( $o )['data_text'] === $key, $row( $o )['data_text'] );
    foreach ( array( 'editor' => $writer, 'visitor' => $visitor, 'administrator' => $chief ) as $name => $browser )
    {
        $a = $browser->ask( $view( $o ) );
        $ok( "public links, $name: the view gives the plain address, unsigned", $a['status'] === 302 && $a['location'] === expMatrixClient::instance()->url( $key ) && strpos( $a['headers'], 'no-store' ) !== false, $a['status'] . $a['location'] );
    }
    $ok( 'public links: the path is marked, its size is known', $marked( $o ) && (int)$row( $o )['data_int'] === 12, json_encode( $row( $o ) ) );
    $closed( 'links are signed from now on', $o );
    $o = $make( 'Public 2', "uploads/$run/open.pdf", 1 );
    $edit( $o, $key, $chief, $boss );
    $ok( 'public links: a path entered by somebody who may see all files is not marked', $row( $o )['data_text'] === $key && !$marked( $o ), json_encode( $row( $o ) ) );
    $opened( 'links are signed from now on, that path', $o );
} );

$part( 'fromString', function () use ( $run, $make, $draft, $editor, $boss, $as, $ok, $browsers, $role, $usageOf, $row, $file ) {
    list( , $map ) = $draft( $make( 'String', "uploads/$run/open.pdf", 1 ), $editor );
    $as( $editor );
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $answer = $map['file']->fromString( "uploads/$run/closed.pdf" );
    unset( $_SERVER['REQUEST_METHOD'] );
    $ok( 'fromString(), a web request in a process of the command line: refused', $answer === false && $map['file']->attribute( 'data_text' ) === "uploads/$run/open.pdf", $map['file']->attribute( 'data_text' ) );
    $answer = $map['file']->fromString( "uploads/$run/closed.pdf" );
    $ok( 'fromString(), a command that runs for an editor: refused', $answer === false && $map['file']->attribute( 'data_text' ) === "uploads/$run/open.pdf", $map['file']->attribute( 'data_text' ) );
    foreach ( array( 'an administrator' => $boss, 'nobody' => eZUser::fetch( eZUser::anonymousId() ) ) as $who => $user )
    {
        $as( $user );
        $map['file']->fromString( "uploads/$run/closed.pdf" );
        $ok( "fromString(), a command, $who is signed in: trusted", $map['file']->attribute( 'data_text' ) === "uploads/$run/closed.pdf" && !expMatrixFiles::notConfirmed( $map['file'] ) );
        $map['file']->fromString( "uploads/$run/open.pdf" );
    }
    $o = $make( 'By command', "uploads/$run/open.pdf", 1 );
    foreach ( array( 'an editor' => $editor, 'an administrator' => $boss ) as $who => $user )
    {
        $as( $user );
        $key = "uploads/$run/command-" . substr( $who, 3 ) . '.txt';
        $why = expMatrixUpload::upload( $file, $key, eZContentObject::fetch( $o->attribute( 'id' ), true )->attribute( 'main_node_id' ) );
        $stored = $row( $o );
        if ( $user === $editor )
            $ok( "the upload command for $who: says that the content did not take the path, and changes no size", $why !== '' && $stored['data_text'] === "uploads/$run/open.pdf" && (int)$stored['data_float'] !== 5, $why . json_encode( $stored ) );
        else
            $ok( "the upload command for $who: works", $why === '' && $stored['data_text'] === $key && (int)$stored['data_float'] === 5, $why . json_encode( $stored ) );
    }
    if ( !in_array( 'matrixprobe', eZExtension::activeExtensions(), true ) )
    {
        echo "NOT RUN fromString() inside the web server: the extension matrixprobe is not active\n";
        return;
    }
    $role( 'Probe', array( array( 'matrixprobe', '*' ) ) )->assignToUser( $editor->attribute( 'contentobject_id' ) );
    eZUser::purgeUserCacheByUserId( $editor->attribute( 'contentobject_id' ) );
    eZCache::clearByID( array( 'user_info_cache' ) );
    $a = $browsers['editor']->ask( 'matrixprobe/fromstring/' . $map['file']->attribute( 'id' ) . '/' . $map['file']->attribute( 'version' ) . '/' . $usageOf( "uploads/$run/closed.pdf" ) );
    $probe = preg_match( '/PROBE (\{.*?\}) END/', html_entity_decode( $a['body'] ), $m ) ? json_decode( $m[1], true ) : array();
    echo 'INFO the web server: ', json_encode( $probe ), "\n";
    $ok( 'fromString() inside the web server: no command, refused', $probe && $probe['commandline'] === false && $probe['accepted'] === false && $probe['path'] === "uploads/$run/open.pdf", $a['status'] . json_encode( $probe ) );
} );

$part( 'a marked path and the rename', function () use ( $run, $seed, $make, $edit, $browsers, $editor, $closed, $row, $marked, $ok, $inBucket ) {
    foreach ( array( 'outside' => "Private/$run/2027.pdf", 'inside' => "uploads/$run/2027.pdf" ) as $where => $future )
    {
        $o = $make( 'Marked', "uploads/$run/open.pdf", 1 );
        $edit( $o, $future, $browsers['editor'], $editor );
        $seed( $future, '%PDF OF SOMEBODY ELSE' );
        $closed( "a path entered before its file, $where of the prefix", $o );
        $target = "uploads/$run/second-$where.pdf";
        $edit( $o, $target, $browsers['editor'], $editor );
        $lines = expMatrixRename::run( eZContentObject::fetch( $o->attribute( 'id' ), true ) );
        $ok( "... a second rename, $where: nothing is copied, the mark stays, the log says so", !$inBucket( $target ) && $marked( $o ) && $row( $o )['data_text'] === $target && strpos( implode( $lines ), 'nothing done' ) !== false, implode( $lines ) . json_encode( $row( $o ) ) );
        $closed( "... after it, $where", $o );
        $seed( $target, '%PDF LATER' );
        expMatrixRename::run( eZContentObject::fetch( $o->attribute( 'id' ), true ) );
        $closed( "... and with a file under the new name, $where", $o );
    }
} );

$part( 'usage', function () use ( $run, $own, $make, $boss, $as, $ok, $browsers, $inBucket, $row, $usageOf ) {
    foreach ( array( 'plain.txt', 'with_underscore.txt', '100%.txt', 'wow!.txt', "it's_50%!_done.txt" ) as $name )
    {
        $key = $own( $name );
        $o = $make( 'Used', $key, 1 );
        $ok( "usage of $name is found", expMatrixRename::references( $key ) === 1, expMatrixRename::references( $key ) );
        $page = 'expmatrix/file/' . $usageOf( $key );
        $browsers['administrator']->ask( $page, array( 'DeleteButton' => '1' ) );
        $ok( "delete without the confirmation, $name: the file stays", $inBucket( $key ) );
        $new = "uploads/$run/moved-" . substr( md5( $name ), 0, 6 ) . '.txt';
        $browsers['administrator']->ask( $page, array( 'RenameButton' => '1', 'NewName' => $new, 'Repoint' => '1' ) );
        $ok( "rename with the content, $name", $inBucket( $new ) && $row( $o )['data_text'] === $new && !$inBucket( $key ) && (int)$row( $o )['data_float'] === 5, json_encode( $row( $o ) ) );
    }
    // a path that older versions or an import stored with spaces around it
    foreach ( array( 'in front' => ' %s', 'behind' => '%s ', 'on both sides' => "  %s\n" ) as $where => $format )
    {
        $key = $own( 'space-' . md5( $where ) . '.txt' );
        $o = $make( 'Spaces', $key, 1 );
        $a = $row( $o );
        eZDB::instance()->query( "UPDATE ezcontentobject_attribute SET data_text='" . sprintf( $format, $key ) . "' WHERE id=" . (int)$a['id'] . ' AND version=' . (int)$a['version'] );
        eZContentObject::clearCache();
        $ok( "usage: a path with spaces $where is found", expMatrixRename::references( $key ) === 1, expMatrixRename::references( $key ) );
        $new = "uploads/$run/moved-" . md5( $where ) . '.txt';
        $browsers['administrator']->ask( 'expmatrix/file/' . $usageOf( $key ), array( 'RenameButton' => '1', 'NewName' => $new, 'Repoint' => '1' ) );
        $ok( "... and follows a rename, $where", $row( $o )['data_text'] === $new, json_encode( $row( $o ) ) );
    }
    $make( 'Look-alike', "uploads/$run/aXb.txt", 1 );
    $make( 'Look-alike in a folder', "old/uploads/$run/a_b.txt", 1 );
    $make( 'Longer', "uploads/$run/a_b.txt.old", 1 );
    $ok( 'usage: a similar and a longer name do not count', expMatrixRename::references( "uploads/$run/a_b.txt" ) === 0 );
    $ok( 'usage: a file nothing points to', expMatrixRename::references( "uploads/$run/nothing_here.txt" ) === 0 );
    $ok( 'usage: the names of folders are escaped too', expMatrixFiles::contains( 'data_text', 'a_%!b' ) === "data_text LIKE '%a!_!%!!b%' ESCAPE '!'" );

    // the database cannot answer the question: the table is away for a moment
    $key = $own( 'question.txt' );
    $as( $boss );
    $db = eZDB::instance();
    $table = 'ezcontentobject_attribute';
    $db->query( "ALTER TABLE $table RENAME TO {$table}_away" );
    $refused = 0;
    try
    {
        foreach ( array( function ( $m ) use ( $key ) { $m->delete( $key, false ); }, function ( $m ) use ( $key ) { $m->delete( $key, true ); }, function ( $m ) use ( $key, $run ) { $m->rename( $key, "uploads/$run/question2.txt", true ); } ) as $call )
        {
            try
            {
                $call( new expMatrixManager( expMatrixClient::instance() ) );
            }
            catch ( RuntimeException $e )
            {
                $refused++;
            }
        }
        $unknown = expMatrixRename::references( $key );
    }
    finally
    {
        $db->query( "ALTER TABLE {$table}_away RENAME TO $table" );
    }
    $ok( 'the usage query fails: the file counts as used, delete and rename are refused', $refused === 3 && $unknown > 0 && $inBucket( $key ), "$refused refused, $unknown" );
} );

$part( 'expmatrix_signed_url', function () use ( $run, $make, $ok ) {
    $operator = new expMatrixTemplateFunctions();
    $give = function ( $value ) use ( $operator ) {
        $tpl = eZTemplate::factory();
        $tpl->setVariable( 'cache_ttl', 77 );
        $operator->modify( $tpl, 'expmatrix_signed_url', array(), '', '', $value, array() );
        return array( (string)$value, $tpl->variable( 'cache_ttl' ) );
    };
    $attribute = $make( 'Operator', "uploads/$run/open.pdf", 1 )->dataMap()['file'];
    list( $link ) = $give( $attribute );
    $ok( 'expmatrix_signed_url with an attribute: the same as expmatrix_link', $link !== '' && $link === expMatrixFiles::link( $attribute ) && strpos( $link, 'Signature' ) === false, $link );
    $ok( '... with a path, SignedUrlFolders is empty: nothing', $give( "uploads/$run/closed.pdf" )[0] === '' );
    $settings = array( 'Key' => 'TESTKEYID', 'SecretKey' => 'not-a-real-secret', 'Bucket' => 'fake-bucket', 'Endpoint' => expMatrixClient::setting( 'Endpoint' ), 'SignedUrlFolders' => array( '', '/', 'news', 'downloads/' ) );
    expMatrixClient::$testSettings = $settings;
    list( $url, $ttl ) = $give( 'downloads/a.html' );
    parse_str( (string)parse_url( $url, PHP_URL_QUERY ), $query );
    $ok( '... below a folder of the list: signed, not cached, never sent as a page', isset( $query['X-Amz-Signature'] ) && $ttl === 0 && $query['response-content-type'] === 'application/octet-stream' && strpos( $query['response-content-disposition'], 'attachment;' ) === 0, $url . $ttl );
    foreach ( array( 'uploads/closed.pdf', 'news', 'news/a.pdf', 'downloads', 'downloads/', 'downloadsX/a.pdf', 'downloads/../uploads/closed.pdf', 'downloads/%2e%2e/a.pdf', 'Downloads/a.pdf', '/downloads/a.pdf', '', array( 'downloads/a.pdf' ) ) as $value )
        $ok( '... ' . json_encode( $value, JSON_UNESCAPED_SLASHES ) . ': nothing', $give( $value )[0] === '' );
    expMatrixClient::$testSettings = null;
} );

$part( 'the mark stays', function () use ( $run, $own, $make, $edit, $browsers, $editor, $boss, $marked, $row, $ok, $closed, $opened, $usageOf, $draft, $command ) {
    $o = $make( 'Repoint', "uploads/$run/open.pdf", 1 );
    $edit( $o, "uploads/$run/marked.txt", $browsers['editor'], $editor );
    $own( 'marked.txt' );
    $browsers['administrator']->ask( 'expmatrix/file/' . $usageOf( "uploads/$run/marked.txt" ), array( 'RenameButton' => '1', 'NewName' => "uploads/$run/repointed.txt", 'Repoint' => '1' ) );
    $ok( 'rename in the file manager: the content follows, its mark stays', $row( $o )['data_text'] === "uploads/$run/repointed.txt" && $marked( $o ), json_encode( $row( $o ) ) );
    $command( 'sizes', array( '--store' ) );
    $closed( '... and after the command for the sizes', $o );

    $copy = eZContentObject::fetch( $o->attribute( 'id' ), true )->copy( false );
    foreach ( $copy->version( $copy->attribute( 'current_version' ) )->dataMap() as $identifier => $attribute )
        if ( $identifier === 'file' )
            $ok( 'a copy of the content: the copy is marked too', expMatrixFiles::notConfirmed( $attribute ) && trim( $attribute->attribute( 'data_text' ) ) === "uploads/$run/repointed.txt", $attribute->attribute( 'data_text' ) . $attribute->attribute( 'data_float' ) );

    // the edit form
    $text = 'expmatrix_confirm_';
    $key = "uploads/$run/repointed.txt";
    $d = $draft( eZContentObject::fetch( $o->attribute( 'id' ), true ), $editor );
    $a = $edit( $d, $key, $browsers['editor'], $editor, array(), 'StoreButton' );
    $ok( 'edit form, editor: the notice is shown, without a checkbox', strpos( $a['body'], 'This path was not checked when it was entered' ) !== false && strpos( $a['body'], $text ) === false );
    $edit( $d, $key, $browsers['editor'], $editor );
    $ok( 'saved unchanged by the editor: still marked', $marked( $o ) );
    $edit( $o, $key, $browsers['editor'], $editor, array( 'confirm' ) );
    $ok( 'the checkbox sent by hand by the editor: still marked', $marked( $o ) );
    $d = $draft( eZContentObject::fetch( $o->attribute( 'id' ), true ), $boss );
    $a = $edit( $d, $key, $browsers['administrator'], $boss, array(), 'StoreButton' );
    $ok( 'edit form, administrator: notice and checkbox', strpos( $a['body'], 'This path was not checked when it was entered' ) !== false && strpos( $a['body'], $text ) !== false );
    $edit( $d, $key, $browsers['administrator'], $boss );
    $ok( 'saved unchanged by the administrator without the checkbox: still marked', $marked( $o ) );
    $closed( '... and not given out', $o );
    $edit( $o, $key, $browsers['administrator'], $boss, array( 'confirm' ) );
    $ok( 'saved with the checkbox: the mark is gone, the size is there', !$marked( $o ) && (int)$row( $o )['data_float'] === 5, json_encode( $row( $o ) ) );
    $opened( '... and given out', $o );
    $o = $make( 'Nothing there', "uploads/$run/open.pdf", 1 );
    $edit( $o, "uploads/$run/never.txt", $browsers['editor'], $editor );
    $edit( $o, "uploads/$run/never.txt", $browsers['administrator'], $boss, array( 'confirm' ) );
    $ok( 'the checkbox without a file: still marked', $marked( $o ) );
} );

$part( 'names', function () use ( $run, $own, $make, $edit, $browsers, $editor, $ok, $inBucket, $row, $command ) {
    $key = $own( 'note.txt' );
    $o = $make( 'Name', $key, 1 );
    $edit( $o, "uploads/$run/note.html", $browsers['editor'], $editor );
    $lines = expMatrixRename::run( eZContentObject::fetch( $o->attribute( 'id' ), true ) );
    $ok( 'the rename event does not make a page of a text', !$inBucket( "uploads/$run/note.html" ) && $row( $o )['data_text'] === $key, implode( $lines ) );
    list( $code, $output ) = $command( 'rename-file', array( "--old-path=$key", "--new-path=uploads/$run/note2.html" ) );
    $ok( 'the command rename-file neither', $code !== 0 && !$inBucket( "uploads/$run/note2.html" ), $output );
    expMatrixClient::$testSettings = array( 'AllowedFileExtensions' => array( '*' ) );
    foreach ( array( 'evil.html_', 'evil.html.', 'evil.php__', 'evil.svg-', 'a.php_.jpg', 'evil.html ', "evil.html\u{e9}" ) as $name )
        $ok( 'the name ' . json_encode( $name ) . ' is refused, or stays harmless', !expMatrixFiles::nameAllowed( $name ) || !preg_match( '/\.(html|php|svg)(\.|\z)/', expMatrixFiles::baseName( expMatrixFiles::newKey( '', $name ) ) ), expMatrixFiles::baseName( expMatrixFiles::newKey( '', $name ) ) );
    expMatrixClient::$testSettings = array( 'AllowedFileExtensions' => array( 'pdf' ) );
    $ok( 'a name in other letters keeps its ending and is accepted', expMatrixFiles::nameAllowed( "\u{65e5}\u{672c}.pdf" ) && expMatrixFiles::baseName( expMatrixFiles::newKey( '', "\u{65e5}\u{672c}.pdf" ) ) === "\u{65e5}\u{672c}.pdf", expMatrixFiles::baseName( expMatrixFiles::newKey( '', "\u{65e5}\u{672c}.pdf" ) ) );
    $ok( 'a name without any letter keeps its ending and is accepted', expMatrixFiles::baseName( expMatrixFiles::newKey( '', "\u{1f600}.pdf" ) ) === 'file.pdf', expMatrixFiles::baseName( expMatrixFiles::newKey( '', "\u{1f600}.pdf" ) ) );
    expMatrixClient::$testSettings = null;
} );

$part( 'packages', function () use ( $run, $make, $edit, $browsers, $editor, $boss, $as, $ok, $class ) {
    $sure = $make( 'Sure', "uploads/$run/closed.pdf", 1 );
    $unsure = $make( 'Unsure', "uploads/$run/open.pdf", 1 );
    $edit( $unsure, "uploads/$run/later-by-package.pdf", $browsers['editor'], $editor );
    $as( $boss );
    $ids = array( 'sure' => $sure->attribute( 'remote_id' ), 'unsure' => $unsure->attribute( 'remote_id' ) );
    $package = eZPackage::create( "matrix_$run", array( 'summary' => 'Test' ) );
    $handler = eZPackage::packageHandler( 'ezcontentobject' );
    foreach ( array( $sure, $unsure ) as $object )
        $handler->addNode( eZContentObject::fetch( $object->attribute( 'id' ), true )->attribute( 'main_node_id' ), false );
    $handler->generatePackage( $package, array( 'include_classes' => 0, 'include_templates' => 0, 'site_access_array' => array(), 'versions' => 'current', 'language_array' => array( 'eng-US' ), 'node_assignment' => 'main', 'related_objects' => 'selected', 'embed_objects' => 'selected' ) );
    $package->setAttribute( 'is_active', true );
    $package->store();
    $archive = getcwd() . "/var/matrix_$run.ezpkg";
    $package->exportToArchive( $archive );
    foreach ( array( $sure, $unsure ) as $object )
        eZContentObject::fetch( $object->attribute( 'id' ), true )->purge();
    $package->remove();
    foreach ( array( 'a command' => array( $boss, false ), 'a command for an editor' => array( $editor, false ), 'the web, an administrator' => array( $boss, true ), 'the web, an editor' => array( $editor, true ) ) as $who => $how )
    {
        $as( $boss );
        $name = false;
        $package = eZPackage::import( $archive, $name, true );
        if ( !$package instanceof eZPackage )
            $package = eZPackage::fetch( "matrix_$run" );
        $as( $how[0] );
        if ( $how[1] )
            $_SERVER['REQUEST_METHOD'] = 'POST';
        $parameters = array( 'path' => '.', 'site_access_map' => array( '*' => false ), 'top_nodes_map' => array( '*' => 2 ), 'design_map' => array( '*' => false ), 'restore_dates' => false, 'user_id' => 14, 'non-interactive' => true, 'language_map' => $package->defaultLanguageMap() );
        $package->install( $parameters );
        unset( $_SERVER['REQUEST_METHOD'] );
        $found = array();
        foreach ( $ids as $what => $id )
        {
            $object = eZContentObject::fetchByRemoteID( $id );
            $a = $object ? $object->dataMap()['file'] : null;
            $found[$what] = $a ? array( $a->attribute( 'data_text' ), (float)$a->attribute( 'data_float' ) < 0 ) : null;
        }
        $ok( "a package, imported by $who: a marked path stays marked", $found['unsure'] === array( "uploads/$run/later-by-package.pdf", true ), json_encode( $found ) );
        $expected = $how[0] === $editor ? array( '', false ) : array( "uploads/$run/closed.pdf", false );
        $ok( "a package, imported by $who: the path of a file " . ( $expected[0] === '' ? 'that user may not see is left out' : 'is there' ), $found['sure'] === $expected, json_encode( $found ) );
        $as( $boss );
        foreach ( $ids as $id )
            if ( $object = eZContentObject::fetchByRemoteID( $id ) )
                $object->purge();
        $package->remove();
    }
} );

$part( 'uploads from the browser', function () use ( $run, $make, $draft, $edit, $other, $seed, $ok, $row, $marked, $signed, $view, $browsers ) {
    $browser = new expMatrixTestBrowser( "other$run" );
    $browser->ask( '' );
    foreach ( array( 'at publishing' => 'form', 'after it was saved' => 'store' ) as $what => $how )
    {
        $o = $make( 'Upload', "uploads/$run/open.pdf", 1 );
        $d = $draft( $o, $other );
        $id = $d[1]['file']->attribute( 'id' );
        $a = json_decode( $browser->ask( "ezjscore/call/expmatrix::form::$id::" . $d[1]['file']->attribute( 'version' ) . '?ContentType=json', array( 'name' => 'a.pdf', 'size' => 8 ) )['body'], true );
        $key = $a['content']['fields']['key'];
        $mark = array( expMatrixLock::MARK_HEADER => $a['content']['fields'][expMatrixLock::MARK_HEADER], 'content-type' => 'application/pdf' );
        $seed( $key, '%PDF 111', $mark );
        $edit( $d, $key, $browser, $other, array(), 'StoreButton' );
        $stored = eZContentObjectAttribute::fetch( $id, $d[1]['file']->attribute( 'version' ), false );
        $ok( "browser upload, exchanged $what: the first file is saved", $stored['data_text'] === $key && (int)$stored['data_float'] === 8, json_encode( $stored ) );
        $seed( $key, '%PDF 222', $mark );        // the same size and type, sent once more with the same signature
        $a = $edit( $d, $key, $browser, $other, array(), $how === 'form' ? 'PublishButton' : 'StoreButton' );
        $ok( "browser upload, exchanged $what: said in the form, not published", $row( $o )['data_text'] === "uploads/$run/open.pdf" && strpos( $a['body'], 'did not reach the bucket completely' ) !== false, $row( $o )['data_text'] . strip_tags( substr( $a['body'], (int)strpos( $a['body'], 'message-warning' ), 400 ) ) );
    }
} );

$part( 'the bucket does not answer', function () use ( $options, $run, $make, $draft, $edit, $user, $editorRole, $seed, $ok, $row, $marked, $as ) {
    $behave = function ( $how ) use ( $options ) { file_put_contents( $options['fake'] . '/behave', $how ); };
    $text = 'The bucket did not answer';
    /** A new user each time: the uploads in an hour are limited */
    $upload = function ( $name ) use ( $make, $draft, $user, $editorRole, $seed, $run ) {
        $writer = $user( $name, array( $editorRole ) );
        eZCache::clearByID( array( 'user_info_cache' ) );
        $browser = new expMatrixTestBrowser( $name . $run );
        $browser->ask( '' );
        $o = $make( 'No answer', "uploads/$run/open.pdf", 1 );
        $d = $draft( $o, $writer );
        $a = json_decode( $browser->ask( 'ezjscore/call/expmatrix::form::' . $d[1]['file']->attribute( 'id' ) . '::' . $d[1]['file']->attribute( 'version' ) . '?ContentType=json', array( 'name' => 'a.pdf', 'size' => 8 ) )['body'], true );
        $key = $a['content']['fields']['key'];
        $seed( $key, '%PDF 111', array( expMatrixLock::MARK_HEADER => $a['content']['fields'][expMatrixLock::MARK_HEADER], 'content-type' => 'application/pdf' ) );
        return array( $o, $d, $key, $browser, $writer );
    };
    /** The old version is still the published one, the draft is a draft without a mark */
    $stopped = function ( $o, $d ) use ( $row, $run ) {
        $now = eZContentObject::fetch( $o->attribute( 'id' ), true );
        $rows = eZDB::instance()->arrayQuery( 'SELECT status FROM ezcontentobject_version WHERE id=' . (int)$d[0]->attribute( 'id' ) );
        $file = eZContentObjectAttribute::fetch( $d[1]['file']->attribute( 'id' ), $d[1]['file']->attribute( 'version' ), false );
        return $row( $o )['data_text'] === "uploads/$run/open.pdf" && (int)$now->attribute( 'current_version' ) === 1 && (int)$rows[0]['status'] === eZContentObjectVersion::STATUS_DRAFT && (float)$file['data_float'] >= 0;
    };
    foreach ( array( 'saved before' => true, 'published at once' => false ) as $what => $saved )
        foreach ( array( 'when the form is checked' => 0, 'right after that' => 1 ) as $when => $answers )
        {
            list( $o, $d, $key, $browser, $writer ) = $upload( 'again' . (int)$saved . $answers );
            if ( $saved )
                $edit( $d, $key, $browser, $writer, array(), 'StoreButton' );
            $behave( "heads:$answers" );
            $a = $edit( $d, $key, $browser, $writer );
            $behave( '' );
            $ok( "no answer, $what, $when: not published, not marked", $stopped( $o, $d ), $a['status'] . $a['location'] . json_encode( $row( $o ) ) );
            if ( $answers )
            {
                $form = 'content/edit/' . $o->attribute( 'id' ) . '/' . $d[0]->attribute( 'version' ) . '/eng-US';
                $ok( '... the editor is sent back to the form', $a['status'] === 302 && strpos( $a['location'], $form ) !== false, $a['status'] . $a['location'] );
                $a = $browser->ask( $form );
                $ok( '... which says it once', strpos( $a['body'], $text ) !== false && strpos( $browser->ask( $form )['body'], $text ) === false );
            }
            else
                $ok( '... the form says it', strpos( $a['body'], $text ) !== false );
            $ok( '... and keeps the path of the upload', strpos( $a['body'], 'value="' . $key . '"' ) !== false );
            $a = $edit( $d, $key, $browser, $writer );
            $ok( '... trying again publishes it, without a mark', $row( $o )['data_text'] === $key && !$marked( $o ) && (int)$row( $o )['data_float'] === 8, $a['status'] . $a['location'] . preg_replace( '/\s+/', ' ', strip_tags( substr( $a['body'], (int)strpos( $a['body'], 'warning' ), 600 ) ) ) . json_encode( $row( $o ) ) );
        }

    // the Publish button of the preview, which checks no form
    list( $o, $d, $key, $browser, $writer ) = $upload( 'preview' );
    $edit( $d, $key, $browser, $writer, array(), 'StoreButton' );
    $view = 'content/versionview/' . $o->attribute( 'id' ) . '/' . $d[0]->attribute( 'version' ) . '/eng-US';
    $behave( 'heads:0' );
    $a = $browser->ask( $view, array( 'PreviewPublishButton' => '1' ) );
    $behave( '' );
    $ok( 'no answer, published from the preview: stopped, sent to the form', $stopped( $o, $d ) && $a['status'] === 302 && strpos( $a['location'], 'content/edit/' ) !== false, $a['status'] . $a['location'] . json_encode( $row( $o ) ) );
    $browser->ask( $view, array( 'PreviewPublishButton' => '1' ) );
    $ok( '... trying again publishes it, without a mark', $row( $o )['data_text'] === $key && !$marked( $o ), json_encode( $row( $o ) ) );

    // a publishing without a form behind it
    list( $o, $d, $key, , $writer ) = $upload( 'noform' );
    $as( $writer );
    $a = $d[1]['file'];
    expMatrixFiles::issue( $key, $a, 8, 'application/pdf' );
    $ok( 'no form: the upload is stored', expMatrixFiles::store( $a, $key ) );
    $a->store();
    $publish = function () use ( $o, $d ) { return eZOperationHandler::execute( 'content', 'publish', array( 'object_id' => $o->attribute( 'id' ), 'version' => $d[0]->attribute( 'version' ) ) ); };
    $behave( 'heads:0' );
    $why = '';
    try
    {
        $publish();
    }
    catch ( expMatrixException $e )
    {
        $why = $e->getMessage();
    }
    $behave( '' );
    $ok( 'no answer, no form: an exception says so, nothing is published, no transaction is open', strpos( $why, $text ) === 0 && $stopped( $o, $d ) && eZDB::instance()->transactionCounter() === 0, $why );
    $publish();
    $ok( '... the same process can publish it then', $row( $o )['data_text'] === $key && !$marked( $o ) && eZDB::instance()->transactionCounter() === 0, json_encode( $row( $o ) ) );
} );

$part( 'ezjscore/call', function () use ( $plain, $member, $editor, $ok ) {
    $access = expMatrixFiles::baseName( $plain );
    $folder = "settings/siteaccess/$access";
    if ( !is_dir( $folder ) || is_file( "$folder/ezjscore.ini.append.php" ) )
        return $ok( "ezjscore/call: $folder is there, without ezjscore.ini", false );
    $refusal = function ( $user, $word = 'REFUSAL' ) use ( $access ) {
        $process = proc_open( array( PHP_BINARY, __DIR__ . '/requirepolicy.php', '--throwaway', "--siteaccess=$access", '--id=' . $user->attribute( 'contentobject_id' ), '--allow-root-user' ), array( array( 'file', '/dev/null', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ), $pipes );
        $output = stream_get_contents( $pipes[1] );
        proc_close( $process );
        return preg_match( "/$word (\\S+)/", $output, $m ) ? $m[1] : $output;
    };
    foreach ( array( '' => array( 'access', 'none' ), 'enabled' => array( 'policy-required', 'none' ), 'disabled' => array( 'none', 'none' ) ) as $value => $expected )
    {
        if ( $value !== '' )
            file_put_contents( "$folder/ezjscore.ini.append.php", "<?php /* #?ini charset=\"utf-8\"?\n[ezjscServer_expmatrix]\nRequirePolicy=$value\n*/ ?>" );
        eZCache::clearByTag( 'ini' );
        $found = array( $refusal( $member ), $refusal( $editor ) );
        $ok( 'the siteaccess ' . ( $value === '' ? 'says nothing about RequirePolicy' : "sets RequirePolicy=$value" ) . ': without and with the policy ezjscore/call', $found === $expected, implode( ', ', $found ) );
    }
    unlink( "$folder/ezjscore.ini.append.php" );

    // PolicyOmitList[]: only settings/override can take the entry of the extension out
    foreach ( array( "$folder/site.ini.append.php" => 'yes', 'settings/override/site.ini.append.php' => 'no' ) as $settings => $expected )
    {
        $before = file_get_contents( $settings );
        file_put_contents( $settings, substr( $before, 0, (int)strrpos( $before, '*/' ) ) . "\n[RoleSettings]\nPolicyOmitList[]\nPolicyOmitList[]=user/login\n*/ ?>" );
        eZCache::clearByTag( 'ini' );
        $found = $refusal( $editor, 'OMITTED' );
        file_put_contents( $settings, $before );
        $ok( "PolicyOmitList[] emptied in $settings: expmatrix/download needs no policy: $expected", $before !== '' && $found === $expected, $found );
    }
    eZCache::clearByTag( 'ini' );
} );

$part( 'the number of uploads', function () use ( $user, $editorRole, $ok, $db ) {
    $limit = (int)expMatrixClient::setting( 'UploadsPerHour' );
    foreach ( array( 'first', 'second' ) as $round )
    {
        $id = $user( "count$round", array( $editorRole ) )->attribute( 'contentobject_id' );
        $start = microtime( true ) + 4;
        $processes = $outputs = array();
        for ( $i = 0; $i < 8; $i++ )
            $processes[$i] = proc_open( array( PHP_BINARY, __DIR__ . '/countuploads.php', $id, 3, sprintf( '%.3F', $start ) ), array( array( 'file', '/dev/null', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ), $outputs[$i] );
        $allowed = $answers = 0;
        foreach ( $processes as $i => $process )
        {
            if ( preg_match( '/ALLOWED (\d+)/', stream_get_contents( $outputs[$i][1] ), $m ) )
            {
                $answers++;
                $allowed += (int)$m[1];
            }
            proc_close( $process );
        }
        $ok( "8 processes ask 24 times at the same moment, $round user: $limit uploads are allowed", $answers === 8 && $allowed === $limit, "$allowed of $answers processes" );
    }
} );

$part( 'names of uploads', function () use ( $options, $ok, $run, $seed, $inBucket, $make, $closedObject ) {
    $client = expMatrixClient::instance();
    $put = function ( $name, $text = 'x' ) use ( $client, $options, $run ) {
        file_put_contents( $options['fake'] . '/name.txt', $text );
        list( $key, $file ) = expMatrixFiles::putNew( $client, $options['fake'] . '/name.txt', "news/$run", $name );
        return $file['size'] === strlen( $text ) ? substr( $key, strlen( "uploads/news/$run/" ) ) : $key;
    };
    $read = function ( $name ) use ( $options, $run ) { return file_get_contents( $options['fake'] . '/' . hash( 'sha256', "uploads/news/$run/$name" ) . '.body' ); };
    $ok( 'a free name stays, without a folder of its own', $put( 'Report 2026.pdf', 'one' ) === 'Report_2026.pdf' );
    $ok( 'taken once: -1', $put( 'Report 2026.pdf', 'second' ) === 'Report_2026-1.pdf' );
    $ok( 'taken twice: -2', $put( 'Report 2026.pdf', 'number three' ) === 'Report_2026-2.pdf' );
    $ok( '... all three have their own content', $read( 'Report_2026.pdf' ) === 'one' && $read( 'Report_2026-1.pdf' ) === 'second' && $read( 'Report_2026-2.pdf' ) === 'number three' );
    $names = array( $put( "M\u{fc}ller.pdf" ), $put( "M\u{f6}ller.pdf" ), $put( "\u{c4}\u{d6}\u{dc}.pdf" ), $put( "\u{df}.pdf" ), $put( "M\u{fc}ller.pdf" ) );
    $ok( 'umlauts stay in the name, and a second file of it gets a number', $names === array( "M\u{fc}ller.pdf", "M\u{f6}ller.pdf", "\u{c4}\u{d6}\u{dc}.pdf", "\u{df}.pdf", "M\u{fc}ller-1.pdf" ), implode( ', ', $names ) );
    $names = array( $put( "a\u{202e}fdp.pdf" ), $put( "\u{1f389}.pdf" ), $put( "\xff\xfe.pdf" ) );
    $ok( 'signs that turn the text around, pictures and broken letters do not', $names === array( 'a_fdp.pdf', 'file.pdf', 'file-1.pdf' ), implode( ', ', $names ) );
    if ( class_exists( 'Normalizer' ) )
        $ok( 'an umlaut of two characters (macOS) is stored as one', $put( "Gro\u{308}sse.pdf" ) === "Gr\u{f6}sse.pdf" );
    foreach ( array( "\u{fc}", "\u{6f22}" ) as $letter )
    {
        $long = $put( str_repeat( $letter, 300 ) . '.pdf' );
        $ok( 'a long name is cut between two letters and keeps its ending', preg_match( '//u', $long ) && strlen( $long ) <= 200 && mb_strlen( $long, 'UTF-8' ) <= 120 && preg_match( "/^$letter+\.pdf\z/u", $long ), $long );
    }
    $ok( 'a name without an ending', array( $put( 'README' ), $put( 'README' ) ) === array( 'README', 'README-1' ) );
    $seed( "uploads/news/$run/foreign.pdf", 'foreign' );
    $ok( 'a file of others is not overwritten', $put( 'foreign.pdf' ) === 'foreign-1.pdf' && $read( 'foreign.pdf' ) === 'foreign' );
    $make( 'Its file is gone', "uploads/news/$run/gone.pdf", 1 );
    $ok( 'a name that content holds is not given to another file, also when its file is gone', $put( 'gone.pdf' ) === 'gone-1.pdf' && !$inBucket( "uploads/news/$run/gone.pdf" ) );

    file_put_contents( $options['fake'] . '/name.txt', 'same moment' );
    $start = sprintf( '%.3F', microtime( true ) + 6 );
    $processes = $outputs = $keys = array();
    for ( $i = 0; $i < 20; $i++ )
        $processes[$i] = proc_open( array( PHP_BINARY, __DIR__ . '/putnames.php', "race/$run", $options['fake'] . '/name.txt', $start ), array( array( 'file', '/dev/null', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ), $outputs[$i] );
    foreach ( $processes as $i => $process )
    {
        $output = stream_get_contents( $outputs[$i][1] );
        $keys[] = preg_match( '/KEY (\S+)/', $output, $m ) ? $m[1] : $output;
        proc_close( $process );
    }
    natsort( $keys );
    $expected = array( "uploads/race/$run/Same_name.txt" );
    for ( $i = 1; $i < 20; $i++ )
        $expected[] = "uploads/race/$run/Same_name-$i.txt";
    sort( $keys );
    sort( $expected );
    $ok( '20 uploads of the same name at the same moment: 20 files', $keys === $expected && count( array_filter( $keys, $inBucket ) ) === 20, implode( ' ', $keys ) );

    $before = expMatrixClient::$testSettings;
    expMatrixClient::$testSettings = array( 'Key' => 'TESTKEYID', 'SecretKey' => 'not-a-real-secret', 'Bucket' => 'fake-bucket', 'Endpoint' => expMatrixClient::setting( 'Endpoint' ), 'WriteAccess' => 'prefix', 'WritePrefix' => 'uploads/', 'UniqueFolder' => 'enabled' );
    $keys = array( $put( 'Report 2026.pdf' ), $put( 'Report 2026.pdf' ) );
    eZUser::setCurrentlyLoggedInUser( $GLOBALS['admin'], 14 );
    $manager = new expMatrixManager( expMatrixClient::instance() );
    $names = $manager->freeNames( 'uploads/', array( 'open.pdf', 'open.pdf', 'x.php' ) );
    // OnePieceLimit of 100 KB: no parts are possible, so a large file gets an answer that ends it
    expMatrixClient::$testSettings = array( 'UniqueFolder' => 'disabled', 'OnePieceLimit' => 100, 'FileSizeLimit' => 1048576 ) + expMatrixClient::$testSettings;
    $large = new class( $options['fake'] . '/toolarge.txt' ) {
        private $path;
        public function __construct( $path ) { $this->path = $path; file_put_contents( $path, str_repeat( 'x', 102401 ) ); }
        public function attribute( $name ) { return array( 'filename' => $this->path, 'original_filename' => 'toolarge.txt', 'filesize' => filesize( $this->path ) )[$name]; }
    };
    $said = array();
    foreach ( array( 'whole' => function () use ( $manager, $large ) { $manager->upload( 'uploads/', $large ); }, 'in parts' => function () use ( $manager ) { expMatrixParts::begin( $manager, expMatrixClient::instance(), 'uploads/', 'toolarge.zip', 300000000 ); } ) as $what => $send )
    {
        try
        {
            $send();
            $said[$what] = 'no refusal';
        }
        catch ( RuntimeException $e )
        {
            $said[$what] = ( $e instanceof expMatrixException ? 'S3: ' : '' ) . $e->getMessage();
        }
    }
    expMatrixClient::$testSettings = $before;
    $ok( 'OnePieceLimit too low for parts: a large file is refused for good, whole and in parts', $said === array( 'whole' => 'The file is too large.', 'in parts' => 'The file is too large.' ) && !$inBucket( 'uploads/toolarge.txt' ) && !$inBucket( 'uploads/toolarge.zip' ), json_encode( $said ) );
    $ok( 'UniqueFolder=enabled: the queue gets a random folder for each file, and the exact names', preg_match( '#^uploads/[0-9a-f]{12}/\z#', $names[0]['folder'] ) && $names[0]['folder'] !== $names[1]['folder'] && $names[1]['free'] === 'open.pdf' && !$names[1]['taken'] && isset( $names[2]['error'] ), json_encode( $names ) );
    $ok( 'UniqueFolder=enabled: the exact name in a random folder, twice', $keys[0] !== $keys[1] && preg_grep( '#^[0-9a-f]{12}/Report_2026\.pdf\z#', $keys ) === $keys, implode( ', ', $keys ) );
} );

$part( 'a new version with a file of the same name', function () use ( $options, $ok, $make, $draft, $editor, $browsers, $own, $row, $inBucket, $run ) {
    $path = $options['fake'] . '/minutes.txt';
    $o = $make( 'Minutes', '', 1 );
    $keys = array();
    foreach ( array( 'first', 'second' ) as $text )
    {
        file_put_contents( $path, $text );
        list( $version, $map ) = $draft( eZContentObject::fetch( $o->attribute( 'id' ), true ), $editor );
        $t = $map['title']->attribute( 'id' );
        $id = $map['file']->attribute( 'id' );
        $browsers['editor']->ask( 'content/edit/' . $o->attribute( 'id' ) . '/' . $version->attribute( 'version' ) . '/eng-US', array( 'ContentObjectAttribute_id[0]' => $t, 'ContentObjectAttribute_id[1]' => $id, "ContentObjectAttribute_ezstring_data_text_$t" => 'Minutes',
            "ContentObjectAttribute_expmatrix_file_$id" => new CURLFile( $path, 'text/plain', "minutes$run.txt" ), 'PublishButton' => '1' ) );
        $keys[] = (string)$row( $o )['data_text'];
    }
    $ok( 'the second version gets the next name, the file of the first stays', expMatrixFiles::baseName( $keys[0] ) === "minutes$run.txt" && $keys[1] === substr( $keys[0], 0, -4 ) . '-1.txt' && $inBucket( $keys[0] ) && $inBucket( $keys[1] ), implode( ', ', $keys ) );
} );

$part( 'exp:matrix:check', function () use ( $options, $ok, $command, $writes ) {
    $before = $writes();
    list( $code, $output ) = $command( 'check', array(), "no\n", true );
    $ok( 'exp:matrix:check: says what it does and asks; "no" sends nothing', $code === 1 && $writes() === $before && strpos( $output, 'two empty files' ) !== false && strpos( $output, 'Go on?' ) !== false && strpos( $output, 'Nothing was done' ) !== false, $output );
    foreach ( array( 'nothing' => '', '"yes"' => "yes\n" ) as $what => $input )
    {
        list( $code, $output ) = $command( 'check', array(), $input );
        $ok( "... without a terminal, $what in the pipe: it does not wait, names --yes and sends nothing", $code === 1 && $writes() === $before && strpos( $output, 'Go on?' ) === false && strpos( $output, '--yes' ) !== false, "$code $output" );
    }
    list( $code, $output ) = $command( 'check', array( '--yes' ) );
    $ok( '... a service that honours the conditions', $code === 0 && substr_count( $output, 'refused by the service' ) === 4, $output );
    $list = eZSys::cacheDirectory() . '/override/override_' . md5( 'old' ) . '.php';
    eZDir::mkdir( dirname( $list ), false, true );
    file_put_contents( $list, "<?php // a list made before the activation\n" );
    list( $code, $output ) = $command( 'check', array(), "no\n" );
    unlink( $list );
    $ok( '... a list of templates that does not know the extension is reported', strpos( $output, '1 list(s) of templates' ) !== false, $output );
    list( $code, $output ) = $command( 'check', array(), "no\n" );
    $ok( '... and only then', strpos( $output, 'know the extension' ) !== false && strpos( $output, 'list(s)' ) === false, $output );
    file_put_contents( $options['fake'] . '/behave', 'noconditions' );
    list( $code, $output ) = $command( 'check', array(), "yes\n", true );
    file_put_contents( $options['fake'] . '/behave', '' );
    $ok( '... a service that ignores them: said, and the command fails', $code === 1 && substr_count( $output, 'NOT refused' ) === 4, $output );
    file_put_contents( $options['fake'] . '/behave', 'stuck' );
    list( $code, $output ) = $command( 'check', array( '--yes' ) );
    file_put_contents( $options['fake'] . '/behave', '' );
    $left = array_column( expMatrixClient::instance()->listFiles( 'uploads/expmatrix-check-' )['files'], 'key' );
    $ok( '... it breaks off and cannot clean up: the file that is left is named', $code === 1 && count( $left ) === 1 && strpos( $output, $left[0] ) !== false, $output );
    foreach ( $left as $key )
        expMatrixClient::instance()->delete( $key );
    $ok( '... nothing is left', !expMatrixClient::instance()->listFiles( 'uploads/expmatrix-check-' )['files'] );
} );

$part( 'names with a dot part', function () use ( $run, $seed, $browsers, $ok, $usageOf, $signed ) {
    $seed( "uploads/$run/dots/../x.txt", 'x' );
    $seed( "uploads/$run/dots/good.txt", 'x' );
    $seed( "uploads/$run/dots/..", 'x' );
    $a = $browsers['administrator']->ask( 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/dots/" ) );
    $ok( 'a folder with a file named "..": the page is there, with the other file', $a['status'] === 200 && strpos( $a['body'], 'good.txt' ) !== false && strpos( $a['body'], 'did not answer' ) === false, $a['status'] );
    $a = $browsers['administrator']->ask( 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/dots/../" ) );
    $ok( 'a folder named "..": a page', in_array( $a['status'], array( 200, 404 ), true ), $a['status'] );
    foreach ( array( 'file', 'open', 'preview' ) as $page )
        foreach ( array( "uploads/$run/dots/..", "uploads/$run/dots/../x.txt", "uploads/$run/dots/./y.png" ) as $key )
        {
            $a = $browsers['administrator']->ask( "expmatrix/$page/" . $usageOf( $key ) );
            $ok( "$page of " . substr( $key, 15 ) . ': an answer, no broken page', in_array( $a['status'], array( 200, 302, 404 ), true ) && !$signed( $a ) && strpos( $a['body'], 'Fatal' ) === false && strpos( $a['body'], 'Uncaught' ) === false && strlen( $a['body'] ) > 500, $a['status'] . ' ' . strlen( $a['body'] ) );
        }
} );

$part( 'names in every script', function () use ( $run, $options, $ok, $make, $browsers, $path, $signed, $usageOf ) {
    $new = $options['fake'] . '/letters.txt';
    foreach ( array( "Gr\u{f6}\u{df}e.pdf", "\u{41e}\u{442}\u{447}\u{451}\u{442} 2026.pdf", "\u{65e5}\u{672c}\u{5831}\u{544a}.pdf", "\u{62a}\u{642}\u{631}\u{64a}\u{631}.pdf", "\u{939}\u{93f}\u{928}\u{94d}\u{926}\u{940}.pdf" ) as $given )
    {
        $name = str_replace( ' ', '_', $given );
        file_put_contents( $new, "text of $name" );
        $browsers['administrator']->ask( '' );
        $a = $browsers['administrator']->ask( 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/" ), array( 'UploadButton' => '1', 'UploadFile' => new CURLFile( $new, 'application/pdf', $given ) ) );
        $key = "uploads/$run/$name";
        $ok( "$name: uploaded in the file manager, under this name", $a['status'] === 302 && strpos( $a['location'], $usageOf( $key ) ) !== false && expMatrixClient::instance()->head( $key ) !== null, $a['status'] . ' ' . $a['location'] );
        $page = $browsers['administrator']->ask( 'expmatrix/file/' . $usageOf( $key ) )['body'];
        $ok( '... the page says it is there, once', strpos( $page, "$name is in the bucket." ) !== false && strpos( $browsers['administrator']->ask( 'expmatrix/file/' . $usageOf( $key ) )['body'], 'is in the bucket.' ) === false );
        $object = $make( 'Letters', $key, 1 );
        $map = $object->dataMap();
        $ok( '... the content holds this path, and is found by it', $map['file']->attribute( 'data_text' ) === $key && expMatrixRename::references( $key ) === 1, $map['file']->attribute( 'data_text' ) );
        $a = $browsers['member']->ask( $path( $object ) );
        parse_str( (string)parse_url( $a['location'], PHP_URL_QUERY ), $query );
        $ok( '... a reader gets a signed address of it', $signed( $a ) && rawurldecode( (string)parse_url( $a['location'], PHP_URL_PATH ) ) === "/fake-bucket/$key", $a['location'] );
        $ok( '... with this name for the download', strpos( $query['response-content-disposition'], "filename*=UTF-8''" . rawurlencode( $name ) ) !== false, $query['response-content-disposition'] );
        $ok( '... and the file', @file_get_contents( $a['location'] ) === "text of $name" );
        $browsers['administrator']->ask( 'expmatrix/file/' . $usageOf( $key ), array( 'RenameButton' => '1', 'NewName' => "uploads/$run/new-$name", 'Repoint' => '1' ) );
        $map = eZContentObject::fetch( $object->attribute( 'id' ) )->dataMap();
        $rows = expMatrixRename::usage( "uploads/$run/new-$name" );
        $ok( '... renamed, and the content follows', count( (array)$rows ) === 1 && expMatrixClient::instance()->head( $key ) === null && expMatrixClient::instance()->head( "uploads/$run/new-$name" ) !== null );
    }
} );

// macOS sends an umlaut as a letter and a sign behind it. New names are stored with one character; a file that is in the bucket already keeps its name
$part( 'names as macOS writes them', function () use ( $run, $options, $ok, $seed, $make, $browsers, $path, $signed, $usageOf, $inBucket ) {
    $boss = $browsers['administrator'];
    $file = $options['fake'] . '/mac.txt';
    file_put_contents( $file, 'from a Mac' );
    // what a reader gets for a path in content: the address leads to this very key, the download has this name, and the file comes
    $reads = function ( $what, $key, $text ) use ( $ok, $make, $browsers, $path, $signed ) {
        $object = $make( 'Mac', $key, 1 );
        $a = $browsers['member']->ask( $path( $object ) );
        parse_str( (string)parse_url( $a['location'], PHP_URL_QUERY ), $query );
        $disposition = isset( $query['response-content-disposition'] ) ? $query['response-content-disposition'] : '';
        $ok( "$what: found by its path in content", $object->dataMap()['file']->attribute( 'data_text' ) === $key && expMatrixRename::references( $key ) === 1 );
        $ok( "$what: a reader gets it, with its name", $signed( $a ) && rawurldecode( (string)parse_url( $a['location'], PHP_URL_PATH ) ) === "/fake-bucket/$key"
             && strpos( $disposition, "filename*=UTF-8''" . rawurlencode( expMatrixFiles::baseName( $key ) ) ) !== false && @file_get_contents( $a['location'] ) === $text, $a['location'] );
        return $object;
    };
    $two = "Gro\u{308}\u{df}e.pdf";
    if ( class_exists( 'Normalizer' ) )
    {
        $boss->ask( '' );
        $boss->ask( 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/mac/" ), array( 'UploadButton' => '1', 'UploadFile' => new CURLFile( $file, 'application/pdf', $two ) ) );
        $key = "uploads/$run/mac/Gr\u{f6}\u{df}e.pdf";
        $ok( 'uploaded from a Mac: stored with one character for the umlaut', $inBucket( $key ) && !$inBucket( "uploads/$run/mac/$two" ) );
        $object = $reads( 'uploaded from a Mac', $key, 'from a Mac' );
        $new = "uploads/$run/mac/\u{c4}nderung.pdf";
        $boss->ask( 'expmatrix/file/' . $usageOf( $key ), array( 'RenameButton' => '1', 'NewName' => $new, 'Repoint' => '1' ) );
        eZContentObject::clearCache();
        $a = $browsers['member']->ask( $path( eZContentObject::fetch( $object->attribute( 'id' ) ) ) );
        $ok( '... renamed: the content follows, and the download has the new name', $inBucket( $new ) && !$inBucket( $key ) && expMatrixRename::references( $new ) === 1
             && strpos( rawurldecode( $a['location'] ), "filename*=UTF-8''" . rawurlencode( "\u{c4}nderung.pdf" ) ) !== false && @file_get_contents( $a['location'] ) === 'from a Mac', $a['location'] );
    }
    else
        echo "NOT RUN names as macOS writes them, new files: this PHP has no intl\n";
    // in the bucket since long, with two characters, in a folder with such a name
    $old = "uploads/$run/U\u{308}bersicht/$two";
    $seed( $old, 'old one', array( 'content-type' => 'application/pdf' ) );
    $list = $boss->ask( 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/U\u{308}bersicht/" ) );
    $ok( 'an old file with two characters: in the list', $list['status'] === 200 && strpos( $list['body'], $usageOf( $old ) ) !== false, $list['status'] );
    $page = $boss->ask( 'expmatrix/file/' . $usageOf( $old ) );
    $ok( '... has its page', $page['status'] === 200 && strpos( $page['body'], $two ) !== false, $page['status'] );
    $a = $boss->ask( 'expmatrix/open/' . $usageOf( $old ) );
    $ok( '... opens', $signed( $a ) && @file_get_contents( $a['location'] ) === 'old one', $a['location'] );
    $reads( '... an old file with two characters', $old, 'old one' );
} );

$part( 'what the file manager says', function () use ( $run, $own, $options, $ok, $seed, $browsers, $usageOf, $inBucket ) {
    $boss = $browsers['administrator'];
    $key = $own( 'gone & away.txt' );
    $boss->ask( 'expmatrix/file/' . $usageOf( $key ) );
    $a = $boss->ask( 'expmatrix/file/' . $usageOf( $key ), array( 'DeleteButton' => '1' ) );
    $list = 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/" );
    $body = $boss->ask( $list )['body'];
    $ok( 'a deleted file: the list says so, with the name', $a['status'] === 302 && !$inBucket( $key ) && strpos( $body, 'gone &amp; away.txt is deleted.' ) !== false, $a['status'] );
    $ok( '... once', strpos( $boss->ask( $list )['body'], 'is deleted.' ) === false );
    $boss->ask( $list, array( 'NewFolderButton' => '1', 'FolderName' => "\u{dc}bersicht" ) );
    $body = $boss->ask( 'expmatrix/files/(folder)/' . $usageOf( "uploads/$run/\u{dc}bersicht/" ) )['body'];
    $ok( 'a new folder keeps its letters, and its page says that it is made', $inBucket( "uploads/$run/\u{dc}bersicht/" ) && strpos( $body, "The folder \u{dc}bersicht is made." ) !== false );
    // a file of another program that is larger than what S3 copies at once
    $large = "uploads/$run/large.mp4";
    $seed( $large, 'x' );
    $file = $options['fake'] . '/' . hash( 'sha256', $large ) . '.json';
    file_put_contents( $file, json_encode( array( 'size' => 5368709121 ) + json_decode( file_get_contents( $file ), true ) ) );
    $body = $boss->ask( 'expmatrix/file/' . $usageOf( $large ), array( 'RenameButton' => '1', 'NewName' => "uploads/$run/other.mp4" ) )['body'];
    $ok( 'a file over 5 GB: a rename says why it cannot be done, and what can', strpos( $body, 'larger than 5 GB' ) !== false && strpos( $body, 'upload it again' ) !== false && !$inBucket( "uploads/$run/other.mp4" ), strip_tags( $body ) );
    $a = json_decode( $boss->ask( 'expmatrix/panel/copy', array( 'key' => $large, 'new' => "uploads/$run/other.mp4" ) )['body'], true );
    $ok( '... a copy too', isset( $a['error'] ) && strpos( $a['error'], 'larger than 5 GB' ) !== false, json_encode( $a ) );
} );

// Does not depend on the database, and takes a minute: once is enough
if ( eZDB::instance()->databaseName() === 'sqlite' )
    $part( 'a slow copy', function () use ( $run, $own, $options, $ok ) {
        $key = $own( 'slow.txt' );
        file_put_contents( $options['fake'] . '/behave', 'slowcopy' );
        try
        {
            $file = expMatrixClient::instance()->copy( $key, "uploads/$run/slow-copy.txt" );
        }
        finally
        {
            file_put_contents( $options['fake'] . '/behave', '' );
        }
        $ok( 'a copy S3 needs more than a minute for is waited for', $file['size'] === 5 && $file['own'] );
    } );
else
    echo "NOT RUN a slow copy: SQLite does it, no database is asked\n";

$finish();
