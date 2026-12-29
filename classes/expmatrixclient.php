<?php
/**
 * File containing the expMatrixClient and expMatrixException classes.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixlock.php';

/** S3 answered with an error, or not at all */
class expMatrixException extends RuntimeException
{
}

/**
 * A small S3 client: one bucket, list, head, get, put, copy, delete, signed download addresses and signed browser
 * uploads, AWS Signature Version 4, over PHP's curl.
 *
 * The kernel signs requests too (expDynamoDBReader::sign()), but only for a body held in memory and only in a header.
 * Uploads are streamed from disk and links are signed in the query, so the signature is made here; the tests compare
 * it with the kernel's.
 *
 * Every request goes through send(), which asks expMatrixLock first. The class is final and send() private, so
 * nothing can write around the lock.
 */
final class expMatrixClient
{
    /** The largest file one PUT or COPY can take (S3) */
    const MAX_PUT = 5368709120;

    /** Settings files in the order they are asked */
    const FILES = array( 'expmatrix.ini' => 'MatrixSettings', 's3.ini' => 'S3Settings' );

    /** What belongs together: taken from one file only */
    const ACCESS = array( 'Key', 'SecretKey', 'Bucket', 'Region', 'Endpoint', 'PathStyle' );

    /** Unsigned questions of one publicState(), and how many at the same time */
    const MAX_PUBLIC_KEYS = 100;
    const PUBLIC_CONNECTIONS = 8;

    /** @var array|null settings instead of expmatrix.ini (tests) */
    public static $testSettings = null;

    private $key;
    private $secret;
    private $bucket;
    private $region;
    private $base;
    private $host;
    private $timeout;
    private $lock;

    /** @param array $settings the names of expmatrix.ini [MatrixSettings] => values */
    public function __construct(
        #[\SensitiveParameter]        // a line of its own: PHP 7.4 takes it for a comment
        array $settings )
    {
        $settings += self::defaults();
        $this->key = trim( (string)$settings['Key'] );
        $this->secret = trim( (string)$settings['SecretKey'] );
        $this->bucket = trim( (string)$settings['Bucket'] );
        $this->region = trim( (string)$settings['Region'] );
        $this->timeout = max( 1, (int)$settings['Timeout'] );
        $this->lock = new expMatrixLock( trim( (string)$settings['WriteAccess'] ), trim( (string)$settings['WritePrefix'] ) );

        if ( !preg_match( '/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]\z/', $this->bucket ) )
            throw new expMatrixException( 'expmatrix.ini [MatrixSettings] Bucket is missing or not a bucket name' );
        if ( !preg_match( '/^[a-z0-9-]+\z/', $this->region ) )
            throw new expMatrixException( 'expmatrix.ini [MatrixSettings] Region is not a region name' );

        $endpoint = rtrim( trim( (string)$settings['Endpoint'] ), '/' );
        if ( $endpoint !== '' )
        {
            if ( !preg_match( '#^https?://[A-Za-z0-9.-]+(:\d+)?\z#', $endpoint ) )
                throw new expMatrixException( 'expmatrix.ini [MatrixSettings] Endpoint is not an address' );
            $this->base = $settings['PathStyle'] === 'disabled' ? str_replace( '://', '://' . $this->bucket . '.', $endpoint ) : $endpoint . '/' . $this->bucket;
        }
        elseif ( $settings['PathStyle'] === 'enabled' || strpos( $this->bucket, '.' ) !== false )   // the certificate of S3 does not cover a bucket name with dots
            $this->base = 'https://s3.' . $this->region . '.amazonaws.com/' . $this->bucket;
        else
            $this->base = 'https://' . $this->bucket . '.s3.' . $this->region . '.amazonaws.com';
        $parts = parse_url( $this->base );
        $this->host = $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
    }

    /** @return array */
    public static function defaults()
    {
        return array( 'Key' => '', 'SecretKey' => '', 'Bucket' => '', 'Region' => 'us-west-2', 'Endpoint' => '', 'PathStyle' => '', 'Timeout' => 10,
                      'WriteAccess' => expMatrixLock::DISABLED, 'WritePrefix' => '' );
    }

    /** @return expMatrixClient of expmatrix.ini */
    public static function instance()
    {
        $settings = array();
        foreach ( array_keys( self::defaults() ) as $name )
        {
            $value = self::setting( $name, null );
            if ( $value !== null && $value !== '' )
                $settings[$name] = $value;
        }
        return new self( $settings );
    }

    /**
     * A value of expmatrix.ini [MatrixSettings] or of s3.ini [S3Settings], the settings of the extension ezs3upload; see
     * resolve() for which of them counts.
     *
     * @return mixed $default when there is none
     */
    public static function setting( $name, $default = '' )
    {
        if ( self::$testSettings !== null )
            return array_key_exists( $name, self::$testSettings ) ? self::$testSettings[$name] : $default;
        return self::resolve( self::files( array_merge( self::ACCESS, array( 'WriteAccess', 'WritePrefix', $name ) ) ), $name, $default );
    }

    /**
     * Which file counts:
     * - the access data (ACCESS) come together from one file, the first that names a Bucket or a Key, never mixed
     * - writing needs a WriteAccess in that same file; the other file can only make it stricter (expMatrixLock::combine())
     * - every other value is taken from the first file that has it
     *
     * @param array $files file => values, in the order of FILES
     */
    public static function resolve( array $files, $name, $default = '' )
    {
        $source = self::source( $files );
        if ( in_array( $name, self::ACCESS, true ) )
            return $source !== null && self::given( $files[$source], $name ) ? $files[$source][$name] : $default;
        if ( $name === 'WriteAccess' || $name === 'WritePrefix' )
        {
            $locks = array();
            foreach ( $files as $values )
            {
                $lock = array();
                foreach ( array( 'WriteAccess', 'WritePrefix' ) as $variable )
                    $lock[] = !self::given( $values, $variable ) ? '' : ( is_scalar( $values[$variable] ) ? (string)$values[$variable] : 'not a word' );
                $locks[] = $lock;
            }
            if ( $source === null || !self::given( $files[$source], 'WriteAccess' ) )
                $locks[] = array( expMatrixLock::DISABLED, '' );
            return expMatrixLock::combine( $locks )[$name === 'WriteAccess' ? 0 : 1];
        }
        foreach ( $files as $values )
        {
            if ( self::given( $values, $name ) )
                return $values[$name];
        }
        return $default;
    }

    /** @return string|null the file the access data come from */
    private static function source( array $files )
    {
        foreach ( $files as $file => $values )
        {
            if ( self::given( $values, 'Bucket' ) || self::given( $values, 'Key' ) )
                return $file;
        }
        return null;
    }

    /** @return bool whether the site still runs on the s3.ini of ezs3upload; it keeps the defaults of that extension then */
    public static function oldSettings()
    {
        if ( self::$testSettings !== null )
            return !empty( self::$testSettings['OldSettings'] );
        return self::source( self::files( self::ACCESS ) ) === 's3.ini';
    }

    private static function files( array $names )
    {
        $files = array();
        foreach ( self::FILES as $file => $block )
        {
            $ini = eZINI::instance( $file );
            foreach ( $names as $name )
                $files[$file][$name] = $ini->hasVariable( $block, $name ) ? $ini->variable( $block, $name ) : null;
        }
        return $files;
    }

    private static function given( array $values, $name )
    {
        return isset( $values[$name] ) && $values[$name] !== array() && ( !is_scalar( $values[$name] ) || trim( (string)$values[$name] ) !== '' );
    }

    /** Nothing of the keys in a dump */
    public function __debugInfo()
    {
        return array( 'bucket' => $this->bucket, 'region' => $this->region, 'write access' => $this->lock->mode() );
    }

    /** @return expMatrixLock */
    public function lock()
    {
        return $this->lock;
    }

    // ---- reading

    /**
     * @return array|null size, etag, type, modified, own (whether the extension put it there),
     *                    keep (the headers a copy takes over); null when there is no such file
     * @throws expMatrixException
     */
    public function head( $key )
    {
        list( $status, , $headers ) = $this->send( 'HEAD', $key );
        if ( $status === 404 )
            return null;
        if ( $status !== 200 )
            throw new expMatrixException( "S3 could not be asked about the file (HTTP $status)" );
        $keep = array();
        foreach ( $headers as $name => $value )
            if ( $name !== expMatrixLock::MARK_HEADER
                 && ( strncmp( $name, 'x-amz-meta-', 11 ) === 0 || in_array( $name, array( 'cache-control', 'content-disposition', 'content-encoding', 'content-language', 'expires' ), true ) ) )
                $keep[$name] = $value;
        return array( 'size' => isset( $headers['content-length'] ) ? (int)$headers['content-length'] : 0,
                      'etag' => isset( $headers['etag'] ) ? $headers['etag'] : '',
                      'type' => isset( $headers['content-type'] ) ? $headers['content-type'] : '',
                      'modified' => isset( $headers['last-modified'] ) ? (int)strtotime( $headers['last-modified'] ) : 0,
                      'keep' => $keep,
                      'own' => isset( $headers[expMatrixLock::MARK_HEADER] ) && hash_equals( $this->mark( $key ), $headers[expMatrixLock::MARK_HEADER] ) );
    }

    /**
     * One page of the list of files.
     *
     * @param bool $folder only what is directly in the folder $prefix, with the folders in it
     * @return array files (list of key, size, etag, modified), folders (list of keys), next (the token of the next page, '' at the end)
     */
    public function listFiles( $prefix = '', $max = 1000, $next = '', $folder = false )
    {
        $query = array( 'list-type' => '2', 'max-keys' => (string)max( 1, min( 1000, (int)$max ) ) );
        if ( $prefix !== '' )
            $query['prefix'] = $prefix;
        if ( $folder )
            $query['delimiter'] = '/';
        if ( $next !== '' )
            $query['continuation-token'] = $next;
        list( $status, $body ) = $this->send( 'GET', '', array(), $query );
        if ( $status !== 200 )
            throw new expMatrixException( 'S3 gave no list: ' . self::reason( $status, $body ) );
        $xml = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET );
        if ( $xml === false )
            throw new expMatrixException( 'S3 gave no list: the answer is not XML' );
        $files = array();
        foreach ( $xml->Contents as $item )
            $files[] = array( 'key' => (string)$item->Key, 'size' => (int)$item->Size, 'etag' => (string)$item->ETag, 'modified' => (string)$item->LastModified );
        $folders = array();
        foreach ( $xml->CommonPrefixes as $item )
            $folders[] = (string)$item->Prefix;
        return array( 'files' => $files, 'folders' => $folders, 'next' => (string)$xml->NextContinuationToken );
    }

    /**
     * An address that gives the file to whoever has it, for a short time.
     *
     * @param array $answer headers S3 is to answer with instead of the stored ones: content-type, content-disposition
     */
    public function signedUrl( $key, $seconds = 300, $time = null, array $answer = array() )
    {
        $time = $time === null ? time() : $time;
        $date = gmdate( 'Ymd\THis\Z', $time );
        $scope = $this->scope( $date );
        $query = array( 'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256', 'X-Amz-Credential' => $this->key . '/' . $scope, 'X-Amz-Date' => $date,
                        'X-Amz-Expires' => (string)max( 1, min( 604800, (int)$seconds ) ), 'X-Amz-SignedHeaders' => 'host' );
        foreach ( array( 'content-disposition', 'content-type' ) as $name )
            if ( isset( $answer[$name] ) )
                $query['response-' . $name] = $answer[$name];
        $url = $this->url( $key );
        $request = "GET\n" . parse_url( $url, PHP_URL_PATH ) . "\n" . self::query( $query ) . "\nhost:" . $this->host . "\n\nhost\nUNSIGNED-PAYLOAD";
        return $url . '?' . self::query( $query ) . '&X-Amz-Signature=' . $this->signature( $date, "AWS4-HMAC-SHA256\n$date\n$scope\n" . hash( 'sha256', $request ) );
    }

    /**
     * Whether files can be had by everyone: asks for each without a signature, a few at the same time.
     *
     * @param string[] $keys at most MAX_PUBLIC_KEYS, one page of the file manager
     * @throws LogicException for more
     * @return array key => true (public), false (private), null (no answer)
     */
    public function publicState( array $keys )
    {
        if ( count( $keys ) > self::MAX_PUBLIC_KEYS )
            throw new LogicException( 'publicState() takes ' . self::MAX_PUBLIC_KEYS . ' keys at most' );
        $state = array();
        $multi = curl_multi_init();
        curl_multi_setopt( $multi, CURLMOPT_MAX_HOST_CONNECTIONS, self::PUBLIC_CONNECTIONS );
        $handles = array();
        foreach ( $keys as $key )
        {
            $state[$key] = null;
            $url = $this->url( $key );
            $this->lock->check( 'HEAD', $url, array(), $this->base, $this->bucket );
            $curl = curl_init();
            curl_setopt_array( $curl, array( CURLOPT_URL => $url, CURLOPT_PATH_AS_IS => true, CURLOPT_NOBODY => true, CURLOPT_FOLLOWLOCATION => false,
                                             CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $this->timeout ) );
            curl_multi_add_handle( $multi, $curl );
            $handles[$key] = $curl;
        }
        do
        {
            $status = curl_multi_exec( $multi, $running );
            if ( $running )
                curl_multi_select( $multi, 0.5 );
        }
        while ( $running && $status === CURLM_OK );
        foreach ( $handles as $key => $curl )
        {
            $code = (int)curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
            if ( $code === 200 )
                $state[$key] = true;
            elseif ( $code === 401 || $code === 403 )
                $state[$key] = false;
            curl_multi_remove_handle( $multi, $curl );
        }
        return $state;
    }

    /** @return string the plain address of a file (works only for files the bucket gives to everyone) */
    public function url( $key )
    {
        return $this->base . '/' . self::encode( $key );
    }

    // ---- writing

    /**
     * Uploads a local file under a key that does not exist yet.
     *
     * @return array as head()
     * @throws expMatrixException, expMatrixLockedException
     */
    public function put( $file, $key, $type = 'application/octet-stream' )
    {
        $this->lock->assertWritable( $key );    // before the file is read and before S3 is asked
        if ( !is_file( $file ) || !is_readable( $file ) )
            throw new expMatrixException( 'the local file cannot be read' );
        $size = self::fileSize( $file );
        if ( $size > self::MAX_PUT )
            throw new expMatrixException( 'the file is larger than 5 GB' );
        if ( $this->head( $key ) !== null )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        list( $status, $body ) = $this->send( 'PUT', $key, array( 'content-type' => self::type( $type ), 'if-none-match' => '*',
                                                                  expMatrixLock::MARK_HEADER => $this->mark( $key ) ), array(), $file );
        if ( $status === 412 || $status === 409 )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        if ( $status !== 200 )
            throw new expMatrixException( 'the upload failed: ' . self::reason( $status, $body ) );
        return $this->verify( $key, $size );
    }

    // ---- an upload in parts: begin, send parts in any order, end it or give it up. Nobody sees a file before the end

    /** @return string the number S3 gives this upload */
    public function beginParts( $key, $type = 'application/octet-stream' )
    {
        $this->lock->assertWritable( $key );
        if ( $this->head( $key ) !== null )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        list( $status, $body ) = $this->send( 'POST', $key, array( 'content-type' => self::type( $type ), expMatrixLock::MARK_HEADER => $this->mark( $key ) ), array( 'uploads' => '' ) );
        if ( $status !== 200 || !preg_match( '#<UploadId>([^<]+)</UploadId>#', $body, $m ) )
            throw new expMatrixException( 'the upload in parts did not begin: ' . self::reason( $status, $body ) );
        return html_entity_decode( $m[1], ENT_XML1 );
    }

    /** @return string the ETag of the part; S3 has compared the bytes with their SHA-256 */
    public function putPart( $key, $upload, $number, $file )
    {
        list( $status, $body, $received ) = $this->send( 'PUT', $key, array(), array( 'partNumber' => (string)(int)$number, 'uploadId' => $upload ), $file );
        if ( $status !== 200 || empty( $received['etag'] ) )
            throw new expMatrixException( 'the part did not arrive: ' . self::reason( $status, $body ) );
        return $received['etag'];
    }

    /** @return array number => array( etag, size ) of the parts S3 has, null when it does not know this upload (any more) */
    public function parts( $key, $upload )
    {
        $parts = array();
        $after = '';
        do
        {
            list( $status, $body ) = $this->send( 'GET', $key, array(), array( 'uploadId' => $upload ) + ( $after !== '' ? array( 'part-number-marker' => $after ) : array() ) );
            if ( $status === 404 )
                return null;
            $xml = $status === 200 ? simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET ) : false;
            if ( $xml === false )
                throw new expMatrixException( 'S3 gave no list of the parts: ' . self::reason( $status, $body ) );
            foreach ( $xml->Part as $part )
                $parts[(int)$part->PartNumber] = array( 'etag' => (string)$part->ETag, 'size' => (int)$part->Size );
            $after = (string)$xml->IsTruncated === 'true' ? (string)$xml->NextPartNumberMarker : '';
        }
        while ( $after !== '' );
        return $parts;
    }

    /** @return string the ETag Amazon S3 gives the file made of these parts */
    public static function partsEtag( array $parts )
    {
        ksort( $parts );
        $sums = '';
        foreach ( $parts as $part )
            $sums .= preg_match( '/^"?([0-9a-f]{32})"?\z/', $part['etag'], $m ) ? hex2bin( $m[1] ) : '';
        return md5( $sums ) . '-' . count( $parts );
    }

    /**
     * @param array $parts what parts() has just given: every number from 1 on, with sizes that add up to $size, else nothing is sent
     * @return array as head(): the parts are one file now, and it has the size it must have
     */
    public function endParts( $key, $upload, array $parts, $size )
    {
        ksort( $parts );
        if ( array_keys( $parts ) !== range( 1, count( $parts ) ) || array_sum( array_column( $parts, 'size' ) ) !== $size )
            throw new expMatrixException( 'the parts are not complete' );
        // the upload may have taken days: a service that ignores the condition below would overwrite a file that came meanwhile
        $this->lock->assertWritable( $key );
        if ( $this->head( $key ) !== null )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        $xml = '';
        foreach ( $parts as $number => $part )
            $xml .= '<Part><PartNumber>' . (int)$number . '</PartNumber><ETag>' . htmlspecialchars( $part['etag'], ENT_XML1 ) . '</ETag></Part>';
        list( $status, $body ) = $this->send( 'POST', $key, array( 'content-type' => 'application/xml', 'if-none-match' => '*' ), array( 'uploadId' => $upload ), '', null,
                                              "<CompleteMultipartUpload xmlns=\"http://s3.amazonaws.com/doc/2006-03-01/\">$xml</CompleteMultipartUpload>" );
        if ( $status === 412 || $status === 409 )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        // the end can fail after S3 has answered 200: the error is in the body then
        if ( $status !== 200 || strpos( $body, '<Error>' ) !== false )
            throw new expMatrixException( 'the parts were not put together: ' . self::reason( $status, $body ) );
        return $this->verify( $key, $size );
    }

    /** Gives an upload in parts up: S3 deletes its parts. A file is never touched */
    public function dropParts( $key, $upload )
    {
        list( $status, $body ) = $this->send( 'DELETE', $key, array(), array( 'uploadId' => $upload ) );
        if ( $status !== 204 && $status !== 200 && $status !== 404 )
            throw new expMatrixException( 'the parts were not deleted: ' . self::reason( $status, $body ) );
    }

    /** A proof that this extension began an upload in parts for this user, with these facts. Cannot be made without the secret key */
    public function partsProof( $key, $upload, $size, $part, $userID, $time )
    {
        return hash_hmac( 'sha256', "expmatrix parts\n" . $this->bucket . "\n$upload\n" . implode( "\n", array( (int)$size, (int)$part, (int)$userID, (int)$time ) ) . "\n" . $key, $this->secret );
    }

    /**
     * Reads a file in pieces.
     *
     * @param int $max bytes; a larger file is not read
     * @param callable $write gets each piece, and returns false to stop
     * @throws expMatrixException when the file is not there, is too large, or was not read to its end
     */
    public function read( $key, $max, callable $write )
    {
        $file = $this->head( $key );
        if ( $file === null )
            throw new expMatrixException( 'there is no such file' );
        if ( $file['size'] > $max )
            throw new expMatrixException( 'the file is too large to be read' );
        $read = 0;
        $this->send( 'GET', $key, array( 'if-match' => $file['etag'] ), array(), '', function ( $curl, $piece ) use ( &$read, $max, $write ) {
            $read += strlen( $piece );
            if ( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ) !== 200 || $read > $max || $write( $piece ) === false )
                return -1;                      // ends the transfer
            return strlen( $piece );
        } );
        if ( $read !== $file['size'] )
            throw new expMatrixException( 'the file was not read to its end' );
    }

    /**
     * Makes a folder: an empty file whose name ends with a slash.
     *
     * @throws expMatrixException, expMatrixLockedException
     */
    public function createFolder( $key )
    {
        $key = rtrim( $key, '/' ) . '/';
        $this->lock->assertWritable( $key, true );
        if ( $this->head( $key ) !== null )
            throw new expMatrixException( 'there is a folder of this name already' );
        list( $status, $body ) = $this->send( 'PUT', $key, array( 'content-type' => 'application/x-directory', 'if-none-match' => '*',
                                                                  expMatrixLock::MARK_HEADER => $this->mark( $key ) ) );
        if ( $status !== 200 )
            throw new expMatrixException( 'the folder was not made: ' . self::reason( $status, $body ) );
    }

    /**
     * Copies a file inside the bucket to a key that does not exist yet and checks the copy.
     *
     * @return array as head() of the copy
     * @throws expMatrixException, expMatrixLockedException
     */
    public function copy( $from, $to )
    {
        $this->lock->assertWritable( $to );
        $source = $this->head( $from );
        if ( $source === null )
            throw new expMatrixException( 'the file to copy does not exist' );
        if ( $source['size'] > self::MAX_PUT )
            throw new expMatrixException( 'the file is larger than 5 GB' );
        if ( $this->head( $to ) !== null )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        list( $status, $body ) = $this->send( 'PUT', $to, array( 'content-type' => self::type( $source['type'] ), 'if-none-match' => '*',
                                                                 'x-amz-copy-source' => '/' . $this->bucket . '/' . self::encode( $from ),
                                                                 'x-amz-copy-source-if-match' => $source['etag'],
                                                                 'x-amz-metadata-directive' => 'REPLACE',
                                                                 expMatrixLock::MARK_HEADER => $this->mark( $to ) ) + $source['keep'] );
        // A copy can fail after S3 has answered 200: the error is in the body then
        if ( $status !== 200 || strpos( $body, '<Error>' ) !== false )
            throw new expMatrixException( 'the copy failed: ' . self::reason( $status, $body ) );
        return $this->verify( $to, $source['size'] );
    }

    /**
     * Deletes a file the extension itself has put there; any other file is refused.
     *
     * @return bool false when there is no such file
     * @throws expMatrixException, expMatrixLockedException
     */
    public function delete( $key )
    {
        $this->lock->assertWritable( $key );
        $file = $this->head( $key );
        if ( $file === null )
            return false;
        if ( !$file['own'] )
            throw new expMatrixLockedException( 'S3 write lock: the file was not put there by this extension' );
        list( $status, $body ) = $this->send( 'DELETE', $key, array( 'if-match' => $file['etag'] ) );
        if ( $status !== 204 && $status !== 200 )
            throw new expMatrixException( 'the file was not deleted: ' . self::reason( $status, $body ) );
        return true;
    }

    /**
     * Whether the service honours the conditions the write lock relies on: If-None-Match for an upload, a copy and the end
     * of an upload in parts, If-Match for a delete. Amazon S3 does; a compatible service that ignores them would overwrite. Works with two empty files in a
     * new folder of its own below WritePrefix, and deletes them again.
     *
     * @return array put, copy, parts, delete => honoured, ignored or the status; left => keys that are still there
     * @throws expMatrixException, expMatrixLockedException
     */
    public function testConditions()
    {
        $folder = $this->lock->prefix() . 'expmatrix-check-' . bin2hex( random_bytes( 8 ) ) . '/';
        $keys = array( $folder . 'a.txt', $folder . 'b.txt' );
        $send = function ( $key, array $more = array() ) {
            return $this->send( 'PUT', $key, $more + array( 'content-type' => 'text/plain', 'if-none-match' => '*', expMatrixLock::MARK_HEADER => $this->mark( $key ) ) );
        };
        $word = function ( array $answer ) {
            return in_array( $answer[0], array( 409, 412 ), true ) ? 'honoured' : ( in_array( $answer[0], array( 200, 204 ), true ) ? 'ignored' : 'HTTP ' . $answer[0] );
        };
        $result = array( 'left' => array() );
        $sent = array();
        $problem = null;
        try
        {
            foreach ( $keys as $key )
            {
                $this->lock->assertWritable( $key );
                $sent[] = $key;
                list( $status, $body ) = $send( $key );
                if ( $status !== 200 )
                    throw new expMatrixException( 'the upload failed: ' . self::reason( $status, $body ) );
            }
            $result['put'] = $word( $send( $keys[0] ) );
            $result['copy'] = $word( $send( $keys[1], array( 'x-amz-copy-source' => '/' . $this->bucket . '/' . self::encode( $keys[0] ), 'x-amz-metadata-directive' => 'REPLACE' ) ) );
            $result['parts'] = $this->testParts( $keys[1], $word );
            $result['delete'] = $word( $this->send( 'DELETE', $keys[0], array( 'if-match' => '"' . str_repeat( '0', 32 ) . '"' ) ) );
        }
        catch ( RuntimeException $e )
        {
            $problem = $e;
        }
        foreach ( $sent as $key )
        {
            try
            {
                $this->delete( $key );
            }
            catch ( RuntimeException $e )
            {
                $result['left'][] = $key;
            }
        }
        if ( $problem && $result['left'] )
            throw new expMatrixException( $problem->getMessage() . '; perhaps still there, please delete: ' . implode( ', ', $result['left'] ), 0, $problem );
        if ( $problem )
            throw $problem;
        return $result;
    }

    /** Puts one part of one byte together onto a file that exists. @return string as in testConditions() */
    private function testParts( $key, callable $word )
    {
        $file = tempnam( sys_get_temp_dir(), 'expmatrix' );
        $upload = null;
        try
        {
            file_put_contents( $file, 'x' );
            list( $status, $body ) = $this->send( 'POST', $key, array( 'content-type' => 'text/plain', expMatrixLock::MARK_HEADER => $this->mark( $key ) ), array( 'uploads' => '' ) );
            if ( $status !== 200 || !preg_match( '#<UploadId>([^<]+)</UploadId>#', $body, $m ) )
                return 'HTTP ' . $status;
            $upload = html_entity_decode( $m[1], ENT_XML1 );
            $etag = $this->putPart( $key, $upload, 1, $file );
            $answer = $this->send( 'POST', $key, array( 'content-type' => 'application/xml', 'if-none-match' => '*' ), array( 'uploadId' => $upload ), '', null,
                                   '<CompleteMultipartUpload xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><Part><PartNumber>1</PartNumber><ETag>' . htmlspecialchars( $etag, ENT_XML1 ) . '</ETag></Part></CompleteMultipartUpload>' );
            if ( $answer[0] === 200 && strpos( $answer[1], '<Error>' ) !== false )          // refused after the 200 was on its way
                return strpos( $answer[1], '<Code>PreconditionFailed</Code>' ) !== false ? 'honoured' : self::reason( 200, $answer[1] );
            if ( $word( $answer ) === 'ignored' )
                $upload = null;                                                             // it is a file now
            return $word( $answer );
        }
        finally
        {
            unlink( $file );
            if ( $upload !== null )
                $this->dropParts( $key, $upload );
        }
    }

    /**
     * The form fields for one upload straight from the browser: exactly this key, this type, at most this size.
     * S3 has no "If-None-Match" for form uploads, so the key must be one the server has just made up; it is looked
     * up here as well.
     *
     * @return array url, fields (name => value), expires (time stamp)
     * @throws expMatrixException, expMatrixLockedException
     */
    public function signedForm( $key, $type, $maxSize, $seconds = 300, $time = null )
    {
        $this->lock->assertWritable( $key );
        if ( strpos( $key, '${' ) !== false )   // S3 would put the browser's file name there
            throw new expMatrixLockedException( 'S3 write lock: the key holds a placeholder' );
        if ( $maxSize < 1 || $maxSize > self::MAX_PUT )
            throw new expMatrixException( 'the size is not allowed' );
        if ( $this->head( $key ) !== null )
            throw new expMatrixException( 'a file of this name exists already; it is not overwritten' );
        $time = $time === null ? time() : $time;
        $expires = $time + max( 30, min( 900, (int)$seconds ) );
        $date = gmdate( 'Ymd\THis\Z', $time );
        $fields = array( 'key' => $key, 'content-type' => self::type( $type ), 'success_action_status' => '201',
                         expMatrixLock::MARK_HEADER => $this->mark( $key ),
                         'x-amz-algorithm' => 'AWS4-HMAC-SHA256', 'x-amz-credential' => $this->key . '/' . $this->scope( $date ), 'x-amz-date' => $date );
        $conditions = array( array( 'bucket' => $this->bucket ), array( 'content-length-range', 1, (int)$maxSize ) );
        foreach ( $fields as $name => $value )
            $conditions[] = array( 'eq', '$' . $name, $value );
        $policy = base64_encode( json_encode( array( 'expiration' => gmdate( 'Y-m-d\TH:i:s\Z', $expires ), 'conditions' => $conditions ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
        $fields['policy'] = $policy;
        $fields['x-amz-signature'] = $this->signature( $date, $policy );
        return array( 'url' => $this->base . '/', 'fields' => $fields, 'expires' => $expires );
    }

    // ---- the request

    /** @return int bytes of a local file as it is now: PHP can remember the size of an earlier file of this name */
    private static function fileSize( $file )
    {
        clearstatcache( true, $file );
        return filesize( $file );
    }

    /**
     * The only place a request leaves from.
     *
     * @param string $file a local file sent as the body
     * @param string $text the body of a POST
     * @return array( int status, string body, array lower-case header => value )
     */
    private function send( $method, $key, array $headers = array(), array $query = array(), $file = '', $write = null, $text = '' )
    {
        $url = $this->url( $key ) . ( $query ? '?' . self::query( $query ) : '' );
        $size = $file !== '' ? self::fileSize( $file ) : 0;
        $payload = $file !== '' ? hash_file( 'sha256', $file ) : hash( 'sha256', $text );
        $date = gmdate( 'Ymd\THis\Z' );
        $headers += array( 'host' => $this->host, 'x-amz-date' => $date, 'x-amz-content-sha256' => $payload );
        $headers['authorization'] = $this->authorization( $method, parse_url( $url, PHP_URL_PATH ), self::query( $query ), $headers, $payload );

        $this->lock->check( $method, $url, $headers, $this->base, $this->bucket );

        $lines = array( 'Expect:' );
        foreach ( $headers as $name => $value )
            $lines[] = $name . ': ' . $value;
        $received = array();
        $options = array(
            CURLOPT_URL => $url,
            CURLOPT_PATH_AS_IS => true,             // what was checked is what is sent
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min( 5, $this->timeout ),
            CURLOPT_HEADERFUNCTION => function ( $handle, $line ) use ( &$received ) {
                $parts = explode( ':', $line, 2 );
                if ( count( $parts ) === 2 )
                    $received[strtolower( trim( $parts[0] ) )] = trim( $parts[1] );
                return strlen( $line );
            } );
        if ( $write !== null )
            $options[CURLOPT_WRITEFUNCTION] = $write;
        $body = null;
        if ( $method === 'HEAD' )
            $options[CURLOPT_NOBODY] = true;
        elseif ( $method === 'PUT' )
        {
            $body = fopen( $file !== '' ? $file : 'php://memory', 'rb' );
            $options += array( CURLOPT_UPLOAD => true, CURLOPT_INFILE => $body, CURLOPT_INFILESIZE => $size );
        }
        elseif ( $method !== 'GET' )
            $options[CURLOPT_CUSTOMREQUEST] = $method;
        if ( $method === 'POST' )
            $options[CURLOPT_POSTFIELDS] = $text;
        $copy = isset( $headers['x-amz-copy-source'] );
        if ( $method === 'PUT' && !$copy )          // a large file takes its time; only a standstill ends it
            $options += array( CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 60 );
        else                                        // copying a large file and putting many parts together take S3 up to some minutes, in silence
            $options[CURLOPT_TIMEOUT] = $method === 'POST' || $copy ? max( 300, $this->timeout ) : $this->timeout;
        $options[CURLOPT_HTTPHEADER] = $lines;

        $curl = curl_init();
        curl_setopt_array( $curl, $options );
        $answer = curl_exec( $curl );
        $error = curl_error( $curl );
        $status = (int)curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
        unset( $curl );
        if ( $body )
            fclose( $body );
        if ( $answer === false )
            throw new expMatrixException( 'S3 cannot be reached: ' . $error );
        return array( $status, (string)$answer, $received );
    }

    /** The file is there with the size it must have, or an exception */
    private function verify( $key, $size )
    {
        $file = $this->head( $key );
        if ( $file === null || $file['size'] !== $size )
            throw new expMatrixException( 'the file in the bucket is not complete' );
        return $file;
    }

    /** The mark of a file the extension put there: bound to the key, cannot be made without the secret key */
    private function mark( $key )
    {
        return hash_hmac( 'sha256', "expmatrix\n" . $this->bucket . "\n" . $key, $this->secret );
    }

    private function authorization( $method, $path, $query, array $headers, $payload )
    {
        $signed = array();
        foreach ( $headers as $name => $value )
            $signed[$name] = preg_replace( '/\s+/', ' ', trim( (string)$value ) );
        ksort( $signed, SORT_STRING );
        $lines = '';
        foreach ( $signed as $name => $value )
            $lines .= $name . ':' . $value . "\n";
        $names = implode( ';', array_keys( $signed ) );
        $scope = $this->scope( $headers['x-amz-date'] );
        $request = implode( "\n", array( $method, $path, $query, $lines, $names, $payload ) );
        return 'AWS4-HMAC-SHA256 Credential=' . $this->key . '/' . $scope . ', SignedHeaders=' . $names . ', Signature='
            . $this->signature( $headers['x-amz-date'], "AWS4-HMAC-SHA256\n" . $headers['x-amz-date'] . "\n$scope\n" . hash( 'sha256', $request ) );
    }

    private function scope( $date )
    {
        return substr( $date, 0, 8 ) . '/' . $this->region . '/s3/aws4_request';
    }

    private function signature( $date, $text )
    {
        $key = 'AWS4' . $this->secret;
        foreach ( array( substr( $date, 0, 8 ), $this->region, 's3', 'aws4_request' ) as $part )
            $key = hash_hmac( 'sha256', $part, $key, true );
        return hash_hmac( 'sha256', $text, $key );
    }

    private static function encode( $key )
    {
        return implode( '/', array_map( 'rawurlencode', explode( '/', (string)$key ) ) );
    }

    private static function query( array $query )
    {
        ksort( $query, SORT_STRING );
        $pairs = array();
        foreach ( $query as $name => $value )
            $pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
        return implode( '&', $pairs );
    }

    private static function type( $type )
    {
        return preg_match( '#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+( ?; ?[A-Za-z0-9-]+=[A-Za-z0-9._"-]+)?\z#', (string)$type ) ? (string)$type : 'application/octet-stream';
    }

    /** The error of an answer in words: S3's code only, its message can repeat parts of the request */
    private static function reason( $status, $body )
    {
        return ( preg_match( '#<Code>([A-Za-z0-9]+)</Code>#', (string)$body, $m ) ? $m[1] . ' ' : '' ) . "(HTTP $status)";
    }
}
