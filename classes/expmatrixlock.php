<?php
/**
 * File containing the expMatrixLock and expMatrixLockedException classes.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

/** A request (or a signature) the write lock refused. Nothing has left the server. */
class expMatrixLockedException extends RuntimeException
{
}

/**
 * The write lock of the extension: decides on the finished request, right before it is sent, what may leave the server.
 *
 * expmatrix.ini [MatrixSettings] (and s3.ini [S3Settings] of ezs3upload: the stricter one wins, see combine())
 *   WriteAccess=disabled   (default, also for a missing or unknown value) only GET, HEAD and LIST
 *   WriteAccess=prefix     writes only below WritePrefix
 *   WriteAccess=enabled    writes in the whole bucket
 *   WritePrefix=folder/    needed for "prefix"; with "enabled" it is only the folder of new uploads
 *
 * In every mode: one object per request, no sub resource (ACL, policy, CORS, lifecycle, tagging, bulk delete), a PUT or
 * COPY only with "If-None-Match: *" (never overwrites), a DELETE only with "If-Match" of the file that was looked at before.
 * That a DELETE names a file of the extension itself is checked in expMatrixClient::delete(), the only place that can send one.
 *
 * An upload in parts is the one exception to "a write has no query": begin (POST ?uploads, with the mark), a part (PUT
 * ?partNumber&uploadId), the end (POST ?uploadId, with "If-None-Match: *", so it never overwrites) and giving up (DELETE
 * ?uploadId, which removes the parts and never a file). All four only for a key that may be written to.
 *
 * The check reads the URL as it goes out, not the values it was made of. No setting can widen it at run time.
 */
final class expMatrixLock
{
    const DISABLED = 'disabled';
    const PREFIX = 'prefix';
    const ENABLED = 'enabled';

    /** Shortest prefix, without its last slash */
    const MIN_PREFIX = 4;

    /** Bytes S3 allows for a key */
    const MAX_KEY = 1024;

    /** The header every file of the extension carries */
    const MARK_HEADER = 'x-amz-meta-expmatrix';

    /** Query names a GET may have */
    private static $readQuery = array( 'list-type', 'prefix', 'delimiter', 'continuation-token', 'start-after', 'max-keys', 'encoding-type',
                                        'uploadId', 'part-number-marker' );

    /** Headers a write may have; everything else (x-amz-acl, x-amz-grant-*, x-amz-tagging ...) is refused */
    private static $writeHeaders = array(
        'PUT' => array( 'host', 'content-type', 'content-length', 'if-none-match', 'x-amz-date', 'x-amz-content-sha256', 'authorization',
                        'x-amz-copy-source', 'x-amz-copy-source-if-match', 'x-amz-metadata-directive',
                        'cache-control', 'content-disposition', 'content-encoding', 'content-language', 'expires' ),
        'DELETE' => array( 'host', 'if-match', 'x-amz-date', 'x-amz-content-sha256', 'authorization' ) );

    /** An upload in parts: method and query names => the headers it may have */
    private static $partHeaders = array(
        'POST uploads' => array( 'host', 'content-type', 'x-amz-date', 'x-amz-content-sha256', 'authorization', self::MARK_HEADER ),
        'PUT partNumber uploadId' => array( 'host', 'x-amz-date', 'x-amz-content-sha256', 'authorization' ),
        'POST uploadId' => array( 'host', 'content-type', 'if-none-match', 'x-amz-date', 'x-amz-content-sha256', 'authorization' ),
        'DELETE uploadId' => array( 'host', 'x-amz-date', 'x-amz-content-sha256', 'authorization' ) );

    private $mode;
    private $prefix;

    public function __construct( $mode, $prefix )
    {
        $this->mode = in_array( $mode, array( self::PREFIX, self::ENABLED ), true ) ? $mode : self::DISABLED;
        $this->prefix = (string)$prefix;
    }

    /**
     * The lock of several settings files: the strictest wins. A file without WriteAccess has no say, except that its
     * WritePrefix counts. Prefixes must lie inside each other; the longest is taken.
     *
     * @param array $files list of array( WriteAccess, WritePrefix ), '' for a missing value
     * @return array( WriteAccess, WritePrefix )
     */
    public static function combine( array $files )
    {
        $modes = array();
        $prefixes = array();
        foreach ( $files as $file )
        {
            if ( trim( (string)$file[0] ) !== '' )
                $modes[] = in_array( trim( $file[0] ), array( self::PREFIX, self::ENABLED ), true ) ? trim( $file[0] ) : self::DISABLED;
            if ( trim( (string)$file[1] ) !== '' )
                $prefixes[] = trim( $file[1] );
        }
        if ( !$modes || in_array( self::DISABLED, $modes, true ) )
            return array( self::DISABLED, '' );
        if ( !in_array( self::PREFIX, $modes, true ) )
            return array( self::ENABLED, $prefixes ? $prefixes[0] : '' );
        $longest = '';
        foreach ( $prefixes as $prefix )
        {
            $short = strlen( $prefix ) < strlen( $longest ) ? $prefix : $longest;
            $long = $short === $prefix ? $longest : $prefix;
            if ( self::prefixProblem( $prefix ) !== '' || strncmp( $long, $short, strlen( $short ) ) !== 0 )
                return array( self::DISABLED, '' );
            $longest = $long;
        }
        return array( self::PREFIX, $longest );
    }

    /** @return string disabled, prefix or enabled */
    public function mode()
    {
        return $this->mode;
    }

    /** @return string */
    public function prefix()
    {
        return $this->prefix;
    }

    /** @return bool whether anything may be written at all */
    public function writable()
    {
        return $this->mode === self::ENABLED || ( $this->mode === self::PREFIX && self::prefixProblem( $this->prefix ) === '' );
    }

    /** @return string why a WritePrefix is not accepted, '' when it is fine */
    public static function prefixProblem( $prefix )
    {
        $prefix = (string)$prefix;
        if ( substr( $prefix, -1 ) !== '/' )
            return 'WritePrefix must end with a slash';
        if ( strlen( $prefix ) <= self::MIN_PREFIX )
            return 'WritePrefix is too short';
        if ( !preg_match( '#^[A-Za-z0-9][A-Za-z0-9._/-]*/\z#', $prefix ) )
            return 'WritePrefix may hold letters, digits, dot, dash, underscore and slash, and starts with a letter or digit';
        return self::keyProblem( $prefix . 'x' );
    }

    /**
     * @param string $key decoded
     * @return string why the key is not accepted for a write, '' when it is fine
     */
    public static function keyProblem( $key )
    {
        $key = (string)$key;
        if ( $key === '' )
            return 'the key is empty';
        if ( strlen( $key ) > self::MAX_KEY )
            return 'the key is too long';
        // An encoded separator must not hide in the name: look at every layer of encoding
        for ( $i = 0, $layer = $key; $i < 8; $i++ )
        {
            if ( preg_match( '#[\x00-\x1f\x7f\\\\]#', $layer ) || !preg_match( '//u', $layer ) )
                return 'the key holds characters that are not allowed';
            if ( $layer[0] === '/' )
                return 'the key starts with a slash';
            if ( substr( $layer, -1 ) === '/' )
                return 'the key names a folder';
            foreach ( explode( '/', $layer ) as $part )
            {
                if ( $part === '' )
                    return 'the key holds an empty folder name (//)';
                if ( trim( $part, '. ' ) === '' )
                    return 'the key holds . or ..';
            }
            $next = rawurldecode( $layer );
            if ( $next === $layer )
                return '';
            $layer = $next;
        }
        return 'the key is encoded too often';
    }

    /**
     * Refuses unless $key may be written to now.
     *
     * @param bool $folder whether $key is a new folder: an empty file whose name ends with a slash
     * @throws expMatrixLockedException
     */
    public function assertWritable( $key, $folder = false )
    {
        if ( $this->mode === self::DISABLED )
            $this->refuse( 'writing is switched off (expmatrix.ini [MatrixSettings] WriteAccess)' );
        if ( $this->mode === self::PREFIX )
        {
            $problem = self::prefixProblem( $this->prefix );
            if ( $problem !== '' )
                $this->refuse( $problem );
        }
        $problem = self::keyProblem( $folder && substr( $key, -1 ) === '/' ? substr( $key, 0, -1 ) : $key );
        if ( $problem !== '' )
            $this->refuse( $problem );
        if ( $this->mode === self::PREFIX && ( strncmp( $key, $this->prefix, strlen( $this->prefix ) ) !== 0 || $key === $this->prefix ) )
            $this->refuse( 'the key is outside of WritePrefix' );
    }

    /**
     * The last check before a request goes out.
     *
     * @param string $method
     * @param string $url the whole URL as it is sent
     * @param array $headers lower-case name => value as they are sent
     * @param string $base scheme://host[:port] (and /bucket with path-style addresses) of the configured bucket
     * @param string $bucket
     * @return string the decoded key ('' for the bucket itself)
     * @throws expMatrixLockedException
     */
    public function check( $method, $url, array $headers, $base, $bucket )
    {
        if ( strncmp( $url, $base . '/', strlen( $base ) + 1 ) !== 0 || strpos( $url, '#' ) !== false )
            $this->refuse( 'the address is not that of the configured bucket' );
        $parts = explode( '?', substr( $url, strlen( $base ) + 1 ), 2 );
        $key = rawurldecode( $parts[0] );
        $query = isset( $parts[1] ) ? $parts[1] : '';

        if ( $method === 'GET' || $method === 'HEAD' )
        {
            foreach ( $query === '' ? array() : explode( '&', $query ) as $pair )
                if ( !in_array( rawurldecode( explode( '=', $pair, 2 )[0] ), self::$readQuery, true ) )
                    $this->refuse( 'this query is not a read of a file or a list' );
            foreach ( explode( '/', $key ) as $part )
                if ( $part === '..' || $part === '.' )
                    $this->refuse( 'the key holds . or ..' );
            return $key;
        }

        if ( isset( $parts[1] ) )
        {
            $this->checkPart( $method, $query, $headers );
            $this->assertWritable( $key );
            return $key;
        }
        if ( !isset( self::$writeHeaders[$method] ) )
            $this->refuse( 'the method ' . preg_replace( '/[^A-Z]/', '', $method ) . ' is never used' );
        foreach ( $headers as $name => $value )
        {
            if ( !in_array( $name, self::$writeHeaders[$method], true )
                 && !( $method === 'PUT' && preg_match( '/^x-amz-meta-[a-z0-9_.-]+\z/', $name ) ) )
                $this->refuse( 'the header ' . preg_replace( '/[^a-z0-9-]/', '', $name ) . ' is not allowed in a write' );
            if ( preg_match( '/[\r\n\x00]/', (string)$value ) )
                $this->refuse( 'a header holds a line break' );
        }
        // Only an empty new file can be a folder; a folder is never copied or deleted
        $this->assertWritable( $key, $method === 'PUT' && !isset( $headers['x-amz-copy-source'] )
                                     && isset( $headers['x-amz-content-sha256'] ) && $headers['x-amz-content-sha256'] === hash( 'sha256', '' ) );
        if ( $method === 'PUT' && ( !isset( $headers['if-none-match'] ) || $headers['if-none-match'] !== '*' ) )
            $this->refuse( 'a write must not overwrite (If-None-Match: *)' );
        if ( $method === 'PUT' && empty( $headers[self::MARK_HEADER] ) )
            $this->refuse( 'a write carries the mark of the extension' );
        if ( isset( $headers['x-amz-copy-source'] ) && strncmp( $headers['x-amz-copy-source'], "/$bucket/", strlen( $bucket ) + 2 ) !== 0 )
            $this->refuse( 'a copy reads from the same bucket only' );
        if ( $method === 'DELETE' && ( !isset( $headers['if-match'] ) || trim( $headers['if-match'], '"* ' ) === '' ) )
            $this->refuse( 'a delete names the version of the file it means (If-Match)' );
        return $key;
    }

    /** One of the four requests of an upload in parts, with nothing else in its query or headers */
    private function checkPart( $method, $query, array $headers )
    {
        $values = array();
        foreach ( explode( '&', $query ) as $pair )
        {
            $pair = explode( '=', $pair, 2 );
            if ( isset( $values[$pair[0]] ) )
                $this->refuse( 'a query name comes twice' );
            $values[$pair[0]] = isset( $pair[1] ) ? $pair[1] : '';
        }
        ksort( $values, SORT_STRING );
        $kind = $method . ' ' . implode( ' ', array_keys( $values ) );
        if ( !isset( self::$partHeaders[$kind] ) )
            $this->refuse( 'a write has no query, except for an upload in parts' );
        if ( isset( $values['uploads'] ) && $values['uploads'] !== '' )
            $this->refuse( 'the beginning of an upload in parts has no value' );
        if ( isset( $values['uploadId'] ) && !preg_match( '/^[A-Za-z0-9._~%-]{1,1024}\z/', $values['uploadId'] ) )
            $this->refuse( 'the number of the upload in parts is not one' );
        if ( isset( $values['partNumber'] ) && ( !preg_match( '/^[1-9][0-9]{0,4}\z/', $values['partNumber'] ) || (int)$values['partNumber'] > 10000 ) )
            $this->refuse( 'the number of the part is not one' );
        foreach ( $headers as $name => $value )
            if ( !in_array( $name, self::$partHeaders[$kind], true ) || preg_match( '/[\r\n\x00]/', (string)$value ) )
                $this->refuse( 'the header ' . preg_replace( '/[^a-z0-9-]/', '', $name ) . ' is not allowed in an upload in parts' );
        if ( $kind === 'POST uploads' && empty( $headers[self::MARK_HEADER] ) )
            $this->refuse( 'a write carries the mark of the extension' );
        if ( $kind === 'POST uploadId' && ( !isset( $headers['if-none-match'] ) || $headers['if-none-match'] !== '*' ) )
            $this->refuse( 'a write must not overwrite (If-None-Match: *)' );
    }

    private function refuse( $why )
    {
        throw new expMatrixLockedException( 'S3 write lock: ' . $why );
    }
}
