<?php
/**
 * A small stand-in for S3, only for the tests: php -S 127.0.0.1:<port> fakes3.php with EXPMATRIX_FAKE_DIR set to an empty
 * directory. Path-style addresses. Every request is one line in requests.log.
 */
if ( PHP_SAPI !== 'cli-server' )
    exit;
$dir = getenv( 'EXPMATRIX_FAKE_DIR' );
$method = $_SERVER['REQUEST_METHOD'];
$target = explode( '?', $_SERVER['REQUEST_URI'], 2 );
$headers = array_change_key_case( getallheaders(), CASE_LOWER );
file_put_contents( "$dir/requests.log", json_encode( array( 'method' => $method, 'uri' => $_SERVER['REQUEST_URI'], 'headers' => $headers ) ) . "\n", FILE_APPEND | LOCK_EX );

$fail = function ( $status, $code ) {
    http_response_code( $status );
    header( 'Content-Type: application/xml' );
    echo "<?xml version=\"1.0\"?><Error><Code>$code</Code><Message>fake</Message></Error>";
    exit;
};
$path = explode( '/', ltrim( $target[0], '/' ), 2 );
$key = isset( $path[1] ) ? rawurldecode( $path[1] ) : '';
$file = "$dir/" . hash( 'sha256', $key );
$load = function ( $key ) use ( $dir ) {
    $file = "$dir/" . hash( 'sha256', $key );
    return is_file( "$file.json" ) ? json_decode( file_get_contents( "$file.json" ), true ) + array( 'body' => "$file.body" ) : null;
};
$behave = is_file( "$dir/behave" ) ? trim( file_get_contents( "$dir/behave" ) ) : '';
$object = $load( $key );
// answers only so many HEAD requests, then none any more
if ( $method === 'HEAD' && strncmp( $behave, 'heads:', 6 ) === 0 )
{
    if ( (int)substr( $behave, 6 ) < 1 )
        $fail( 503, 'SlowDown' );
    file_put_contents( "$dir/behave", 'heads:' . ( (int)substr( $behave, 6 ) - 1 ) );
}
if ( $method === 'HEAD' && $behave === 'headdenied' )
    $fail( 403, 'AccessDenied' );
// the second file of testConditions() is refused, and nothing can be deleted
if ( $behave === 'stuck' && ( $method === 'DELETE' || ( $method === 'PUT' && substr( $key, -6 ) === '/b.txt' ) ) )
    $fail( 500, 'InternalError' );

parse_str( $target[1] ?? '', $query );
if ( empty( $headers['authorization'] ) && !isset( $query['X-Amz-Signature'] ) && ( $object['headers']['x-fake-public'] ?? '' ) === '' )
    $fail( 403, 'AccessDenied' );

// an upload in parts: up-<number>.key, up-<number>.<part>. The list of parts comes in pages of 20
if ( isset( $query['uploads'] ) || isset( $query['uploadId'] ) )
{
    $id = isset( $query['uploadId'] ) ? preg_replace( '/[^a-z0-9]/', '', $query['uploadId'] ) : bin2hex( random_bytes( 8 ) );
    $up = "$dir/up-$id";
    header( 'Content-Type: application/xml' );
    if ( $method === 'POST' && isset( $query['uploads'] ) )
    {
        $keep = array_intersect_key( $headers, array( 'content-type' => 1 ) ) + array_filter( $headers, function ( $name ) { return strpos( $name, 'x-amz-meta-' ) === 0; }, ARRAY_FILTER_USE_KEY );
        file_put_contents( "$up.key", json_encode( array( 'key' => $key, 'headers' => $keep ) ) );
        echo "<?xml version=\"1.0\"?><InitiateMultipartUploadResult xmlns=\"http://s3.amazonaws.com/doc/2006-03-01/\"><Key>" . htmlspecialchars( $key ) . "</Key><UploadId>$id</UploadId></InitiateMultipartUploadResult>";
        exit;
    }
    $known = is_file( "$up.key" ) ? json_decode( file_get_contents( "$up.key" ), true ) : null;
    if ( !$known || $known['key'] !== $key )
        $fail( 404, 'NoSuchUpload' );
    $files = glob( "$up.[0-9]*" );
    natsort( $files );
    if ( $method === 'PUT' )
    {
        $body = file_get_contents( 'php://input' );
        if ( $behave === 'partfails' )
            $fail( 503, 'SlowDown' );
        if ( hash( 'sha256', $body ) !== $headers['x-amz-content-sha256'] )
            $fail( 400, 'XAmzContentSHA256Mismatch' );
        file_put_contents( "$up." . (int)$query['partNumber'], $behave === 'truncate' ? substr( $body, 1 ) : $body );
        header( 'ETag: "' . md5( $body ) . '"' );
    }
    elseif ( $method === 'GET' )
    {
        $rows = array();
        foreach ( $files as $part )
            if ( (int)substr( strrchr( $part, '.' ), 1 ) > (int)( $query['part-number-marker'] ?? 0 ) )
                $rows[(int)substr( strrchr( $part, '.' ), 1 )] = $part;
        $page = array_slice( $rows, 0, 20, true );
        echo '<?xml version="1.0"?><ListPartsResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">';
        foreach ( $page as $number => $part )
            echo "<Part><PartNumber>$number</PartNumber><ETag>&quot;" . md5_file( $part ) . '&quot;</ETag><Size>' . filesize( $part ) . '</Size></Part>';
        if ( count( $page ) < count( $rows ) )
            echo '<NextPartNumberMarker>' . array_key_last( $page ) . '</NextPartNumberMarker><IsTruncated>true</IsTruncated>';
        else
            echo '<IsTruncated>false</IsTruncated>';
        echo '</ListPartsResult>';
    }
    elseif ( $method === 'POST' )
    {
        if ( $object && ( $headers['if-none-match'] ?? '' ) === '*' && $behave !== 'noconditions' )
            $fail( 412, 'PreconditionFailed' );
        if ( $behave === 'enderror' )
        {
            echo '<?xml version="1.0"?><Error><Code>InternalError</Code></Error>';
            exit;
        }
        $out = fopen( "$file.body", 'wb' );
        $sums = '';
        foreach ( $files as $part )
        {
            fwrite( $out, file_get_contents( $part ) );
            $sums .= hex2bin( md5_file( $part ) );
            unlink( $part );
        }
        fclose( $out );
        unlink( "$up.key" );
        $etag = '"' . ( $behave === 'kmslost' ? bin2hex( random_bytes( 16 ) ) : md5( $sums ) ) . '-' . count( $files ) . '"';      // with KMS it says nothing about the content
        file_put_contents( "$file.json", json_encode( array( 'key' => $key, 'size' => filesize( "$file.body" ), 'etag' => $etag, 'headers' => $known['headers'] ) ) );
        if ( $behave === 'endlost' || $behave === 'kmslost' )            // it is done, but the answer says otherwise
            $fail( 500, 'InternalError' );
        echo '<?xml version="1.0"?><CompleteMultipartUploadResult/>';
    }
    elseif ( $method === 'DELETE' )
    {
        array_map( 'unlink', array_merge( $files, array( "$up.key" ) ) );
        http_response_code( 204 );
    }
    exit;
}

if ( $method === 'GET' && $key === '' )
{
    $prefix = $query['prefix'] ?? '';
    $rows = array();
    foreach ( glob( "$dir/*.json" ) as $meta )
    {
        $time = gmdate( 'Y-m-d\TH:i:s.000\Z', filemtime( $meta ) );
        $meta = json_decode( file_get_contents( $meta ), true );
        if ( strncmp( $meta['key'], $prefix, strlen( $prefix ) ) !== 0 )
            continue;
        $rest = strpos( substr( $meta['key'], strlen( $prefix ) ), '/' );
        if ( isset( $query['delimiter'] ) && $rest !== false )
            $rows[substr( $meta['key'], 0, strlen( $prefix ) + $rest + 1 )] = null;
        else
            $rows[$meta['key']] = '<Contents><Key>' . htmlspecialchars( $meta['key'] ) . "</Key><LastModified>$time</LastModified><ETag>" . htmlspecialchars( $meta['etag'] ) . '</ETag><Size>' . $meta['size'] . '</Size></Contents>';
    }
    ksort( $rows, SORT_STRING );
    if ( isset( $query['continuation-token'] ) )
        $rows = array_filter( $rows, function ( $name ) use ( $query ) { return strcmp( $name, base64_decode( $query['continuation-token'] ) ) > 0; }, ARRAY_FILTER_USE_KEY );
    $page = array_slice( $rows, 0, (int)( $query['max-keys'] ?? 1000 ), true );
    header( 'Content-Type: application/xml' );
    echo '<?xml version="1.0"?><ListBucketResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/">';
    foreach ( $page as $name => $row )
        echo $row !== null ? $row : '<CommonPrefixes><Prefix>' . htmlspecialchars( $name ) . '</Prefix></CommonPrefixes>';
    if ( count( $page ) < count( $rows ) )
        echo '<IsTruncated>true</IsTruncated><NextContinuationToken>' . base64_encode( array_key_last( $page ) ) . '</NextContinuationToken>';
    echo '</ListBucketResult>';
}
elseif ( $method === 'GET' || $method === 'HEAD' )
{
    if ( !$object )
        $fail( 404, 'NoSuchKey' );
    header( 'ETag: ' . $object['etag'] );
    foreach ( $object['headers'] as $name => $value )
        header( "$name: $value" );
    header( 'Content-Length: ' . $object['size'] );
    header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', filemtime( "$file.json" ) ) . ' GMT' );
    foreach ( array( 'content-type', 'content-disposition' ) as $name )
        if ( isset( $query["response-$name"] ) )
            header( "$name: " . $query["response-$name"] );
    if ( $method === 'GET' )
        readfile( $object['body'] );
}
elseif ( $method === 'PUT' )
{
    if ( $object && ( $headers['if-none-match'] ?? '' ) === '*' && $behave !== 'noconditions' )
        $fail( 412, 'PreconditionFailed' );
    $body = file_get_contents( 'php://input' );
    if ( hash( 'sha256', $body ) !== $headers['x-amz-content-sha256'] )
        $fail( 400, 'XAmzContentSHA256Mismatch' );
    if ( isset( $headers['x-amz-copy-source'] ) )
    {
        $source = $load( rawurldecode( explode( '/', ltrim( $headers['x-amz-copy-source'], '/' ), 2 )[1] ) );
        if ( !$source )
            $fail( 404, 'NoSuchKey' );
        $body = file_get_contents( $source['body'] );
    }
    if ( $behave === 'slowcopy' && isset( $headers['x-amz-copy-source'] ) )      // a large file: nothing is heard for more than a minute
        sleep( 65 );
    if ( $behave === 'copyerror' )
    {
        echo '<?xml version="1.0"?><Error><Code>InternalError</Code></Error>';
        exit;
    }
    if ( $behave === 'truncate' )
        $body = substr( $body, 1 );
    $keep = array();
    foreach ( $headers as $name => $value )
        if ( strpos( $name, 'x-amz-meta-' ) === 0 || in_array( $name, array( 'content-type', 'content-disposition', 'cache-control' ) ) )
            $keep[$name] = $value;
    file_put_contents( "$file.body", $body );
    file_put_contents( "$file.json", json_encode( array( 'key' => $key, 'size' => strlen( $body ), 'etag' => '"' . md5( $body ) . '"', 'headers' => $keep ) ) );
    if ( isset( $headers['x-amz-copy-source'] ) )
        echo '<?xml version="1.0"?><CopyObjectResult/>';
}
elseif ( $method === 'DELETE' )
{
    if ( $object && ( $headers['if-match'] ?? '' ) !== $object['etag'] && $behave !== 'noconditions' )
        $fail( 412, 'PreconditionFailed' );
    if ( $object )
    {
        unlink( "$file.json" );
        unlink( "$file.body" );
    }
    http_response_code( 204 );
}
else
    $fail( 405, 'MethodNotAllowed' );
