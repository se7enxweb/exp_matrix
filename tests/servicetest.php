<?php
/**
 * The client against a real S3 compatible service on this machine, such as MinIO or SeaweedFS in a container: lists, uploads, parts, copies,
 * deletes, signed links and the conditions of the write lock. Needs PHP only, and an empty bucket:
 *   EXPMATRIX_SERVICE=http://127.0.0.1:9000 EXPMATRIX_SERVICE_KEY=... EXPMATRIX_SERVICE_SECRET=... EXPMATRIX_SERVICE_BUCKET=... php tests/servicetest.php
 * EXPMATRIX_SERVICE_KNOWN holds the lines, one per row, that are known to fail with this service (tests/services.sh).
 * One that begins with ~ may pass too: which of two writes comes first is chance.
 * Any other address than 127.0.0.1 is refused: this is not for a bucket somebody uses.
 */
if ( PHP_SAPI !== 'cli' || isset( $_SERVER['REQUEST_METHOD'] ) )
    return;
error_reporting( E_ALL );
require_once dirname( __DIR__ ) . '/classes/expmatrixclient.php';
$settings = array( 'Endpoint' => (string)getenv( 'EXPMATRIX_SERVICE' ), 'Key' => (string)getenv( 'EXPMATRIX_SERVICE_KEY' ), 'SecretKey' => (string)getenv( 'EXPMATRIX_SERVICE_SECRET' ),
                   'Bucket' => (string)getenv( 'EXPMATRIX_SERVICE_BUCKET' ), 'Region' => 'us-east-1', 'Timeout' => 20, 'WriteAccess' => 'prefix', 'WritePrefix' => 'uploads/' );
if ( parse_url( $settings['Endpoint'], PHP_URL_HOST ) !== '127.0.0.1' )
{
    fwrite( STDERR, "Only for a service on 127.0.0.1; see the head of this file\n" );
    exit( 2 );
}
$c = new expMatrixClient( $settings );
/** A request without the client: array( status, body, headers in lower case ) */
$ask = function ( $url, array $options = array() ) {
    $curl = curl_init( $url );
    curl_setopt_array( $curl, $options + array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20 ) );
    $answer = (string)curl_exec( $curl );
    $size = curl_getinfo( $curl, CURLINFO_HEADER_SIZE );
    return array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), substr( $answer, $size ), strtolower( substr( $answer, 0, $size ) ) );
};
/** A PUT the write lock would not let through: the bucket, and a file of somebody else */
$plain = function ( $path, $body = '' ) use ( $settings, $ask ) {
    $time = gmdate( 'Ymd\THis\Z' );
    $scope = substr( $time, 0, 8 ) . '/us-east-1/s3/aws4_request';
    $hash = hash( 'sha256', $body );
    $host = substr( $settings['Endpoint'], strlen( 'http://' ) );
    $request = "PUT\n$path\n\nhost:$host\nx-amz-content-sha256:$hash\nx-amz-date:$time\n\nhost;x-amz-content-sha256;x-amz-date\n$hash";
    $key = 'AWS4' . $settings['SecretKey'];
    foreach ( explode( '/', $scope ) as $part )
        $key = hash_hmac( 'sha256', $part, $key, true );
    $signature = hash_hmac( 'sha256', "AWS4-HMAC-SHA256\n$time\n$scope\n" . hash( 'sha256', $request ), $key );
    return $ask( $settings['Endpoint'] . $path, array( CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => array(
        "x-amz-content-sha256: $hash", "x-amz-date: $time", 'Content-Type:', "Authorization: AWS4-HMAC-SHA256 Credential={$settings['Key']}/$scope, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=$signature" ) ) );
};
if ( isset( $argv[1] ) && $argv[1] === '--bucket' )
{
    $answer = $plain( '/' . $settings['Bucket'] );
    echo $answer[0] === 200 ? 'MADE' : "HTTP $answer[0] $answer[1]";
    exit( $answer[0] === 200 ? 0 : 1 );
}

// one of the processes that write the same name at the same moment
if ( isset( $argv[1] ) && $argv[1] === '--put' )
{
    while ( microtime( true ) < (float)$argv[4] )
        usleep( 200 );
    try
    {
        $c->put( $argv[3], $argv[2] );
        echo 'STORED';
    }
    catch ( expMatrixException $e )
    {
        echo 'REFUSED ', $e->getMessage();
    }
    exit;
}

$count = $failed = $gaps = 0;
$knownLines = array_filter( explode( "\n", (string)getenv( 'EXPMATRIX_SERVICE_KNOWN' ) ) );
$ok = function ( $what, $condition, $more = '' ) use ( &$count, &$failed, &$gaps, $knownLines ) {
    $count++;
    $chance = in_array( "~$what", $knownLines, true );
    $known = in_array( $what, $knownLines, true ) || ( $chance && !$condition );
    $gaps += $known && !$condition ? 1 : 0;
    $failed += $condition === !$known ? 0 : 1;
    if ( $condition && $known )
        $more = 'it is said to fail with this service, and it does not any more';
    echo ( $condition === !$known ? ( $known ? 'KNOWN ' : 'PASS ' ) : 'FAIL ' ) . $what . ( ( $condition && !$known ) || $more === '' ? '' : ': ' . ( is_string( $more ) ? $more : json_encode( $more, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) ) . "\n";
};
/** What a call gives, or the words of its exception: one refusal does not end the run */
$try = function ( $call ) {
    try
    {
        return $call();
    }
    catch ( RuntimeException $e )
    {
        return 'EXCEPTION ' . $e->getMessage();
    }
};
$fails = function ( $what, $call, $words = '' ) use ( $ok ) {
    try
    {
        $call();
        $ok( $what, false, 'no exception' );
    }
    catch ( RuntimeException $e )
    {
        $ok( $what, strpos( $e->getMessage(), $words ) !== false, $e->getMessage() );
    }
};
set_exception_handler( function ( $e ) use ( &$count ) {
    echo "FAIL the run ended after $count checks: " . $e->getMessage() . ' (line ' . $e->getTrace()[0]['line'] . ")\n";
    exit( 1 );
} );
$dir = sys_get_temp_dir() . '/expmatrix-service-' . getmypid();
mkdir( $dir, 0700 );
$local = function ( $name, $content ) use ( $dir ) { file_put_contents( "$dir/$name", $content ); return "$dir/$name"; };
$content = function ( $key ) use ( $c, $try ) {
    $all = '';
    $problem = $try( function () use ( $c, $key, &$all ) { $c->read( $key, 100000000, function ( $piece ) use ( &$all ) { $all .= $piece; } ); } );
    return $problem === null ? $all : $problem;
};
$base = 'uploads/' . bin2hex( random_bytes( 4 ) ) . '/';

// ---- files
$ok( 'an empty folder: an empty list', $c->listFiles( $base ) === array( 'files' => array(), 'folders' => array(), 'next' => '' ) );
$ok( 'a file that is not there', $c->head( $base . 'none.txt' ) === null );
$made = $c->put( $local( 'a.txt', 'hello world' ), $base . 'a.txt', 'text/plain' );
$ok( 'upload: size, type, date and the mark of the extension', $made['size'] === 11 && strpos( $made['type'], 'text/plain' ) === 0 && $made['own'] && abs( time() - $made['modified'] ) < 120, $made );
$ok( '... and the content', $content( $base . 'a.txt' ) === 'hello world' );
$fails( 'upload onto it: refused', function () use ( $c, $local, $base ) { $c->put( $local( 'b.txt', 'other' ), $base . 'a.txt' ); }, 'exists already' );
$ok( '... it is still the first one', $content( $base . 'a.txt' ) === 'hello world' );
$c->put( $local( 'empty', '' ), $base . 'empty.txt' );
$ok( 'an empty file', $c->head( $base . 'empty.txt' )['size'] === 0 );
$big = random_bytes( 20 * 1048576 );
$c->put( $local( 'big', $big ), $base . 'big.bin' );
$ok( '20 MB in one piece', md5( $content( $base . 'big.bin' ) ) === md5( $big ) );
foreach ( array( 'with space.txt', 'plus+and&more=1.txt', 'Umlaut äöü ß.txt', '100% (1).txt', "quote's.txt", '日本.txt' ) as $name )
{
    $c->put( $local( 'n', $name ), $base . 'names/' . $name );
    $ok( "the name $name", $content( $base . 'names/' . $name ) === $name && $ask( $c->signedUrl( $base . 'names/' . $name ) )[1] === $name );
}
$listed = array_column( $c->listFiles( $base . 'names/' )['files'], 'key' );
$ok( '... the list has them as they are', count( $listed ) === 6 && in_array( $base . 'names/plus+and&more=1.txt', $listed, true ) && in_array( $base . 'names/Umlaut äöü ß.txt', $listed, true ), $listed );

// ---- lists
$c->createFolder( $base . 'folder' );
$ok( 'a new folder', $c->head( $base . 'folder/' ) !== null );
$fails( '... a second time: refused', function () use ( $c, $base ) { $c->createFolder( $base . 'folder' ); } );
$list = $c->listFiles( $base, 1000, '', true );
$ok( 'a list of one folder: files and folders', array_column( $list['files'], 'key' ) === array( $base . 'a.txt', $base . 'big.bin', $base . 'empty.txt' ) && $list['folders'] === array( $base . 'folder/', $base . 'names/' ), $list );
$ok( '... with sizes, dates and ETags', $list['files'][0]['size'] === 11 && strtotime( $list['files'][0]['modified'] ) > time() - 600 && trim( $list['files'][0]['etag'], '"' ) === md5( 'hello world' ), $list['files'][0] );
$pages = 0;
$seen = array();
$next = '';
do
{
    $list = $c->listFiles( $base . 'names/', 4, $next );
    $seen = array_merge( $seen, array_column( $list['files'], 'key' ) );
    $next = $list['next'];
}
while ( ++$pages < 9 && $next !== '' );
$ok( 'a list in pages: everything once', $pages === 2 && $seen === $listed, array( $pages, $seen ) );

// ---- links
$answer = $ask( $c->signedUrl( $base . 'a.txt', 60, null, array( 'content-type' => 'text/plain', 'content-disposition' => 'attachment; filename="My file.txt"' ) ) );
$ok( 'a signed link gives the file under the name it is to have', $answer[0] === 200 && $answer[1] === 'hello world' && strpos( $answer[2], 'attachment; filename="my file.txt"' ) !== false, $answer );
$answer = $ask( $c->signedUrl( $base . 'a.txt', 60, time() - 3600 ) );
$ok( '... an ended one gives nothing', in_array( $answer[0], array( 400, 401, 403 ), true ) && strpos( $answer[1], 'hello world' ) === false, $answer );
$ok( '... a link for another file gives nothing', $ask( str_replace( 'a.txt', 'empty.txt', $c->signedUrl( $base . 'a.txt' ) ) )[0] === 403 );
$ok( 'without a signature: nothing, and the file counts as private', $ask( $c->url( $base . 'a.txt' ) )[0] === 403 && $c->publicState( array( $base . 'a.txt' ) ) === array( $base . 'a.txt' => false ) );

// ---- copies
$copy = $try( function () use ( $c, $base ) { return $c->copy( $base . 'a.txt', $base . 'copies/ä b.txt' ); } );
$ok( 'a copy: content, type and a mark of its own', is_array( $copy ) && $content( $base . 'copies/ä b.txt' ) === 'hello world' && $copy['own'] && strpos( $copy['type'], 'text/plain' ) === 0, $copy );
$copy = $try( function () use ( $c, $base ) { return $c->copy( $base . 'copies/ä b.txt', $base . 'copies/c.txt' ); } );
$ok( '... a copy of the copy, from a name with other letters', is_array( $copy ) && $copy['size'] === 11, $copy );
$fails( '... onto a file that exists: refused', function () use ( $c, $base ) { $c->copy( $base . 'a.txt', $base . 'empty.txt' ); }, 'exists already' );

// ---- parts
$key = $base . 'parts/large.bin';
$one = substr( $big, 0, 8388608 );
$two = substr( $big, 8388608, 1000 );
$upload = $c->beginParts( $key, 'application/zip' );
$c->putPart( $key, $upload, 2, $local( 'two', $two ) );
$c->putPart( $key, $upload, 1, $local( 'one', $one ) );
$ok( 'parts: nobody sees a file before the end', $c->head( $key ) === null );
$parts = $c->parts( $key, $upload );
$ok( '... the list of them', array_map( function ( $part ) { return $part['size']; }, $parts ) === array( 1 => 8388608, 2 => 1000 ), $parts );
$fails( '... a wrong size: not put together', function () use ( $c, $key, $upload, $parts ) { $c->endParts( $key, $upload, $parts, 8389609 ); }, 'not complete' );
$made = $c->endParts( $key, $upload, $parts, 8389608 );
$ok( '... one file with the right content, type and mark', md5( $content( $key ) ) === md5( $one . $two ) && $made['own'] && $made['type'] === 'application/zip', $made );
$ok( '... its ETag is the one the extension reckons with', trim( $made['etag'], '"' ) === expMatrixClient::partsEtag( $parts ), $made['etag'] );
$ok( '... the upload is known no more', $c->parts( $key, $upload ) === null );
$fails( '... begin for a name that is taken: refused', function () use ( $c, $key ) { $c->beginParts( $key ); }, 'exists already' );
$key = $base . 'parts/late.bin';
$upload = $c->beginParts( $key );
$c->putPart( $key, $upload, 1, $local( 'two', $two ) );
$c->put( $local( 'first', 'was faster' ), $key );
$parts = $c->parts( $key, $upload );
if ( $parts === null )      // Garage: the other file has ended the upload. The extension says then that the upload is not known any more
    $ok( '... somebody was faster with the name: refused', true );
else
    $fails( '... somebody was faster with the name: refused', function () use ( $c, $key, $upload, $parts ) { $c->endParts( $key, $upload, $parts, 1000 ); }, 'exists already' );
$ok( '... and the file of the other one is as it was', $content( $key ) === 'was faster' );
$c->dropParts( $key, $upload );
$ok( '... given up: the parts are gone, the file is not', $c->parts( $key, $upload ) === null && $c->head( $key ) !== null );
$c->dropParts( $key, $upload );
$ok( '... giving up twice is no error', true );

// ---- the same name at the same moment
$processes = $pipes = array();
$start = sprintf( '%.3F', microtime( true ) + 2 );
for ( $i = 0; $i < 8; $i++ )
    $processes[$i] = proc_open( array( PHP_BINARY, __FILE__, '--put', $base . 'race.txt', $local( "race$i", "from process $i" ), $start ), array( array( 'file', '/dev/null', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ), $pipes[$i] );
$stored = array();
$said = array();
foreach ( $processes as $i => $process )
{
    $said[$i] = stream_get_contents( $pipes[$i][1] );
    if ( $said[$i] === 'STORED' )
        $stored[] = "from process $i";
    proc_close( $process );
}
$ok( '8 processes write one name at the same moment: one of them gets it, and it is its file', count( $stored ) === 1 && $content( $base . 'race.txt' ) === $stored[0], $said );

// ---- uploads from a form in the browser
$form = $c->signedForm( $base . 'form.txt', 'text/plain', 100 );
$answer = $ask( $form['url'], array( CURLOPT_POSTFIELDS => $form['fields'] + array( 'file' => new CURLFile( $local( 'form', 'from a form' ), 'text/plain', 'x.txt' ) ) ) );
$ok( 'a signed form: the file arrives with the mark', $answer[0] === 201 && $content( $base . 'form.txt' ) === 'from a form' && $c->head( $base . 'form.txt' )['own'], $answer );
$form = $c->signedForm( $base . 'form2.txt', 'text/plain', 5 );
$ok( '... a larger file than allowed: refused', $ask( $form['url'], array( CURLOPT_POSTFIELDS => $form['fields'] + array( 'file' => new CURLFile( $local( 'form', 'from a form' ), 'text/plain', 'x.txt' ) ) ) )[0] >= 400 && $c->head( $base . 'form2.txt' ) === null );
$answer = $ask( $form['url'], array( CURLOPT_POSTFIELDS => array( 'key' => $base . 'form3.txt' ) + $form['fields'] + array( 'file' => new CURLFile( $local( 'form', 'abc' ), 'text/plain', 'x.txt' ) ) ) );
$ok( '... another name than the signed one: refused', $answer[0] >= 400 && $c->head( $base . 'form3.txt' ) === null, $answer );

// ---- deleting
$ok( 'delete', $c->delete( $base . 'a.txt' ) === true && $c->head( $base . 'a.txt' ) === null );
$ok( '... a file that is not there', $c->delete( $base . 'a.txt' ) === false );
$foreign = $plain( '/' . $settings['Bucket'] . '/' . $base . 'foreign.txt', 'not from here' );
$fails( '... a file the extension did not put there: refused', function () use ( $c, $base ) { $c->delete( $base . 'foreign.txt' ); }, 'not put there by this extension' );
$ok( '... and it is still there', $foreign[0] === 200 && $c->head( $base . 'foreign.txt' ) !== null, $foreign );

// ---- the conditions, and a wrong key
$result = $try( function () use ( $c ) { return $c->testConditions(); } );
foreach ( array( 'put', 'copy', 'parts', 'delete' ) as $what )
    $ok( "exp:matrix:check: the condition of $what is honoured", is_array( $result ) && $result[$what] === 'honoured', $result );
$ok( '... and nothing is left', is_array( $result ) && $result['left'] === array(), $result );
echo 'CONDITIONS ' . json_encode( $result ) . "\n";
$wrong = new expMatrixClient( array( 'SecretKey' => 'wrong' ) + $settings );
$fails( 'a wrong secret key: no list, and a reason', function () use ( $wrong ) { $wrong->listFiles(); }, 'S3 gave no list: ' );

echo ( $failed ? "FAIL $failed of $count" : ( $gaps ? 'PASS ' . ( $count - $gaps ) . " of $count, $gaps known not to work" : "PASS all $count" ) ) . ' (PHP ' . PHP_VERSION . ")\n";
exit( $failed ? 1 : 0 );
