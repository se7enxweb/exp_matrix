<?php
/**
 * The write lock and the client against a stand-in for S3 on this machine: php extension/exp_matrix/tests/locktest.php
 * Needs no kernel, no database, no network.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require __DIR__ . '/../classes/expmatrixclient.php';
require __DIR__ . '/harness.php';

$t = new expMatrixTestHarness();
$local = "$t->dir/local.txt";
file_put_contents( $local, 'hello world' );
$t->seed( 'Media/old file.txt', 'an old file', array( 'content-type' => 'text/plain', 'content-disposition' => 'attachment', 'x-amz-meta-colour' => 'blue' ) );
$t->seed( 'x-uploads-test/foreign.txt', 'put there by somebody else' );
$in = 'x-uploads-test/a/new file.txt';

// ---- WriteAccess: missing, disabled, unknown
foreach ( array( 'missing' => null, 'disabled' => 'disabled', 'unknown (Enabled)' => 'Enabled', 'unknown (true)' => 'true', 'empty' => '' ) as $name => $access )
{
    $c = new expMatrixClient( $t->settings( $access ) );
    $t->refused( "WriteAccess $name: put", function () use ( $c, $local, $in ) { $c->put( $local, $in ); } );
    $t->refused( "WriteAccess $name: copy", function () use ( $c, $in ) { $c->copy( 'Media/old file.txt', $in ); } );
    $t->refused( "WriteAccess $name: delete", function () use ( $c ) { $c->delete( 'x-uploads-test/foreign.txt' ); } );
    $t->refused( "WriteAccess $name: signed form", function () use ( $c, $in ) { $c->signedForm( $in, 'text/plain', 100 ); } );
}

// ---- WriteAccess=prefix: the prefix itself
foreach ( array( '', '/', 'x/', 'abc/', 'x-uploads-test', '/x-uploads-test/', 'x-uploads-test//', 'x-uploads/../Media/', '../Media/', '....../', 'x-uploads%2f/', "x-uploads\n/", 'x uploads/' ) as $prefix )
{
    $c = new expMatrixClient( $t->settings( 'prefix', $prefix ) );
    // WritePrefix is trimmed as every setting is; a line break inside stays
    $t->refused( 'prefix ' . json_encode( $prefix ), function () use ( $c, $local, $prefix ) { $c->put( $local, $prefix . 'new.txt' ); } );
}

// ---- WriteAccess=prefix: the key
$c = new expMatrixClient( $t->settings( 'prefix' ) );
foreach ( array( 'Media/new.txt', 'new.txt', '', '/x-uploads-test/a.txt', 'x-uploads-test', 'x-uploads-test/', 'x-uploads-testing/a.txt', 'X-uploads-test/a.txt',
                 'x-uploads-test/../Media/a.txt', 'x-uploads-test/a/../../Media/a.txt', 'x-uploads-test/./a.txt', 'x-uploads-test//a.txt', 'x-uploads-test/a/',
                 'x-uploads-test/%2e%2e/Media/a.txt', 'x-uploads-test/%252e%252e/a.txt', 'x-uploads-test/..%2fMedia/a.txt', 'x-uploads-test/a%2f%2fb.txt',
                 'x-uploads-test/..\\a.txt', "x-uploads-test/a\nb.txt", "x-uploads-test/a\0.txt", "x-uploads-test/\xff.txt", 'x-uploads-test/' . str_repeat( 'a', 1024 ) ) as $key )
{
    $name = json_encode( substr( $key, 0, 40 ), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
    $t->refused( "put $name", function () use ( $c, $local, $key ) { $c->put( $local, $key ); } );
    $t->refused( "copy to $name", function () use ( $c, $key ) { $c->copy( 'Media/old file.txt', $key ); } );
    $t->refused( "delete $name", function () use ( $c, $key ) { $c->delete( $key ); } );
    $t->refused( "signed form $name", function () use ( $c, $key ) { $c->signedForm( $key, 'text/plain', 100 ); } );
}
$t->refused( 'signed form with ${filename}', function () use ( $c ) { $c->signedForm( 'x-uploads-test/${filename}', 'text/plain', 100 ); } );

// ---- a new folder: an empty file, only below the prefix, never the prefix itself, never twice
foreach ( array( 'Media/new', 'x-uploads-test', 'x-uploads-test/', 'x-uploads-test//', 'x-uploads-test/../a', 'x-uploads-test/a//b', '' ) as $folder )
    $t->refused( 'folder ' . json_encode( $folder, JSON_UNESCAPED_SLASHES ), function () use ( $c, $folder ) { $c->createFolder( $folder ); } );
$c->createFolder( 'x-uploads-test/new folder' );
$t->ok( 'a folder below the prefix', $t->stored( 'x-uploads-test/new folder/' ) === '' );
$t->fails( 'the same folder again', function () use ( $c ) { $c->createFolder( 'x-uploads-test/new folder/' ); }, 'already' );
$t->requests();
$t->refused( 'a folder is not deleted', function () use ( $c ) { $c->delete( 'x-uploads-test/new folder/' ); } );
$t->refused( 'a file with content is no folder', function () use ( $c, $local ) { $c->put( $local, 'x-uploads-test/b/' ); } );

// ---- two settings files: the stricter one wins
foreach ( array(
    'none' => array( array( array( '', '' ), array( '', '' ) ), 'disabled', '' ),
    'only the old file' => array( array( array( '', '' ), array( 'prefix', 'uploads/' ) ), 'prefix', 'uploads/' ),
    'enabled and disabled' => array( array( array( 'enabled', '' ), array( 'disabled', '' ) ), 'disabled', '' ),
    'enabled and prefix' => array( array( array( 'enabled', '' ), array( 'prefix', 'uploads/' ) ), 'prefix', 'uploads/' ),
    'enabled and an unknown word' => array( array( array( 'enabled', '' ), array( 'yes', '' ) ), 'disabled', '' ),
    'the longer prefix' => array( array( array( 'prefix', 'uploads/' ), array( 'prefix', 'uploads/new/' ) ), 'prefix', 'uploads/new/' ),
    'the longer prefix, turned' => array( array( array( 'prefix', 'uploads/new/' ), array( 'prefix', 'uploads/' ) ), 'prefix', 'uploads/new/' ),
    'prefixes apart' => array( array( array( 'prefix', 'uploads/' ), array( 'prefix', 'other/' ) ), 'disabled', '' ),
    'one bad prefix' => array( array( array( 'prefix', 'uploads/' ), array( 'prefix', 'uploads/../a/' ) ), 'disabled', '' ),
    'prefix in one file, mode in the other' => array( array( array( 'prefix', '' ), array( '', 'uploads/' ) ), 'prefix', 'uploads/' ),
    'enabled twice' => array( array( array( 'enabled', '' ), array( 'enabled', '' ) ), 'enabled', '' ),
) as $name => $case )
    $t->ok( "two files: $name", expMatrixLock::combine( $case[0] ) === array( $case[1], $case[2] ), json_encode( expMatrixLock::combine( $case[0] ) ) );

// ---- which settings file counts: access data from one file only, writing only by that file's own word
$new = array( 'Key' => 'NEWKEY', 'SecretKey' => 'new-secret', 'Bucket' => 'new-bucket', 'Region' => 'eu-west-1' );
$old = array( 'Key' => 'OLDKEY', 'SecretKey' => 'old-secret', 'Bucket' => 'old-bucket', 'Endpoint' => 'https://s3.example.com', 'PathStyle' => 'disabled' );
$enabled = array( 'WriteAccess' => 'enabled' );
$disabled = array( 'WriteAccess' => 'disabled' );
$inside = array( 'WriteAccess' => 'prefix', 'WritePrefix' => 'uploads/' );
// name => expmatrix.ini, s3.ini, then Key, SecretKey, Bucket, Region, Endpoint, PathStyle, WriteAccess, WritePrefix
foreach ( array(
    'only the new file' => array( $new + $enabled, array(), 'NEWKEY,new-secret,new-bucket,eu-west-1,,,enabled,' ),
    'only the old file' => array( array(), $old + $inside, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,prefix,uploads/' ),
    'only the old file, without WriteAccess' => array( array(), $old, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,disabled,' ),
    'enabled in the new file, bucket in the old one without a word' => array( $enabled, $old, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,disabled,' ),
    'enabled in both, bucket in the old one' => array( $enabled, $old + $enabled, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,enabled,' ),
    'disabled in the new file, prefix in the old one' => array( $disabled, $old + $inside, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,disabled,' ),
    'bucket in both, enabled in the old one only' => array( $new, $old + $enabled, 'NEWKEY,new-secret,new-bucket,eu-west-1,,,disabled,' ),
    'bucket in both, enabled and prefix' => array( $new + $enabled, $old + $inside, 'NEWKEY,new-secret,new-bucket,eu-west-1,,,prefix,uploads/' ),
    'only a bucket in the new file, a key in the old one' => array( array( 'Bucket' => 'new-bucket' ) + $enabled, $old + $enabled, ',,new-bucket,,,,enabled,' ),
    'only a key in the new file, a bucket in the old one' => array( array( 'Key' => 'NEWKEY' ) + $enabled, $old + $enabled, 'NEWKEY,,,,,,enabled,' ),
    'only a secret in the new file' => array( array( 'SecretKey' => 'new-secret', 'Region' => 'eu-west-1' ) + $enabled, $old + $enabled, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,enabled,' ),
    'blanks are no value' => array( array( 'Bucket' => '  ', 'Key' => '' ) + $enabled, $old + $enabled, 'OLDKEY,old-secret,old-bucket,,https://s3.example.com,disabled,enabled,' ),
    'a list as WriteAccess' => array( $new + array( 'WriteAccess' => array( 'enabled' ) ), array(), 'NEWKEY,new-secret,new-bucket,eu-west-1,,,disabled,' ),
    'nothing at all' => array( array(), array(), ',,,,,,disabled,' ),
) as $name => $case )
{
    $files = array( 'expmatrix.ini' => $case[0], 's3.ini' => $case[1] );
    $got = array();
    foreach ( array( 'Key', 'SecretKey', 'Bucket', 'Region', 'Endpoint', 'PathStyle', 'WriteAccess', 'WritePrefix' ) as $variable )
        $got[] = expMatrixClient::resolve( $files, $variable );
    $t->ok( "files: $name", implode( ',', $got ) === $case[2], implode( ',', $got ) );
}
$files = array( 'expmatrix.ini' => $new + array( 'DownloadLinks' => 'signed', 'AllowedFileExtensions' => array() ), 's3.ini' => $old + array( 'Timeout' => 3, 'DownloadLinks' => 'public', 'AllowedFileExtensions' => array( 'pdf' ) ) );
$t->ok( 'files: other values one by one', expMatrixClient::resolve( $files, 'Timeout' ) === 3 && expMatrixClient::resolve( $files, 'DownloadLinks' ) === 'signed'
                                          && expMatrixClient::resolve( $files, 'AllowedFileExtensions' ) === array( 'pdf' ) && expMatrixClient::resolve( $files, 'MinsAgo', 60 ) === 60 );

// ---- the last check, on finished requests nobody in the extension makes
$base = $t->endpoint . '/fake-bucket';
$lock = $c->lock();
$put = array( 'if-none-match' => '*', expMatrixLock::MARK_HEADER => 'm' );
$bad = array(
    'PUT ?acl' => array( 'PUT', "$base/x-uploads-test/a?acl", $put ),
    'PUT with an empty query' => array( 'PUT', "$base/x-uploads-test/a?", $put ),
    'PUT bucket ?policy' => array( 'PUT', "$base/?policy", $put ),
    'PUT bucket ?cors' => array( 'PUT', "$base/?cors", $put ),
    'PUT bucket ?lifecycle' => array( 'PUT', "$base/?lifecycle", $put ),
    'PUT ?partNumber' => array( 'PUT', "$base/x-uploads-test/a?partNumber=1&uploadId=1", $put ),
    'POST bucket ?delete' => array( 'POST', "$base/?delete", array() ),
    'POST' => array( 'POST', "$base/x-uploads-test/a", $put ),
    'PATCH' => array( 'PATCH', "$base/x-uploads-test/a", $put ),
    'method in lower case' => array( 'put', "$base/x-uploads-test/a", $put ),
    'DELETE bucket' => array( 'DELETE', "$base/", array( 'if-match' => '"x"' ) ),
    'DELETE without If-Match' => array( 'DELETE', "$base/x-uploads-test/a", array() ),
    'DELETE with If-Match *' => array( 'DELETE', "$base/x-uploads-test/a", array( 'if-match' => '*' ) ),
    'DELETE ?versionId' => array( 'DELETE', "$base/x-uploads-test/a?versionId=1", array( 'if-match' => '"x"' ) ),
    'PUT without If-None-Match' => array( 'PUT', "$base/x-uploads-test/a", array( expMatrixLock::MARK_HEADER => 'm' ) ),
    'PUT without the mark' => array( 'PUT', "$base/x-uploads-test/a", array( 'if-none-match' => '*' ) ),
    'PUT with x-amz-acl' => array( 'PUT', "$base/x-uploads-test/a", $put + array( 'x-amz-acl' => 'public-read' ) ),
    'PUT with x-amz-grant-read' => array( 'PUT', "$base/x-uploads-test/a", $put + array( 'x-amz-grant-read' => 'x' ) ),
    'PUT with x-amz-tagging' => array( 'PUT', "$base/x-uploads-test/a", $put + array( 'x-amz-tagging' => 'x' ) ),
    'PUT with a line break in a header' => array( 'PUT', "$base/x-uploads-test/a", array( 'content-type' => "a\r\nx-amz-acl: public-read" ) + $put ),
    'COPY from another bucket' => array( 'PUT', "$base/x-uploads-test/a", $put + array( 'x-amz-copy-source' => '/other/a' ) ),
    'PUT encoded ..' => array( 'PUT', "$base/x-uploads-test/%2e%2e/Media/a", $put ),
    'PUT to another host' => array( 'PUT', 'http://127.0.0.1:1/fake-bucket/x-uploads-test/a', $put ),
    'PUT to another bucket' => array( 'PUT', $t->endpoint . '/fake-bucket2/x-uploads-test/a', $put ),
    'GET ?acl' => array( 'GET', "$base/x-uploads-test/a?acl", array() ),
    'GET bucket ?policy' => array( 'GET', "$base/?policy", array() ),
);
foreach ( $bad as $name => $r )
    $t->refused( "final check: $name", function () use ( $lock, $r, $base ) { $lock->check( $r[0], $r[1], $r[2], $base, 'fake-bucket' ); } );
$enabled = ( new expMatrixClient( $t->settings( 'enabled' ) ) )->lock();
foreach ( array( 'PUT ?acl', 'PUT bucket ?policy', 'PUT bucket ?cors', 'PUT bucket ?lifecycle', 'POST bucket ?delete', 'PUT without If-None-Match', 'PUT with x-amz-acl', 'DELETE without If-Match' ) as $name )
    $t->refused( "WriteAccess=enabled, final check: $name", function () use ( $enabled, $bad, $name, $base ) { $enabled->check( $bad[$name][0], $bad[$name][1], $bad[$name][2], $base, 'fake-bucket' ); } );
$send = new ReflectionMethod( 'expMatrixClient', 'send' );
$t->ok( 'send() is private and the class final', $send->isPrivate() && ( new ReflectionClass( 'expMatrixClient' ) )->isFinal() );

// ---- what is allowed
$t->requests();
$file = $c->put( $local, $in, 'text/plain' );
$requests = $t->requests();
$sent = array_values( array_filter( $requests, function ( $r ) { return $r['method'] === 'PUT'; } ) );
$t->ok( 'put below the prefix', $t->stored( $in ) === 'hello world' && $file['size'] === 11 && $file['own'] );
$t->ok( 'exactly one write, never an ACL header', count( $sent ) === 1 && !preg_grep( '/acl|grant/', array_keys( $sent[0]['headers'] ) ) && $sent[0]['headers']['if-none-match'] === '*' );
$t->ok( 'the key goes out encoded', $sent[0]['uri'] === '/fake-bucket/x-uploads-test/a/new%20file.txt', $sent[0]['uri'] );
$t->fails( 'put on an existing key', function () use ( $c, $local, $in ) { $c->put( $local, $in ); }, 'exists already' );
$t->ok( '... without a write', $t->writes() === 0 );
$t->fails( 'put on a file of somebody else', function () use ( $c, $local ) { $c->put( $local, 'x-uploads-test/foreign.txt' ); }, 'exists already' );
$t->ok( '... which is as it was', $t->stored( 'x-uploads-test/foreign.txt' ) === 'put there by somebody else' );

$copy = $c->copy( 'Media/old file.txt', 'x-uploads-test/copy.txt' );
$t->ok( 'copy with a target below the prefix keeps type and metadata', strpos( $copy['type'], 'text/plain;' ) === 0 && $copy['keep'] == array( 'content-disposition' => 'attachment', 'x-amz-meta-colour' => 'blue' ) );
$t->ok( '... and the source', $t->stored( 'Media/old file.txt' ) === 'an old file' );
$t->fails( 'copy on an existing key', function () use ( $c, $in ) { $c->copy( 'Media/old file.txt', $in ); }, 'exists already' );
$t->fails( 'copy of a missing file', function () use ( $c ) { $c->copy( 'Media/none.txt', 'x-uploads-test/none.txt' ); }, 'does not exist' );
$t->behave( 'copyerror' );
$t->fails( 'an error inside a 200 answer', function () use ( $c ) { $c->copy( 'Media/old file.txt', 'x-uploads-test/copy2.txt' ); }, 'InternalError' );
$t->behave( 'truncate' );
$t->fails( 'an incomplete copy', function () use ( $c ) { $c->copy( 'Media/old file.txt', 'x-uploads-test/copy3.txt' ); }, 'not complete' );
$t->behave( '' );

$t->requests();
$refused = false;
try { $c->delete( 'x-uploads-test/foreign.txt' ); } catch ( expMatrixLockedException $e ) { $refused = true; }
$t->ok( 'delete of a file the extension did not put there is refused, no write', $refused && $t->writes() === 0 && $t->stored( 'x-uploads-test/foreign.txt' ) !== null );
// The mark of one file is worth nothing on another
$own = json_decode( file_get_contents( "$t->dir/" . hash( 'sha256', $in ) . '.json' ), true )['headers'][expMatrixLock::MARK_HEADER];
$t->seed( 'x-uploads-test/stolen.txt', 'x', array( expMatrixLock::MARK_HEADER => $own ) );
$t->ok( 'a mark copied from another file does not count', $c->head( 'x-uploads-test/stolen.txt' )['own'] === false );
$t->ok( 'delete of an own file', $c->delete( $in ) === true && $t->stored( $in ) === null );
$t->ok( 'delete of a missing file', $c->delete( $in ) === false );

$e = new expMatrixClient( $t->settings( 'enabled', '' ) );
$e->copy( 'Media/old file.txt', 'Media/renamed.txt' );
$t->ok( 'WriteAccess=enabled writes elsewhere', $t->stored( 'Media/renamed.txt' ) === 'an old file' );
$refused = false;
try { $e->delete( 'Media/old file.txt' ); } catch ( expMatrixLockedException $x ) { $refused = true; }
$t->ok( 'WriteAccess=enabled does not delete files of others', $refused && $t->stored( 'Media/old file.txt' ) !== null );
$t->fails( 'WriteAccess=enabled does not overwrite', function () use ( $e, $local ) { $e->put( $local, 'Media/old file.txt' ); }, 'exists already' );

// ---- the signed form
$form = $c->signedForm( 'x-uploads-test/b/ü.txt', 'text/plain', 1000, 99999, 1700000000 );
$policy = json_decode( base64_decode( $form['fields']['policy'] ), true );
$t->ok( 'the policy names exactly one key', in_array( array( 'eq', '$key', 'x-uploads-test/b/ü.txt' ), $policy['conditions'], true ) && strpos( json_encode( $policy ), 'starts-with' ) === false );
$t->ok( 'the policy limits size and time (15 minutes at most) and has no acl', in_array( array( 'content-length-range', 1, 1000 ), $policy['conditions'], true )
    && $policy['expiration'] === gmdate( 'Y-m-d\TH:i:s\Z', 1700000900 ) && strpos( json_encode( $policy ), 'acl' ) === false );
$t->ok( 'every field of the form is in the policy', count( $policy['conditions'] ) === count( $form['fields'] ) );
$t->ok( 'the secret is nowhere in it', strpos( json_encode( $form ) . base64_decode( $form['fields']['policy'] ), 'not-a-real-secret' ) === false );
$t->fails( 'a signed form for an existing key', function () use ( $c ) { $c->signedForm( 'x-uploads-test/copy.txt', 'text/plain', 10 ); }, 'exists already' );

// ---- reading works in every mode
$r = new expMatrixClient( $t->settings( 'disabled' ) );
$t->ok( 'head and list with WriteAccess=disabled', $r->head( 'Media/old file.txt' )['size'] === 11 && $r->head( 'none' ) === null && count( $r->listFiles()['files'] ) > 2 );
$context = stream_context_create( array( 'http' => array( 'ignore_errors' => true ) ) );
$t->ok( 'a signed address gives the file', file_get_contents( $r->signedUrl( 'Media/old file.txt' ), false, $context ) === 'an old file' );
$t->ok( 'no secret in a dump or an error', strpos( print_r( $r, true ), 'not-a-real-secret' ) === false );
$start = microtime( true );
$gone = new expMatrixClient( array( 'Endpoint' => 'http://127.0.0.1:1' ) + $t->settings() );
$t->fails( 'an unreachable S3 is an exception', function () use ( $gone ) { $gone->head( 'a' ); }, 'cannot be reached' );
$t->ok( '... at once', microtime( true ) - $start < 6 );

// ---- folders, addresses, public or not
$t->seed( 'List/a.txt', 'a' );
$t->seed( 'List/deep/x.txt', 'x' );
$list = $r->listFiles( 'List/', 100, '', true );
$t->ok( 'one folder of the list', array_column( $list['files'], 'key' ) === array( 'List/a.txt' ) && $list['folders'] === array( 'List/deep/' ), json_encode( $list ) );
$t->ok( 'path style off', ( new expMatrixClient( array( 'Endpoint' => 'https://s3.example.com', 'PathStyle' => 'disabled' ) + $t->settings() ) )->url( 'a b' ) === 'https://fake-bucket.s3.example.com/a%20b' );
$t->ok( 'path style on', ( new expMatrixClient( array( 'Endpoint' => '', 'PathStyle' => 'enabled', 'Region' => 'eu-west-1' ) + $t->settings() ) )->url( 'a' ) === 'https://s3.eu-west-1.amazonaws.com/fake-bucket/a' );
$state = $r->publicState( array( 'Media/old file.txt', 'Media/missing.txt' ) );
$t->ok( 'public, private or not known', array_key_exists( 'Media/missing.txt', $state ) && $state['Media/old file.txt'] === false, json_encode( $state ) );

$t->seed( 'List/public.txt', 'p', array( 'x-fake-public' => '1' ) );
$many = array( 'List/public.txt' );
for ( $i = 1; $i < expMatrixClient::MAX_PUBLIC_KEYS; $i++ )
    $many[] = "List/none-$i.txt";
$state = $r->publicState( $many );
$t->ok( 'a full page of public questions', count( $state ) === 100 && $state['List/public.txt'] === true && $state['List/none-99.txt'] === false );
$t->requests();
try
{
    $r->publicState( array_merge( $many, array( 'one more' ) ) );
    $t->ok( 'more than a page is an error', false );
}
catch ( LogicException $e )
{
    $t->ok( 'more than a page is an error, 0 requests', count( $t->requests() ) === 0 );
}

// ---- reading in pieces, and what S3 is to answer with
$big = random_bytes( 300000 );
$t->seed( 'List/big.bin', $big );
$got = '';
$pieces = 0;
$r->read( 'List/big.bin', 300000, function ( $piece ) use ( &$got, &$pieces ) { $got .= $piece; $pieces++; return true; } );
$t->ok( 'a file in pieces', $got === $big && $pieces > 1, "$pieces pieces" );
$got = '';
$t->requests();
$t->fails( 'a file over the limit', function () use ( $r, &$got ) { $r->read( 'List/big.bin', 299999, function ( $piece ) use ( &$got ) { $got .= $piece; return true; } ); }, 'too large' );
$t->ok( '... is not even asked for', $got === '' && array_column( $t->requests(), 'method' ) === array( 'HEAD' ) );
$t->fails( 'reading can be stopped', function () use ( $r ) { $r->read( 'List/big.bin', 300000, function () { return false; } ); } );
$t->fails( 'reading a missing file', function () use ( $r ) { $r->read( 'List/none', 10, function () { return true; } ); }, 'no such file' );
$url = $r->signedUrl( 'List/a.txt', 60, null, array( 'content-disposition' => 'attachment; filename="a.txt"', 'content-type' => 'application/octet-stream', 'x-other' => 'no' ) );
parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
$t->ok( 'a signed download', $query['response-content-disposition'] === 'attachment; filename="a.txt"' && $query['response-content-type'] === 'application/octet-stream' && strpos( $url, 'x-other' ) === false );
$names = array_map( function ( $pair ) { return explode( '=', $pair )[0]; }, explode( '&', parse_url( $url, PHP_URL_QUERY ) ) );
$sorted = $names;
sort( $sorted, SORT_STRING );
$t->ok( '... signed in the order S3 wants', array_pop( $names ) === 'X-Amz-Signature' && $names === array_values( array_diff( $sorted, array( 'X-Amz-Signature' ) ) ) );

// ---- the kernel signs the same request the same way
for ( $root = dirname( __DIR__ ); $root !== dirname( $root ) && !is_file( "$root/autoload/ezp_kernel.php" ); )
    $root = dirname( $root );
if ( is_file( "$root/kernel/classes/cloudnosql/expdynamodbreader.php" ) )
{
    $classes = require "$root/autoload/ezp_kernel.php";
    spl_autoload_register( function ( $class ) use ( $classes, $root ) { if ( isset( $classes[$class] ) ) require_once "$root/" . $classes[$class]; } );
    $t->requests();
    $r->listFiles( 'Media/o', 5 );
    $seen = $t->requests()[0];
    $target = explode( '?', $seen['uri'] );
    preg_match( '/SignedHeaders=([^,]+)/', $seen['headers']['authorization'], $m );
    $signed = array_intersect_key( $seen['headers'], array_flip( explode( ';', $m[1] ) ) );
    $t->ok( 'the signature equals the kernel\'s', $seen['headers']['authorization'] === expDynamoDBReader::sign( 'GET', $target[0], $target[1], $signed, '', 's3', 'us-west-2', 'TESTKEYID', 'not-a-real-secret' ) );
}

// ---- does the service honour the conditions (only own files, below the prefix, gone afterwards)
$c = new expMatrixClient( $t->settings( 'prefix' ) );
foreach ( array( '' => 'honoured', 'noconditions' => 'ignored' ) as $how => $expected )
{
    $t->behave( $how );
    $t->requests();
    $result = $c->testConditions();
    $outside = array_filter( $t->requests(), function ( $r ) { return strpos( $r['uri'], '/fake-bucket/x-uploads-test/expmatrix-check-' ) !== 0; } );
    $t->ok( "conditions of the service: $expected", $result === array( 'left' => array(), 'put' => $expected, 'copy' => $expected, 'parts' => $expected, 'delete' => $expected ), json_encode( $result ) );
    $t->ok( '... only in its own folder, and nothing is left', !$outside && !$c->listFiles( 'x-uploads-test/expmatrix-check-' )['files'] );
}
$t->behave( 'stuck' );
$why = '';
try
{
    $c->testConditions();
}
catch ( expMatrixException $e )
{
    $why = $e->getMessage();
}
$left = array_column( $c->listFiles( 'x-uploads-test/expmatrix-check-' )['files'], 'key' );
$t->ok( 'the test of the conditions breaks off and cannot clean up: the file that is left is named', count( $left ) === 1 && strpos( $why, 'the upload failed' ) === 0 && strpos( $why, $left[0] ) !== false, $why );
$t->behave( '' );
$t->ok( '... and can be deleted later', $c->delete( $left[0] ) );
$t->refused( 'WriteAccess disabled: the test of the conditions', function () use ( $t ) { ( new expMatrixClient( $t->settings( 'disabled' ) ) )->testConditions(); } );

// ---- uploads in parts: the four requests, and nothing near them
$lock = new expMatrixLock( 'prefix', 'x-uploads-test/' );
$base = 'https://b.example.com';
$h = array( 'host' => 'b.example.com', 'x-amz-date' => 'd', 'x-amz-content-sha256' => 's', 'authorization' => 'a' );
$mark = array( expMatrixLock::MARK_HEADER => 'm' );
$none = array( 'if-none-match' => '*' );
$check = function ( $method, $rest, array $headers = array() ) use ( $lock, $base, $h ) {
    try
    {
        $lock->check( $method, "$base/$rest", $headers + $h, $base, 'b' );
        return true;
    }
    catch ( expMatrixLockedException $e )
    {
        return false;
    }
};
$k = 'x-uploads-test/a.zip';
foreach ( array( 'begin' => array( 'POST', "$k?uploads=", $mark ), 'a part' => array( 'PUT', "$k?partNumber=10000&uploadId=aB1._~-" ), 'the end' => array( 'POST', "$k?uploadId=x", $none ), 'giving up' => array( 'DELETE', "$k?uploadId=x" ), 'the list of parts' => array( 'GET', "$k?uploadId=x&part-number-marker=20" ) ) as $what => $case )
    $t->ok( "parts, $what is allowed", $check( $case[0], $case[1], isset( $case[2] ) ? $case[2] : array() ) );
foreach ( array(
    'DELETE with an empty uploadId' => array( 'DELETE', "$k?uploadId=" ), 'DELETE with uploadId and no value' => array( 'DELETE', "$k?uploadId" ), 'DELETE without a query and without If-Match' => array( 'DELETE', $k ), 'DELETE with an empty query' => array( 'DELETE', "$k?", array( 'if-match' => '"x"' ) ),
    'DELETE ?uploads' => array( 'DELETE', "$k?uploads=" ), 'DELETE of a part' => array( 'DELETE', "$k?partNumber=1&uploadId=x" ), 'uploadId twice' => array( 'DELETE', "$k?uploadId=x&uploadId=y" ), 'uploadId twice, one empty' => array( 'PUT', "$k?partNumber=1&uploadId=x&uploadId=" ),
    'an encoded name' => array( 'DELETE', "$k?%75ploadId=x" ), 'an encoded name beside the plain one' => array( 'DELETE', "$k?uploadId=x&%75ploadId=y" ), 'another case' => array( 'DELETE', "$k?uploadid=x" ), 'uploads with a value' => array( 'POST', "$k?uploads=x", $mark ), 'uploadId with a line break' => array( 'DELETE', "$k?uploadId=x\n" ),
    'an additional name' => array( 'PUT', "$k?partNumber=1&uploadId=x&acl=" ), 'acl' => array( 'PUT', "$k?acl=" ), 'an empty pair' => array( 'DELETE', "$k?uploadId=x&" ), 'part 0' => array( 'PUT', "$k?partNumber=0&uploadId=x" ), 'part 10001' => array( 'PUT', "$k?partNumber=10001&uploadId=x" ), 'part 01' => array( 'PUT', "$k?partNumber=01&uploadId=x" ),
    'part -1' => array( 'PUT', "$k?partNumber=-1&uploadId=x" ), 'the end without If-None-Match' => array( 'POST', "$k?uploadId=x" ), 'the end with another If-None-Match' => array( 'POST', "$k?uploadId=x", array( 'if-none-match' => '"x"' ) ), 'begin without the mark' => array( 'POST', "$k?uploads=" ), 'begin with an empty mark' => array( 'POST', "$k?uploads=", array( expMatrixLock::MARK_HEADER => '' ) ),
    'begin with an acl' => array( 'POST', "$k?uploads=", $mark + array( 'x-amz-acl' => 'public-read' ) ), 'a part copied from elsewhere' => array( 'PUT', "$k?partNumber=1&uploadId=x", array( 'x-amz-copy-source' => '/b/Media/x' ) ), 'POST without a query' => array( 'POST', $k, $mark + $none ), 'bulk delete' => array( 'POST', '?delete=' ), 'the list of all uploads' => array( 'GET', '?uploads=' ),
    'versionId with begin' => array( 'POST', "$k?uploads=&versionId=v", $mark ), 'versionId with a part' => array( 'PUT', "$k?partNumber=1&uploadId=x&versionId=v" ), 'versionId with the end' => array( 'POST', "$k?uploadId=x&versionId=v", $none ), 'versionId with giving up' => array( 'DELETE', "$k?uploadId=x&versionId=v" ) ) as $what => $case )
    $t->ok( "parts, $what is refused", !$check( $case[0], $case[1], isset( $case[2] ) ? $case[2] : array() ) );
foreach ( array( 'Media/a.zip', 'x-uploads-test/../Media/a.zip', 'x-uploads-test/%2e%2e/Media/a.zip', 'x-uploads-test/', 'x-uploads-test/a/', '' ) as $key )
    foreach ( array( 'begin' => array( 'POST', '?uploads=', $mark ), 'part' => array( 'PUT', '?partNumber=1&uploadId=x', array() ), 'end' => array( 'POST', '?uploadId=x', $none ), 'give up' => array( 'DELETE', '?uploadId=x', array() ) ) as $what => $case )
        $t->ok( "parts, $what for \"$key\" is refused", !$check( $case[0], $key . $case[1], $case[2] ) );
foreach ( array( 'disabled', 'nonsense' ) as $access )
{
    $c = new expMatrixClient( $t->settings( $access ) );
    $t->refused( "WriteAccess $access: begin", function () use ( $c, $k ) { $c->beginParts( $k ); } );
    $t->refused( "WriteAccess $access: a part", function () use ( $c, $k, $local ) { $c->putPart( $k, 'x', 1, $local ); } );
    $t->refused( "WriteAccess $access: the end", function () use ( $c, $k ) { $c->endParts( $k, 'x', array( 1 => array( 'etag' => 'e', 'size' => 5 ) ), 5 ); } );
    $t->refused( "WriteAccess $access: giving up", function () use ( $c, $k ) { $c->dropParts( $k, 'x' ); } );
}

// ---- 45 parts: the list comes in pages, and the sizes must add up
$c = new expMatrixClient( $t->settings( 'prefix' ) );
$id = $c->beginParts( $k, 'application/zip' );
$text = '';
for ( $i = 1; $i <= 45; $i++ )
{
    file_put_contents( "$t->dir/part", "part $i;" );
    $c->putPart( $k, $id, $i, "$t->dir/part" );
    $text .= "part $i;";
}
$parts = $c->parts( $k, $id );
$t->ok( 'the list has all 45 parts', array_keys( $parts ) === range( 1, 45 ) && array_sum( array_column( $parts, 'size' ) ) === strlen( $text ) );
$t->requests();
$t->fails( 'another sum than announced: nothing is sent', function () use ( $c, $k, $id, $parts, $text ) { $c->endParts( $k, $id, $parts, strlen( $text ) + 1 ); }, 'not complete' );
$t->fails( 'a gap: nothing is sent', function () use ( $c, $k, $id, $parts, $text ) { unset( $parts[7] ); $c->endParts( $k, $id, $parts, strlen( $text ) ); }, 'not complete' );
$t->ok( '... 0 requests', count( $t->requests() ) === 0 );
$file = $c->endParts( $k, $id, $parts, strlen( $text ) );
$t->ok( 'the file is what was sent, with the mark and the ETag that was worked out', $t->stored( $k ) === $text && $file['own'] && trim( $file['etag'], '"' ) === expMatrixClient::partsEtag( $parts ) );
$t->ok( 'after the end S3 does not know the upload', $c->parts( $k, $id ) === null );

// ---- a file of this name appears while the parts are on their way, and the service ignores If-None-Match
$k = 'x-uploads-test/meanwhile.zip';
$id = $c->beginParts( $k, 'application/zip' );
file_put_contents( $local, 'our part' );
$c->putPart( $k, $id, 1, $local );
$parts = $c->parts( $k, $id );
foreach ( array( 'heads:0' => 503, 'headdenied' => 403 ) as $how => $status )
{
    $t->behave( $how );
    $t->requests();
    $t->fails( "the look before the end is answered with $status: an error, not a free name", function () use ( $c, $k, $id, $parts ) { $c->endParts( $k, $id, $parts, 8 ); }, "HTTP $status" );
    $t->behave( '' );
    $t->ok( '... nothing was put together, and the parts are still there', $t->writes() === 0 && $t->stored( $k ) === null && $c->parts( $k, $id ) === $parts );
}
$k = 'x-uploads-test/meanwhile2.zip';
$id = $c->beginParts( $k, 'application/zip' );
$c->putPart( $k, $id, 1, $local );
$parts = $c->parts( $k, $id );
$t->seed( $k, 'somebody was faster' );
$t->behave( 'noconditions' );
$t->requests();
$t->fails( 'a file stored in the middle of an upload in parts survives, also when the service ignores the condition', function () use ( $c, $k, $id, $parts ) { $c->endParts( $k, $id, $parts, 8 ); }, 'exists already' );
$t->behave( '' );
$t->ok( '... it is as it was, and no end was sent', $t->writes() === 0 && $t->stored( $k ) === 'somebody was faster', (string)$t->stored( $k ) );
$c->dropParts( $k, $id );

// ---- the last part of a path: basename() of PHP 7.4 loses letters at the beginning when the server has no UTF-8 locale
require_once __DIR__ . '/../classes/expmatrixfiles.php';
foreach ( array( '日本.pdf' => '日本.pdf', 'a/Änderung.pdf' => 'Änderung.pdf', 'a/Größe/' => 'Größe', 'a/b.txt' => 'b.txt', '' => '', '/' => '' ) as $path => $name )
    $t->ok( "the name in \"$path\"", expMatrixFiles::baseName( $path ) === $name, expMatrixFiles::baseName( $path ) );
$uses = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ), FilesystemIterator::SKIP_DOTS ) ) as $one )
    if ( substr( $one, -4 ) === '.php' && strpos( $one, dirname( __DIR__ ) . '/tests/' ) !== 0 && strpos( $one, '/vendor/' ) === false )
        foreach ( token_get_all( file_get_contents( $one ) ) as $token )
            if ( is_array( $token ) && $token[0] === T_STRING && in_array( $token[1], array( 'basename', 'pathinfo' ), true ) )
                $uses[] = "$one:$token[2]";
$t->ok( 'no file of the extension uses basename() or pathinfo()', !$uses, implode( ' ', $uses ) );

exit( $t->finish() );
