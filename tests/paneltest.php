<?php
/**
 * The server functions behind the upload queue and the file manager (expmatrix/panel), asked over HTTP with real users.
 *
 * ONLY for a throwaway installation; options and settings as for accesstest.php.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require __DIR__ . '/accesssite.php';

$enc = array( 'expMatrixManager', 'encode' );
$behave = function ( $how ) use ( $options ) { file_put_contents( $options['fake'] . '/behave', $how ); };
$body = function ( $key ) use ( $options ) { return (string)@file_get_contents( $options['fake'] . '/' . hash( 'sha256', $key ) . '.body' ); };
$user( 'uploader', array( $readerRole, $role( 'Uploader', array( array( 'expmatrix', 'upload' ) ) ) ) );
$uploader = new expMatrixTestBrowser( "uploader$run" );
$uploader->ask( '' );
$boss = $browsers['administrator'];
$mine = "uploads/$run/";
/** One question: the JSON, or array( 'none' => status ) */
$call = function ( $browser, $action, $post = null, $token = true ) {
    $a = $browser->ask( "expmatrix/panel/$action", $post, $token );
    $json = json_decode( $a['body'], true );
    return is_array( $json ) ? $json : array( 'none' => $a['status'] );
};
$file = function ( $text, $name ) use ( $options ) {
    $path = $options['fake'] . '/send-' . md5( $text ) . '.txt';
    file_put_contents( $path, $text );
    return new CURLFile( $path, 'text/plain', $name );
};

// ---- who may ask what
$reads = array( 'list' => 'list/(folder)/' . $enc( $mine ), 'tree' => 'tree/(folder)/' . $enc( $mine ), 'file' => 'file/(file)/' . $enc( $mine . 'open.pdf' ), 'token' => 'token' );
$changes = array( 'names' => array( 'folder' => $mine, 'names' => '["a.txt"]' ), 'upload' => array( 'folder' => $mine, 'UploadFile' => $file( 'hello', 'a.txt' ) ), 'folder' => array( 'folder' => $mine, 'name' => 'new' ),
                  'copy' => array( 'key' => $mine . 'open.pdf', 'new' => $mine . 'copy.pdf' ), 'rename' => array( 'key' => $mine . 'other.pdf', 'new' => $mine . 'moved.pdf' ), 'delete' => array( 'key' => $mine . 'other.pdf', 'used' => '1' ) );
$before = $writes();
foreach ( array( 'visitor', 'member', 'editor' ) as $name )
{
    foreach ( $reads as $what => $url )
        $ok( "$name: $what gives nothing", isset( $call( $browsers[$name], $url )['none'] ) );
    foreach ( $changes as $what => $post )
        $ok( "$name: $what gives nothing", isset( $call( $browsers[$name], $what, $post )['none'] ) );
}
foreach ( $reads as $what => $url )
{
    $a = $browsers['reader']->ask( "expmatrix/panel/$url" );
    $ok( "reader: $what answers, and no cache keeps it", $a['status'] === 200 && is_array( json_decode( $a['body'], true ) ) && strpos( $a['headers'], 'cache-control: private, no-store' ) !== false
         && strpos( $a['headers'], 'content-type: application/json' ) !== false && strpos( $a['headers'], 'nosniff' ) !== false, $a['status'] . $a['headers'] );
    $ok( "$what by POST: nothing", isset( $call( $boss, strtok( $url, '/' ), array( 'x' => '1' ) )['none'] ) );
}
foreach ( $changes as $what => $post )
{
    $a = $call( $browsers['reader'], $what, $post );
    $ok( "reader: $what is refused", isset( $a['error'] ) && !isset( $a['key'] ) && !isset( $a['names'] ), json_encode( $a ) );
    $a = $call( $boss, $what, $post, false );
    $ok( "administrator without the form token: $what is refused", isset( $a['none'] ), json_encode( $a ) );
    $a = $call( $boss, $what . '?' . http_build_query( array_filter( $post, 'is_string' ) ) );
    $ok( "administrator by GET: $what gives nothing", isset( $a['none'] ), json_encode( $a ) );
}
foreach ( array( 'rename', 'delete' ) as $what )
    $ok( "uploader: $what is refused", isset( $call( $uploader, $what, $changes[$what] )['error'] ) );
$ok( 'an action that is not known: nothing', isset( $call( $boss, 'purge', array( 'key' => $mine ) )['none'] ) && isset( $call( $boss, '' )['none'] ) );
$ok( 'all of this wrote nothing', $writes() === $before );

// ---- outside of the prefix, and paths that are none
$seed( 'Media/keep.pdf', 'keep' );
foreach ( array( 'Media/', '', '../', 'uploads/../Media/', '/uploads/', 'uploads', "uploads/a\n/", 'uploads//x/' ) as $folder )
    foreach ( array( 'names' => array( 'names' => '["a.txt"]' ), 'upload' => array( 'UploadFile' => $file( 'hello', 'a.txt' ) ), 'folder' => array( 'name' => 'new' ) ) as $what => $post )
    {
        $a = $call( $boss, $what, $post + array( 'folder' => $folder ) );
        $ok( "$what in " . json_encode( $folder, JSON_UNESCAPED_SLASHES ) . ' is refused', isset( $a['error'] ) || isset( $a['none'] ), json_encode( $a ) );
    }
foreach ( array( 'Media/x.pdf', '../x.pdf', 'uploads/../Media/x.pdf', '/uploads/x.pdf', 'uploads//x.pdf', "uploads/a\nb.pdf", 'uploads/', 'uploads/x.php', 'uploads/x.php.pdf', '' ) as $target )
    foreach ( array( 'copy', 'rename' ) as $what )
    {
        $a = $call( $boss, $what, array( 'key' => $mine . 'other.pdf', 'new' => $target ) );
        $ok( "$what to " . json_encode( $target, JSON_UNESCAPED_SLASHES ) . ' is refused', isset( $a['error'] ) || isset( $a['none'] ), json_encode( $a ) );
    }
foreach ( array( 'Media/keep.pdf', '../x', 'uploads/', '' ) as $key )
    foreach ( array( 'copy', 'rename', 'delete' ) as $what )
    {
        $a = $call( $boss, $what, array( 'key' => $key, 'new' => $mine . 'taken-over.pdf', 'used' => '1' ) );
        $ok( "$what of " . json_encode( $key, JSON_UNESCAPED_SLASHES ) . ' is refused', isset( $a['error'] ) || isset( $a['none'] ), json_encode( $a ) );
    }
foreach ( array( 'list/(folder)/!!!', 'list/(folder)/' . $enc( 'no-slash' ), 'list/(next)/***', 'tree', 'file', 'file/(file)/' . $enc( 'uploads/' ) ) as $url )
    $ok( "an address that is none: $url", isset( $call( $boss, $url )['none'] ) );
$ok( 'all of this wrote nothing', $writes() === $before && $body( 'Media/keep.pdf' ) === 'keep' );

// ---- names
$heldObject = eZContentFunctions::createAndPublishObject( array( 'creator_id' => 14, 'class_identifier' => "matrix_$run", 'parent_node_id' => 2, 'attributes' => array( 'title' => 'Holds a path' ) ) );
$heldMap = $heldObject->dataMap();
$heldAttribute = $heldMap['file'];
$a = $call( $uploader, 'names', array( 'folder' => $mine, 'names' => json_encode( array( 'open.pdf', 'free one.txt', 'x.php', '../../closed.pdf', 'ü.txt' ) ) ) );
$rows = isset( $a['names'] ) ? $a['names'] : array();
$ok( 'names: a taken one gets a free one', $rows[0] === array( 'name' => 'open.pdf', 'taken' => true, 'free' => 'open-1.pdf' ), json_encode( $a ) );
$ok( 'names: a free one stays, as it will be stored', $rows[1] === array( 'name' => 'free_one.txt', 'taken' => false, 'free' => 'free_one.txt' ) );
$ok( 'names: an ending that is refused', isset( $rows[2]['error'] ) );
$ok( 'names: folders in a name do not count', $rows[3]['name'] === 'closed.pdf' && $rows[3]['taken'] === true );
$db->query( "UPDATE ezcontentobject_attribute SET data_text='{$mine}held.pdf' WHERE id=" . (int)$heldAttribute->attribute( 'id' ) . ' AND version=' . (int)$heldAttribute->attribute( 'version' ) );
$a = $call( $uploader, 'names', array( 'folder' => $mine, 'names' => '["held.pdf"]' ) );
$ok( 'names: one that content holds counts as taken, though its file is gone', $a === array( 'names' => array( array( 'name' => 'held.pdf', 'taken' => true, 'free' => 'held-1.pdf' ) ) ), json_encode( $a ) );
$before = $writes();
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'new', 'held.pdf' ) ) );
$ok( 'upload: a name that content holds is refused by the server, though its file is gone', !empty( $a['taken'] ) && strpos( $a['error'], 'Content still has' ) === 0 && $writes() === $before && $body( $mine . 'held.pdf' ) === '', json_encode( $a ) );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'new', 'held.pdf' ), 'again' => '1' ) );
$ok( '... also when it is tried again', !empty( $a['taken'] ) && $writes() === $before, json_encode( $a ) );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'new', 'held.pdf.txt' ) ) );
$ok( '... a longer name is another one', isset( $a['key'] ), json_encode( $a ) );
foreach ( array( 'no list' => 'x', 'numbers' => '[1]', 'lists' => '[["a"]]', 'too many' => json_encode( array_fill( 0, 201, 'a.txt' ) ) ) as $what => $names )
    $ok( "names, $what: nothing", isset( $call( $uploader, 'names', array( 'folder' => $mine, 'names' => $names ) )['none'] ) );

// ---- uploads
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'hello', 'a.txt' ) ) );
$ok( 'upload', $a === array( 'key' => $mine . 'a.txt' ) && $body( $mine . 'a.txt' ) === 'hello', json_encode( $a ) );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'other', 'a.txt' ) ) );
$ok( 'upload: a taken name is refused and named so', !empty( $a['taken'] ) && isset( $a['error'] ) && $body( $mine . 'a.txt' ) === 'hello', json_encode( $a ) );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'other', 'a.txt' ), 'again' => '1' ) );
$ok( 'upload, tried again: another content under this name is refused', !empty( $a['taken'] ) && $body( $mine . 'a.txt' ) === 'hello', json_encode( $a ) );
$before = $writes();
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'hello', 'a.txt' ), 'again' => '1' ) );
$ok( 'upload, tried again: the same content is there, nothing is written', $a === array( 'key' => $mine . 'a.txt' ) && $writes() === $before, json_encode( $a ) );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( '%PDF open', 'open.pdf' ), 'again' => '1' ) );
$ok( 'upload, tried again: a file that is not of this extension is never taken for it', !empty( $a['taken'] ), json_encode( $a ) );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'hello', 'a.txt' ), 'name' => '../../b c.txt' ) );
$ok( 'upload under another name: folders in it do not count', $a === array( 'key' => $mine . 'b_c.txt' ), json_encode( $a ) );
$ok( 'upload under a refused ending', isset( $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'hello', 'a.txt' ), 'name' => 'b.php' ) )['error'] ) );
$ok( 'upload without a file', isset( $call( $uploader, 'upload', array( 'folder' => $mine ) )['error'] ) );
$behave( 'heads:0' );
$a = $call( $uploader, 'upload', array( 'folder' => $mine, 'UploadFile' => $file( 'hello', 'busy.txt' ) ) );
$behave( '' );
$ok( 'S3 answers 503: the browser is told to try again', !empty( $a['again'] ) && !$inBucket( $mine . 'busy.txt' ), json_encode( $a ) );

// ---- folder, copy, rename, delete
$a = $call( $uploader, 'folder', array( 'folder' => $mine, 'name' => 'New one' ) );
$ok( 'new folder', $a === array( 'key' => $mine . 'New_one/' ) && $inBucket( $mine . 'New_one/' ), json_encode( $a ) );
$ok( 'new folder: a taken name is refused', !empty( $call( $uploader, 'folder', array( 'folder' => $mine, 'name' => 'New one' ) )['taken'] ) );
$a = $call( $uploader, 'copy', array( 'key' => $mine . 'a.txt', 'new' => $mine . 'New_one/a.txt' ) );
$ok( 'copy', isset( $a['key'] ) && $body( $mine . 'New_one/a.txt' ) === 'hello' && $body( $mine . 'a.txt' ) === 'hello', json_encode( $a ) );
$a = $call( $uploader, 'copy', array( 'key' => $mine . 'a.txt', 'new' => $mine . 'open.pdf' ) );
$ok( 'copy never overwrites', !empty( $a['taken'] ) && $body( $mine . 'open.pdf' ) === '%PDF open', json_encode( $a ) );
$a = $call( $boss, 'rename', array( 'key' => $mine . 'a.txt', 'new' => $mine . 'open.pdf' ) );
$ok( 'rename never overwrites', !empty( $a['taken'] ) && $body( $mine . 'open.pdf' ) === '%PDF open' && $body( $mine . 'a.txt' ) === 'hello', json_encode( $a ) );
foreach ( array( 'copyerror', 'truncate' ) as $how )
{
    $behave( $how );
    $a = $call( $boss, 'rename', array( 'key' => $mine . 'a.txt', 'new' => $mine . "$how.txt" ) );
    $behave( '' );
    $ok( "rename, the copy fails ($how): the old file stays", isset( $a['error'] ) && $body( $mine . 'a.txt' ) === 'hello', json_encode( $a ) );
}
$before = $writes();
foreach ( array( 'copy' => $uploader, 'rename' => $boss ) as $what => $who )
{
    $a = $call( $who, $what, array( 'key' => $mine . 'a.txt', 'new' => $mine . 'held.pdf', 'repoint' => '1' ) );
    $ok( "$what to a name that content holds, though its file is gone: refused", !empty( $a['taken'] ) && strpos( $a['error'], 'Content still has' ) === 0 && $writes() === $before && $body( $mine . 'held.pdf' ) === '', json_encode( $a ) );
}
// the content that holds the old name is no obstacle: it gets the new path, there and back again
$holds = function ( $path = null ) use ( $db, $heldAttribute )
{
    if ( $path !== null )
        $db->query( "UPDATE ezcontentobject_attribute SET data_text='" . $db->escapeString( $path ) . "' WHERE id=" . (int)$heldAttribute->attribute( 'id' ) );
    $rows = $db->arrayQuery( 'SELECT data_text FROM ezcontentobject_attribute WHERE id=' . (int)$heldAttribute->attribute( 'id' ) );
    return $rows[0]['data_text'];
};
$call( $uploader, 'copy', array( 'key' => $mine . 'a.txt', 'new' => $mine . 'used.txt' ) );
$holds( $mine . 'used.txt' );
foreach ( array( 'rename' => array( 'used.txt', 'used2.txt' ), 'rename back' => array( 'used2.txt', 'used.txt' ), 'move' => array( 'used.txt', 'New_one/used.txt' ) ) as $what => $names )
{
    $a = $call( $boss, 'rename', array( 'key' => $mine . $names[0], 'new' => $mine . $names[1], 'repoint' => '1' ) );
    $ok( "$what a file that content uses: done, and the content has the new path", isset( $a['key'] ) && $holds() === $mine . $names[1] && $body( $mine . $names[1] ) === 'hello', json_encode( $a ) . $holds() );
}
$holds( $mine . 'held.pdf' );
$a = $call( $boss, 'rename', array( 'key' => $mine . 'a.txt', 'new' => $mine . 'moved.txt' ) );
$ok( 'rename: the copy is there, the old file gone', !empty( $a['deleted'] ) && $body( $mine . 'moved.txt' ) === 'hello' && !$inBucket( $mine . 'a.txt' ), json_encode( $a ) );
$a = $call( $boss, 'rename', array( 'key' => $mine . 'other.pdf', 'new' => $mine . 'other-copy.pdf' ) );
$ok( 'rename: an old file that is not of this extension stays', isset( $a['deleted'] ) && $a['deleted'] === false && $inBucket( $mine . 'other.pdf' ), json_encode( $a ) );
$a = $call( $boss, 'delete', array( 'key' => $mine . 'other.pdf', 'used' => '1' ) );
$ok( 'delete: a file that is not of this extension stays', isset( $a['error'] ) && $inBucket( $mine . 'other.pdf' ), json_encode( $a ) );
$used = $make( 'Used', $mine . 'moved.txt', 1 );
$a = $call( $boss, 'delete', array( 'key' => $mine . 'moved.txt' ) );
$ok( 'delete: a file that content uses asks first', isset( $a['error'] ) && $inBucket( $mine . 'moved.txt' ), json_encode( $a ) );
$a = $call( $boss, 'file/(file)/' . $enc( $mine . 'moved.txt' ) );
$ok( 'file: says which content uses it', isset( $a['objects'] ) && $a['count'] === 1 && $a['objects'] === array( 'Used' ), json_encode( $a ) );
$a = $call( $boss, 'delete', array( 'key' => $mine . 'New_one/a.txt' ) );
$ok( 'delete', $a === array( 'deleted' => true ) && !$inBucket( $mine . 'New_one/a.txt' ), json_encode( $a ) );

// ---- list and tree
$a = $call( $browsers['reader'], $reads['list'] );
$ok( 'list: files and folders of this folder only', in_array( 'New_one', array_column( $a['folders'], 'name' ), true ) && in_array( $mine . 'open.pdf', array_column( $a['files'], 'key' ), true ) && strpos( json_encode( $a ), 'keep.pdf' ) === false, json_encode( $a ) );
$a = $call( $browsers['reader'], $reads['list'] . '/(search)/' . $enc( 'MOVED' ) );
$ok( 'list: search', array_column( $a['files'], 'name' ) === array( 'moved.txt' ), json_encode( $a ) );
$a = $call( $browsers['reader'], $reads['tree'] );
$ok( 'tree: files, no entries of folders', in_array( $mine . 'open.pdf', $a['keys'], true ) && !in_array( $mine . 'New_one/', $a['keys'], true ), json_encode( $a ) );
$a = $call( $uploader, 'token' );
$ok( 'token: the one of this session works', isset( $a['token'] ) && strlen( $a['token'] ) > 10 && isset( $call( $uploader, 'names', array( 'folder' => $mine, 'names' => '["z.txt"]', 'ezxform_token' => $a['token'] ), false )['names'] ), json_encode( $a ) );
$a = $call( $uploader, 'names', array( 'folder' => $mine, 'names' => '["z.txt"]', 'ezxform_token' => $browsers['editor']->token ), false );
$ok( 'token: the one of another session does not', isset( $a['none'] ), json_encode( $a ) );

$finish();
