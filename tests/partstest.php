<?php
/**
 * Uploads in parts (expmatrix/panel begin, part, parts, end, drop), asked over HTTP with real users.
 *
 * ONLY for a throwaway installation; options and settings as for accesstest.php, and the PHP of the web server
 * must take forms of more than 9 MB: upload_max_filesize and post_max_size, for example 64M. The test says so when they are smaller.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require __DIR__ . '/accesssite.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixparts.php';

$behave = function ( $how ) use ( $options ) { file_put_contents( $options['fake'] . '/behave', $how ); };
$stored = function ( $key ) use ( $options ) { $f = $options['fake'] . '/' . hash( 'sha256', $key ) . '.body'; return is_file( $f ) ? md5_file( $f ) : null; };
$pending = function () use ( $options ) { return count( glob( $options['fake'] . '/up-*' ) ); };
$uploaderRole = $role( 'Uploader', array( array( 'expmatrix', 'upload' ) ) );
$one = $user( 'uploader', array( $readerRole, $uploaderRole ) );
$user( 'second', array( $readerRole, $uploaderRole ) );
$uploader = new expMatrixTestBrowser( "uploader$run" );
$second = new expMatrixTestBrowser( "second$run" );
$uploader->ask( '' );
$second->ask( '' );
$mine = "uploads/$run/";
$call = function ( $browser, $action, $post, $token = true ) {
    $a = $browser->ask( "expmatrix/panel/$action", $post, $token );
    $json = json_decode( $a['body'], true );
    return is_array( $json ) ? $json : array( 'none' => $a['status'] );
};
$size = 2 * 8388608 + 1000;
$whole = $options['fake'] . '/whole.bin';
file_put_contents( $whole, random_bytes( $size ) );
$sum = md5_file( $whole );
$slice = function ( $number, $part = 8388608 ) use ( $options, $whole ) {
    $path = $options['fake'] . "/slice-$number.bin";
    file_put_contents( $path, file_get_contents( $whole, false, null, ( $number - 1 ) * $part, $part ) );
    return new CURLFile( $path, 'application/octet-stream', 'blob' );
};
$begin = function ( $name, $browser = null ) use ( $call, $uploader, $mine, $size ) { return $call( $browser ?: $uploader, 'begin', array( 'folder' => $mine, 'name' => $name, 'size' => $size ) ); };
$send = function ( $ticket, $number ) use ( $call, $uploader, $slice ) { return $call( $uploader, 'part', $ticket + array( 'number' => $number, 'PartFile' => $slice( $number ) ) ); };

// ---- without room for a part of 8 MB nothing below can pass
$ticket = $begin( 'Room.zip' );
if ( ( $ticket['part'] ?? 0 ) !== 8388608 )
{
    $ok( 'the web server takes parts of 8 MB', false, 'set upload_max_filesize and post_max_size of its PHP to 64M, and OnePieceLimit in expmatrix.ini not below 9216. The other tests of this file did not run. The answer was ' . json_encode( $ticket ) );
    $finish();
    exit( 1 );
}
$call( $uploader, 'drop', $ticket );

// ---- who may begin
foreach ( array( 'visitor', 'member', 'editor' ) as $name )
    $ok( "$name: begins nothing", isset( $begin( 'a.zip', $browsers[$name] )['none'] ) );
$ok( 'reader: begins nothing', isset( $begin( 'a.zip', $browsers['reader'] )['error'] ) );
$ok( 'without the form token: nothing', isset( $call( $uploader, 'begin', array( 'folder' => $mine, 'name' => 'a.zip', 'size' => $size ), false )['none'] ) );
foreach ( array( 'Media/', '', 'uploads/../Media/', '/uploads/' ) as $folder )
    $ok( 'begin in ' . json_encode( $folder, JSON_UNESCAPED_SLASHES ) . ' is refused', !isset( $call( $uploader, 'begin', array( 'folder' => $folder, 'name' => 'a.zip', 'size' => $size ) )['proof'] ) );
foreach ( array( 'a program' => array( 'x.php', $size ), 'no size' => array( 'a.zip', 0 ), 'less than nothing' => array( 'a.zip', -5 ), 'above FileSizeLimit' => array( 'a.zip', 1048576 * 1024 + 1 ), 'a taken name' => array( 'open.pdf', $size ) ) as $what => $case )
    $ok( "begin, $what: refused", isset( $call( $uploader, 'begin', array( 'folder' => $mine, 'name' => $case[0], 'size' => $case[1] ) )['error'] ) );
$heldObject = eZContentFunctions::createAndPublishObject( array( 'creator_id' => 14, 'class_identifier' => "matrix_$run", 'parent_node_id' => 2, 'attributes' => array( 'title' => 'Holds a path' ) ) );
$heldMap = $heldObject->dataMap();
$hold = function ( $path ) use ( $db, $heldMap ) { $db->query( "UPDATE ezcontentobject_attribute SET data_text='" . $db->escapeString( $path ) . "' WHERE id=" . (int)$heldMap['file']->attribute( 'id' ) ); };
$hold( $mine . 'held.zip' );
$ok( 'begin, a name that content holds: refused', !empty( $begin( 'held.zip' )['taken'] ) );
$ok( 'nothing was begun', $pending() === 0 );

// ---- one upload, with a part that comes twice and parts out of order
$ticket = $begin( 'Large file.zip' );
$ok( 'begin gives a ticket and no key of the bucket', isset( $ticket['proof'] ) && $ticket['key'] === $mine . 'Large_file.zip' && $ticket['part'] === 8388608 && strpos( json_encode( $ticket ), (string)expMatrixClient::setting( 'Key' ) ) === false, json_encode( $ticket ) );
$ok( 'part 3, then 1, then 1 again', $send( $ticket, 3 ) === array( 'number' => 3 ) && $send( $ticket, 1 ) === array( 'number' => 1 ) && $send( $ticket, 1 ) === array( 'number' => 1 ) );
$a = $call( $uploader, 'parts', $ticket );
$ok( 'parts: what S3 has', $a === array( 'parts' => array( 1, 3 ), 'gone' => false ), json_encode( $a ) );
$a = $call( $uploader, 'end', $ticket );
$ok( 'the end before all parts are there is refused, and there is no file', isset( $a['error'] ) && !$inBucket( $ticket['key'] ) && $pending() > 0, json_encode( $a ) );
foreach ( array( 'too short' => array( 2, 1000 ), 'another number' => array( 3, 8388608 ) ) as $what => $case )
{
    $path = $options['fake'] . '/wrong.bin';
    file_put_contents( $path, str_repeat( 'x', $case[1] ) );
    $a = $call( $uploader, 'part', $ticket + array( 'number' => $case[0], 'PartFile' => new CURLFile( $path, 'x/x', 'blob' ) ) );
    $ok( "a part of the wrong size, $what: refused, the browser sends it again", !empty( $a['again'] ), json_encode( $a ) );
}
foreach ( array( 0, 4, -1, 10001 ) as $number )
    $ok( "part $number is refused", isset( $call( $uploader, 'part', $ticket + array( 'number' => $number, 'PartFile' => $slice( 1 ) ) )['error'] ) );

// ---- the ticket
$before = $writes();
foreach ( array( 'key' => $mine . 'other.zip', 'upload' => 'abc', 'size' => $size + 1, 'part' => 6000000, 'time' => $ticket['time'] + 1, 'proof' => str_repeat( '0', 64 ) ) as $name => $value )
    foreach ( array( 'part', 'parts', 'end', 'drop' ) as $action )
    {
        $a = $call( $uploader, $action, array( $name => $value ) + $ticket + ( $action === 'part' ? array( 'number' => 2, 'PartFile' => $slice( 2 ) ) : array() ) );
        $ok( "$action with another $name is refused", isset( $a['error'] ), json_encode( $a ) );
    }
foreach ( array( 'part', 'parts', 'end', 'drop' ) as $action )
{
    $more = $action === 'part' ? array( 'number' => 2, 'PartFile' => $slice( 2 ) ) : array();
    $ok( "$action with the ticket of another user is refused", isset( $call( $second, $action, $ticket + $more )['error'] ) );
    $ok( "$action without the form token is refused", isset( $call( $uploader, $action, $ticket + $more, false )['none'] ) );
    foreach ( array( 'old' => 8 * 86400, 'nearly too old' => 6 * 86400 ) as $what => $age )
    {
        $time = time() - $age;
        $old = array( 'time' => $time, 'proof' => expMatrixClient::instance()->partsProof( $ticket['key'], 'unknown1', $size, $ticket['part'], $one->attribute( 'contentobject_id' ), $time ), 'upload' => 'unknown1' ) + $ticket;
        if ( $what === 'old' )
            $ok( "$action with a ticket of 8 days is refused", isset( $call( $uploader, $action, $old + $more )['error'] ) );
        elseif ( $action === 'parts' )
            $ok( 'a ticket of 6 days counts; S3 does not know the upload any more: gone', !empty( $call( $uploader, $action, $old )['gone'] ) );
    }
}
$ok( 'all of this wrote nothing', $writes() === $before );
$uploaderRole->removeUserAssignment( $one->attribute( 'contentobject_id' ) );
eZUser::purgeUserCacheByUserId( $one->attribute( 'contentobject_id' ) );
eZRole::expireCache();
$a = $send( $ticket, 2 );
$ok( 'the right is taken away in the middle: the next part is refused', isset( $a['error'] ) && $writes() === $before, json_encode( $a ) );
$uploaderRole->assignToUser( $one->attribute( 'contentobject_id' ) );
eZUser::purgeUserCacheByUserId( $one->attribute( 'contentobject_id' ) );
eZRole::expireCache();

$ok( 'the last part', $send( $ticket, 2 ) === array( 'number' => 2 ) );
$a = $call( $uploader, 'end', $ticket );
$ok( 'the end: the file is there, byte for byte, with our mark', $a === array( 'key' => $ticket['key'] ) && $stored( $ticket['key'] ) === $sum && expMatrixClient::instance()->head( $ticket['key'] )['own'] && $pending() === 0, json_encode( $a ) );
$a = $call( $uploader, 'end', $ticket );
$ok( 'the end once more (its answer was lost): the same answer, nothing new', $a === array( 'key' => $ticket['key'] ), json_encode( $a ) );
$ok( 'parts after the end: it is finished', $call( $uploader, 'parts', $ticket ) === array( 'key' => $ticket['key'] ) );

// ---- things that go wrong
$all = function ( $name ) use ( $begin, $send ) { $t = $begin( $name ); foreach ( array( 1, 2, 3 ) as $n ) $send( $t, $n ); return $t; };
$ticket = $begin( 'busy.zip' );
$behave( 'partfails' );
$a = $send( $ticket, 1 );
$behave( '' );
$ok( 'S3 answers 503 to a part: the browser is told to try again', !empty( $a['again'] ), json_encode( $a ) );
$ok( 'drop: the parts are gone', $call( $uploader, 'drop', $ticket ) === array( 'dropped' => true ) && $pending() === 0 );
$ok( 'drop once more is no error', $call( $uploader, 'drop', $ticket ) === array( 'dropped' => true ) );

$ticket = $begin( 'short.zip' );
$send( $ticket, 1 );
$behave( 'truncate' );
$send( $ticket, 2 );
$behave( '' );
$send( $ticket, 3 );
$before = $writes();
$a = $call( $uploader, 'end', $ticket );
$ok( 'S3 has another sum of sizes: no end is sent, there is no file', isset( $a['error'] ) && $writes() === $before && !$inBucket( $ticket['key'] ), json_encode( $a ) );
$call( $uploader, 'drop', $ticket );

$ticket = $all( 'late.zip' );
$seed( $ticket['key'], 'somebody was faster' );
$a = $call( $uploader, 'end', $ticket );
$ok( 'the name was taken meanwhile: refused, the other file is as it was, the parts are given up', !empty( $a['taken'] ) && $stored( $ticket['key'] ) === md5( 'somebody was faster' ) && $pending() === 0, json_encode( $a ) );
$a = $call( $uploader, 'end', $ticket );
$ok( '... and asked once more it does not take that file for its own', isset( $a['error'] ), json_encode( $a ) );

// the same with a service that ignores If-None-Match: the look before the end is all there is
$ticket = $all( 'late2.zip' );
$seed( $ticket['key'], 'somebody was faster' );
$behave( 'noconditions' );
$a = $call( $uploader, 'end', $ticket );
$behave( '' );
$ok( 'the same where the service ignores the condition', !empty( $a['taken'] ) && $stored( $ticket['key'] ) === md5( 'somebody was faster' ) && $pending() === 0, json_encode( $a ) );
$ticketA = $all( 'both2.zip' );
$ticketB = $all( 'both2.zip' );
$behave( 'noconditions' );
$first = $call( $uploader, 'end', $ticketA );
$a = $call( $uploader, 'end', $ticketB );
$behave( '' );
$ok( '... the same file twice: the second is told it is there', $first === array( 'key' => $ticketA['key'] ) && $a === $first && $stored( $ticketA['key'] ) === $sum && $pending() === 0, json_encode( $a ) );
$ticket = $all( 'denied.zip' );
$behave( 'headdenied' );
$a = $call( $uploader, 'end', $ticket );
$behave( '' );
$ok( 'the look before the end is refused (403): an error, not a free name, and no file', isset( $a['error'] ) && empty( $a['taken'] ) && !$inBucket( $ticket['key'] ), json_encode( $a ) );
$ok( '... the parts are still there, and the next try works', $call( $uploader, 'end', $ticket ) === array( 'key' => $ticket['key'] ) && $stored( $ticket['key'] ) === $sum );

$ticket = $all( 'heldlater.zip' );
$hold( $ticket['key'] );
$a = $call( $uploader, 'end', $ticket );
$ok( 'content took the name meanwhile: refused, no file', !empty( $a['taken'] ) && !$inBucket( $ticket['key'] ), json_encode( $a ) );
$ok( '... and its parts are given up', $pending() === 0 );

$ticket = $all( 'lost.zip' );
$behave( 'endlost' );
$a = $call( $uploader, 'end', $ticket );
$behave( '' );
$ok( 'the end is carried out but answers 500: try again', !empty( $a['again'] ), json_encode( $a ) );
$a = $call( $uploader, 'end', $ticket );
$ok( '... and the next try finds the finished file', $a === array( 'key' => $ticket['key'] ) && $stored( $ticket['key'] ) === $sum, json_encode( $a ) );
// two browsers send the same file under one name
$ticketA = $all( 'both.zip' );
$ticketB = $all( 'both.zip' );
$ok( 'the same file twice: both are told it is there', $call( $uploader, 'end', $ticketA ) === array( 'key' => $ticketA['key'] ) && $call( $uploader, 'end', $ticketB ) === array( 'key' => $ticketA['key'] ) && $stored( $ticketA['key'] ) === $sum );
$ok( '... and no parts are left', $pending() === 0 );
$ok( '... asked once more: the same answer', $call( $uploader, 'end', $ticketB ) === array( 'key' => $ticketA['key'] ) );

// a bucket with KMS: the ETag says nothing about the content, so a file whose last answer was lost is not known as the own one
$ticket = $all( 'kms.zip' );
$behave( 'kmslost' );
$a = $call( $uploader, 'end', $ticket );
$behave( '' );
$ok( 'KMS, the last answer is lost: try again', !empty( $a['again'] ), json_encode( $a ) );
$a = $call( $uploader, 'parts', $ticket );
$ok( '... S3 does not know the upload any more', !empty( $a['gone'] ), json_encode( $a ) );
$ok( '... a new begin finds the name taken, and the file is there, byte for byte', !empty( $begin( 'kms.zip' )['taken'] ) && $stored( $ticket['key'] ) === $sum && $pending() === 0 );
$ticket = $all( 'inside.zip' );
$behave( 'enderror' );
$a = $call( $uploader, 'end', $ticket );
$behave( '' );
$ok( 'an error inside of a 200 is an error', isset( $a['error'] ) && !$inBucket( $ticket['key'] ), json_encode( $a ) );
$ok( '... and the next try works', isset( $call( $uploader, 'end', $ticket )['key'] ) );

// ---- what is left behind
$new = $begin( 'new.zip' );
$old = $begin( 'old.zip' );
$send( $old, 1 );
$foreign = $options['fake'] . '/up-foreign';
file_put_contents( "$foreign.key", json_encode( array( 'key' => $mine . 'foreign.zip', 'headers' => array() ) ) );
file_put_contents( "$foreign.1", 'x' );
$rows = $db->arrayQuery( "SELECT name, value FROM ezsite_data WHERE name LIKE 'expmatrix%parts%'" );
foreach ( $rows as $one )
    if ( strpos( $one['value'], $old['upload'] ) !== false )
        $db->query( "UPDATE ezsite_data SET value='" . $db->escapeString( str_replace( (string)$old['time'], (string)( $old['time'] - 8 * 86400 ), $one['value'] ) ) . "' WHERE name='" . $one['name'] . "'" );
file_put_contents( $options['fake'] . '/requests.log', '' );
$n = expMatrixParts::cleanUp( expMatrixClient::instance() );
$log = file_get_contents( $options['fake'] . '/requests.log' );
$has = function ( $id ) use ( $options ) { return (bool)glob( $options['fake'] . "/up-$id.*" ); };
$ok( 'cleaning gives up only the old one that was begun here', $n === 1 && !$has( $old['upload'] ) && $has( $new['upload'] ) && $has( 'foreign' ), "$n" );
$ok( '... and asks S3 for no list of uploads', substr_count( $log, "\n" ) === 1 && strpos( $log, '"DELETE"' ) !== false && strpos( $log, $old['upload'] ) !== false, $log );
$ok( '... the second time there is nothing to do', expMatrixParts::cleanUp( expMatrixClient::instance() ) === 0 );
$call( $uploader, 'drop', $new );
array_map( 'unlink', array_merge( glob( "$foreign.*" ), glob( $options['fake'] . '/slice-*' ), array( $whole ) ) );

$finish();
