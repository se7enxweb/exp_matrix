<?php
/**
 * File containing the expMatrixFiles class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixcommandline.php';
require_once __DIR__ . '/expmatrixclient.php';

/** The rules for uploaded files and for links to them (expmatrix.ini [MatrixSettings]). */
class expMatrixFiles
{
    /** The datatype's name, and the one of the extension ezs3upload it grew out of */
    const TYPES = array( 'expmatrix', 'ezs3upload' );

    /** data_float of a path that somebody without the policy expmatrix/read entered and that was not checked, see store() */
    const NOT_CONFIRMED = -1;

    /** Endings accepted when expmatrix.ini names none (a site that still runs on s3.ini: all but the refused ones) */
    const ALLOWED = array( 'pdf', 'txt', 'csv', 'rtf', 'md', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'epub',
                           'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'tif', 'tiff', 'bmp', 'psd', 'ai', 'eps',
                           'mp3', 'm4a', 'ogg', 'oga', 'wav', 'flac', 'mp4', 'm4v', 'mov', 'webm', 'ogv', 'avi', 'mkv',
                           'zip', 'gz', 'tgz', 'bz2', 'xz', '7z', 'tar', 'rar' );

    /** Never accepted: programs of a web server, and what a browser would run */
    const REFUSED = array( 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar', 'cgi', 'fcgi', 'asp', 'aspx', 'jsp', 'htaccess', 'htpasswd',
                           'html', 'htm', 'xhtml', 'xht', 'shtml', 'mht', 'mhtml', 'svg', 'svgz', 'js', 'mjs', 'swf', 'hta', 'vbs', 'wsf',
                           'exe', 'bat', 'cmd', 'com', 'scr', 'msi' );

    /** @return string the condition for the datatype's rows */
    public static function typeCondition()
    {
        return "data_type_string IN ( '" . implode( "', '", self::TYPES ) . "' )";
    }

    /**
     * @return string a condition for texts with $key in them, also with a space in front. The escape character is named: the
     *                engines do not agree on one of their own, and SQLite and Oracle have none
     */
    public static function contains( $column, $key )
    {
        return "$column LIKE '%" . eZDB::instance()->escapeString( strtr( $key, array( '!' => '!!', '%' => '!%', '_' => '!_' ) ) ) . "%' ESCAPE '!'";
    }

    /** @return array the attributes of the datatype in a data map */
    public static function matrixAttributes( array $map )
    {
        $only = (string)expMatrixClient::setting( 'AttributeIdentifier', '' );
        return array_filter( $map, function ( $attribute, $identifier ) use ( $only ) {
            return in_array( $attribute->attribute( 'data_type_string' ), self::TYPES, true ) && ( $only === '' || $identifier === $only );
        }, ARRAY_FILTER_USE_BOTH );
    }

    /** @return int the largest upload in bytes: expmatrix.ini FileSizeLimit (KB, default 1 GB), the class attribute's limit (MB), 5 GB */
    public static function maxSize( $classMegabytes = 0 )
    {
        $limits = array( expMatrixClient::MAX_PUT );
        $kilobytes = (int)expMatrixClient::setting( 'FileSizeLimit', expMatrixClient::oldSettings() ? 0 : 1048576 );
        if ( $kilobytes > 0 )
            $limits[] = $kilobytes * 1024;
        if ( (int)$classMegabytes > 0 )
            $limits[] = (int)$classMegabytes * 1048576;
        return min( $limits );
    }

    /** @return int the largest file that fits through a form of this PHP */
    public static function maxFormSize( $classMegabytes = 0 )
    {
        return min( self::maxSize( $classMegabytes ), self::phpLimit() );
    }

    /** @return int bytes one request may carry: upload_max_filesize, post_max_size, and expmatrix.ini OnePieceLimit (KB) */
    public static function phpLimit()
    {
        $limits = array( expMatrixClient::MAX_PUT );
        $kilobytes = (int)expMatrixClient::setting( 'OnePieceLimit', 0 );
        if ( $kilobytes > 0 )
            $limits[] = $kilobytes * 1024;
        foreach ( array( 'upload_max_filesize', 'post_max_size' ) as $name )
        {
            $value = trim( (string)ini_get( $name ) );
            $units = array( 'k' => 1024, 'm' => 1048576, 'g' => 1073741824 );
            $unit = strtolower( substr( $value, -1 ) );
            $bytes = (int)$value * ( isset( $units[$unit] ) ? $units[$unit] : 1 );
            if ( $bytes > 0 )
                $limits[] = $bytes;
        }
        return min( $limits );
    }

    /** @return bool whether a file of this name may be uploaded (file.ini FileExtensionBlackList, expmatrix.ini AllowedFileExtensions) */
    public static function nameAllowed( $name )
    {
        $refused = self::REFUSED;
        if ( class_exists( 'eZINI' ) && eZINI::instance( 'file.ini' )->hasVariable( 'FileSettings', 'FileExtensionBlackList' ) )
            $refused = array_merge( $refused, array_map( 'strtolower', (array)eZINI::instance( 'file.ini' )->variable( 'FileSettings', 'FileExtensionBlackList' ) ) );
        $allowed = array_filter( array_map( 'strtolower', (array)expMatrixClient::setting( 'AllowedFileExtensions', expMatrixClient::oldSettings() ? array( '*' ) : self::ALLOWED ) ) );
        // the name as it was given, and the one it is stored under: evil.html_ becomes evil.html
        foreach ( array( $name, self::cleanName( $name ) ) as $given )
        {
            $parts = explode( '.', strtolower( rtrim( self::baseName( str_replace( '\\', '/', (string)$given ) ), '. ' ) ) );
            array_shift( $parts );
            if ( array_intersect( $parts, $refused ) )          // every ending: evil.php.jpg too
                return false;
            if ( !in_array( '*', $allowed, true ) && !( $parts && in_array( end( $parts ), $allowed, true ) ) )
                return false;
        }
        return true;
    }

    /** @return string the type a file is stored with: by its ending, never what a browser says, and never one a browser runs */
    public static function storedType( $key )
    {
        $mime = eZMimeType::findByURL( self::baseName( $key ) );
        return preg_match( '/html|xml|script|svg|flash/i', (string)$mime['name'] ) ? 'application/octet-stream' : (string)$mime['name'];
    }

    /** Longest file name: letters, and bytes in UTF-8 (a file system takes 255, with room for a number) */
    const NAME_LETTERS = 120;
    const NAME_BYTES = 200;

    /**
     * @return string a file name of letters and digits of every script, dot, dash and underscore. The same letter is always
     *                stored in the same way: macOS writes an umlaut as two characters, others as one
     */
    public static function cleanName( $name )
    {
        $name = self::baseName( str_replace( '\\', '/', (string)$name ) );
        if ( !preg_match( '//u', $name ) )
            $name = preg_replace( '/[^A-Za-z0-9._-]+/', '_', $name );
        if ( class_exists( 'Normalizer' ) )
            $name = (string)( Normalizer::normalize( $name, Normalizer::FORM_C ) ?: $name );
        $name = rtrim( preg_replace( '/[^\p{L}\p{M}\p{N}._-]+/u', '_', $name ), '._' );
        // only the ending is left of a name in other letters: it stays an ending
        $name = preg_match( '/^[._]*\.([A-Za-z0-9-]+)\z/', $name, $m ) ? 'file.' . $m[1] : ltrim( $name, '._' );
        if ( mb_strlen( $name, 'UTF-8' ) > self::NAME_LETTERS || strlen( $name ) > self::NAME_BYTES )
        {
            $ending = (string)strrchr( $name, '.' );
            if ( strlen( $ending ) >= 20 )
                $ending = '';
            $start = mb_substr( substr( $name, 0, strlen( $name ) - strlen( $ending ) ), 0, self::NAME_LETTERS - mb_strlen( $ending, 'UTF-8' ), 'UTF-8' );
            $name = mb_strcut( $start, 0, self::NAME_BYTES - strlen( $ending ), 'UTF-8' ) . $ending;      // never in the middle of a letter
        }
        return $name === '' ? 'file' : $name;
    }

    /** Code of the exception for a name that is taken, and how many names are tried after somebody else was faster */
    const TAKEN = 412;
    const NAME_TRIES = 50;

    /** @return bool expmatrix.ini UniqueFolder: whether each uploaded file gets a random folder of its own */
    public static function uniqueFolder()
    {
        return expMatrixClient::setting( 'UniqueFolder', 'disabled' ) === 'enabled';
    }

    /** @return string a folder nobody can guess, for one file */
    public static function randomFolder()
    {
        return bin2hex( random_bytes( 6 ) ) . '/';
    }

    /** @return bool whether an upload failed only because there is a file of this name */
    public static function isTaken( Throwable $e )
    {
        return $e->getCode() === self::TAKEN || ( $e instanceof expMatrixException && strpos( $e->getMessage(), 'exists already' ) !== false );
    }

    /** @return string the last part of a path. Not basename(): before PHP 8 that goes by the locale of the server and drops letters such as Ä at the beginning */
    public static function baseName( $path )
    {
        $path = rtrim( $path, '/' );
        $slash = strrpos( $path, '/' );
        return $slash === false ? $path : substr( $path, $slash + 1 );
    }

    /** @return string name.pdf, name-1.pdf, name-2.pdf ... */
    public static function numbered( $name, $number )
    {
        $ending = (string)strrchr( $name, '.' );
        return $number ? substr( $name, 0, strlen( $name ) - strlen( $ending ) ) . "-$number$ending" : $name;
    }

    /**
     * Uploads a local file into the folder of its content, under its own name or the next free one (UniqueFolder=enabled: in a
     * random folder). S3 itself refuses a name that is taken, so of two uploads at the same moment one gets the next name.
     *
     * A name that content holds counts as taken, also when its file is gone: readers of that content would get the new file.
     *
     * @return array key, file (as expMatrixClient::head())
     * @throws expMatrixException, expMatrixLockedException
     */
    public static function putNew( expMatrixClient $client, $file, $directory, $name )
    {
        clearstatcache( true, $file );        // a long-running PHP process may remember the size of an earlier file of this name
        if ( self::uniqueFolder() )
        {
            $key = self::newKey( $directory, $name );
            return array( $key, $client->put( $file, $key, self::storedType( $key ) ) );
        }
        $folder = self::uploadFolder( $directory );
        $name = self::cleanName( $name );
        $client->lock()->assertWritable( $folder . $name );
        $start = $folder . substr( $name, 0, strlen( $name ) - strlen( (string)strrchr( $name, '.' ) ) );
        $taken = self::inContent( $start );
        $next = '';
        for ( $page = 0; $page < 20; $page++ )
        {
            $list = $client->listFiles( $start, 1000, $next );
            $taken += array_fill_keys( array_column( $list['files'], 'key' ), true );
            if ( ( $next = $list['next'] ) === '' )
                break;
        }
        for ( $number = 0, $tries = 0; $tries < self::NAME_TRIES; $number++ )
        {
            $key = $folder . self::numbered( $name, $number );
            if ( isset( $taken[$key] ) )
                continue;
            $tries++;
            try
            {
                return array( $key, $client->put( $file, $key, self::storedType( $key ) ) );
            }
            catch ( expMatrixException $e )
            {
                if ( !self::isTaken( $e ) )
                    throw $e;
            }
        }
        throw new expMatrixException( "no free name found for $folder$name", self::TAKEN );
    }

    /** @return array path => true of the paths in content, of every version, that begin with $start */
    public static function inContent( $start )
    {
        $rows = eZDB::instance()->arrayQuery( 'SELECT data_text FROM ezcontentobject_attribute WHERE ' . self::typeCondition() . ' AND ' . self::contains( 'data_text', $start ) );
        if ( !is_array( $rows ) )
            throw new expMatrixException( 'the content could not be asked' );
        return array_fill_keys( array_map( 'trim', array_column( $rows, 'data_text' ) ), true );
    }

    /**
     * The key of an upload the browser sends straight to the bucket, and of every upload with UniqueFolder=enabled: folder of
     * new uploads, folder of the content, a random folder, the file's name. S3 has no "do not overwrite" for uploads from
     * the browser, so only a folder nobody else has keeps them away from existing files.
     */
    public static function newKey( $directory, $name )
    {
        return self::uploadFolder( $directory ) . self::randomFolder() . self::cleanName( $name );
    }

    /** @return string the folder of new uploads: WritePrefix and the folder of the content */
    public static function uploadFolder( $directory )
    {
        $key = expMatrixClient::setting( 'WritePrefix', '' );
        $parts = array();
        foreach ( explode( '/', (string)$directory ) as $part )
        {
            $part = trim( preg_replace( '/[^A-Za-z0-9._-]+/', '_', $part ), '._' );
            if ( $part !== '' )
                $parts[] = $part;
        }
        $directory = trim( substr( implode( '/', $parts ), 0, 200 ), '/.' );
        return trim( (string)$key ) . ( $directory !== '' ? $directory . '/' : '' );
    }

    /** @return bool whether links go through expmatrix/download, which checks the reader and signs for a short time */
    public static function signedLinks()
    {
        return expMatrixClient::setting( 'DownloadLinks', expMatrixClient::oldSettings() ? 'public' : 'signed' ) !== 'public';
    }

    /** @return int seconds a signed download address is valid */
    public static function linkSeconds()
    {
        return max( 10, min( 86400, (int)expMatrixClient::setting( 'SignedLinkSeconds', 300 ) ) );
    }

    /** Types a browser may show itself; every other file is a download, so that no page or script of a file runs */
    const SHOWN = array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif', 'application/pdf',
                         'audio/mpeg', 'audio/mp4', 'audio/ogg', 'audio/wav', 'video/mp4', 'video/webm', 'video/ogg' );

    /** @return array the headers S3 is to answer with: the type by the ending of the name, not what is stored with the file */
    public static function answerHeaders( $key )
    {
        $mime = eZMimeType::findByURL( $key );
        $name = self::baseName( $key );
        $plain = preg_replace( '/[^A-Za-z0-9._ -]+/', '_', $name );
        $shown = in_array( $mime['name'], self::SHOWN, true );
        return array( 'content-type' => $shown ? $mime['name'] : 'application/octet-stream',
                      'content-disposition' => ( $shown ? 'inline' : 'attachment' ) . '; filename="' . $plain . '"' . ( $plain !== $name ? "; filename*=UTF-8''" . rawurlencode( $name ) : '' ) );
    }

    /** @return bool whether a path has a . or .. part: S3 allows it, but browsers and servers leave such parts out of an address */
    public static function hasDotPart( $key )
    {
        return (bool)array_intersect( explode( '/', (string)$key ), array( '.', '..' ) );
    }

    /**
     * Sends the browser on to the address of a file and ends the request.
     *
     * @throws expMatrixException for a file without an address
     *
     * @param bool $sign false: the plain address, so the bucket alone decides whether the visitor gets the file
     */
    public static function sendTo( expMatrixClient $client, $key, $sign = true )
    {
        if ( self::hasDotPart( $key ) )
            throw new expMatrixException( 'a path with a . or .. part has no address' );
        $url = $sign ? $client->signedUrl( $key, self::linkSeconds(), null, self::answerHeaders( $key ) ) : $client->url( $key );
        header( 'Cache-Control: private, no-store' );
        header( 'Referrer-Policy: no-referrer' );
        header( 'Location: ' . $url, true, 302 );
        eZExecution::cleanExit();
    }

    /** @return string the address of an attribute's file for a page, '' when there is none */
    public static function link( $attribute )
    {
        $key = trim( (string)$attribute->attribute( 'data_text' ) );
        if ( $key === '' )
            return '';
        if ( self::signedLinks() )
        {
            $url = 'expmatrix/download/' . (int)$attribute->attribute( 'id' ) . '/' . (int)$attribute->attribute( 'version' );
            eZURI::transformURI( $url );
            return $url;
        }
        try
        {
            return expMatrixClient::instance()->url( $key );
        }
        catch ( expMatrixException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return '';
        }
    }

    /**
     * What {$value|expmatrix_signed_url} gives. An attribute: the same as link(). A path: a signed address, but only below a
     * folder of expmatrix.ini SignedUrlFolders[], because nobody asks who the visitor is.
     *
     * @param object|null $tpl a page with a signed address is not cached: the address ends
     */
    public static function signedUrlFor( $value, $tpl = null )
    {
        if ( $value instanceof eZContentObjectAttribute )
            return self::link( $value );
        $key = is_scalar( $value ) ? (string)$value : '';
        $listed = false;
        foreach ( (array)expMatrixClient::setting( 'SignedUrlFolders', array() ) as $folder )
        {
            $folder = trim( (string)$folder );
            $listed = $listed || ( substr( $folder, -1 ) === '/' && strlen( $folder ) > 1 && strncmp( $key, $folder, strlen( $folder ) ) === 0 );
        }
        if ( !$listed || expMatrixLock::keyProblem( $key ) !== '' )
        {
            eZDebug::writeWarning( 'expmatrix_signed_url signs paths below a folder of expmatrix.ini SignedUrlFolders[] only', __METHOD__ );
            return '';
        }
        try
        {
            $url = expMatrixClient::instance()->signedUrl( $key, self::linkSeconds(), null, self::answerHeaders( $key ) );
        }
        catch ( RuntimeException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return '';
        }
        if ( $tpl )
            $tpl->setVariable( 'cache_ttl', 0 );
        return $url;
    }

    /** @return int|null the size of a file in the bucket, null when it is not there or S3 does not answer */
    public static function size( $key )
    {
        try
        {
            $file = expMatrixClient::instance()->head( $key );
            return $file === null ? null : $file['size'];
        }
        catch ( RuntimeException $e )
        {
            eZDebug::writeWarning( $e->getMessage(), __METHOD__ );
            return null;
        }
    }

    /** @return bool whether the current user may see every file of the bucket */
    public static function mayReadAll()
    {
        $access = eZUser::currentUser()->hasAccessTo( 'expmatrix', 'read' );
        return $access['accessWord'] === 'yes';
    }

    /**
     * Whether the current user may put a path into content. With signed links the readers of the content can get the
     * file then, so an existing file needs the policy expmatrix/read (administrators have it), unless the object
     * holds the path already or the file is the user's own upload for this draft (issue()).
     *
     * @return bool|null true, false, or null: only with a mark, see store(). That is a path without a file (a new name for the
     *                   own file), and with public links any other file: the bucket guards it now, but not once links are signed
     */
    public static function mayPointTo( $key, $attribute )
    {
        if ( self::mayReadAll() || self::issued( $key, $attribute ) )
            return true;
        $rows = eZDB::instance()->arrayQuery( "SELECT data_text, data_float FROM ezcontentobject_attribute WHERE " . self::typeCondition() . " AND contentobject_id=" . (int)$attribute->attribute( 'contentobject_id' ) );
        foreach ( (array)$rows as $row )
            if ( is_array( $row ) && trim( (string)$row['data_text'] ) === $key && (float)$row['data_float'] >= 0 )
                return true;
        try
        {
            if ( expMatrixClient::instance()->head( $key ) === null )
                return null;
        }
        catch ( RuntimeException $e )
        {
            return false;
        }
        return self::signedLinks() ? false : null;
    }

    /**
     * Puts a path into an attribute, with its size. A path that was not checked, because it names no file yet or because
     * links are public (mayPointTo()), is marked: expmatrix/download never signs an address for it. Three things take
     * the mark away: the rename of the own file to this path (expMatrixRename::run()), another path, and $confirm.
     *
     * @param bool $confirm a user with the policy expmatrix/read has said that the marked file is the right one
     * @param array|null $file the answer of arrived(), when the user's upload was looked at in this request already
     * @return bool false when the user may not, or the user's upload is not what was signed, or S3 does not answer about it
     */
    public static function store( $attribute, $key, $confirm = false, $file = null )
    {
        $issued = self::issued( $key, $attribute );
        if ( $issued && !$file )
            $file = self::arrived( $key, $issued );
        if ( $key !== '' && $key === trim( (string)$attribute->attribute( 'data_text' ) ) )
        {
            if ( $issued && !$file )
            {
                if ( $file === false )          // exchanged after it was looked at; without an answer nothing is known
                    self::mark( $attribute );
                return false;
            }
            if ( self::notConfirmed( $attribute ) ? $confirm && self::mayReadAll() : !$attribute->attribute( 'data_int' ) )
            {
                $size = self::size( $key );
                if ( $size !== null )
                    self::confirm( $attribute, $size );
            }
            return true;
        }
        $may = $key === '' ? true : ( expMatrixLock::keyProblem( $key ) === '' ? self::mayPointTo( $key, $attribute ) : false );
        if ( $may === false || ( $issued && !$file ) )
            return false;
        $attribute->setAttribute( 'data_text', $key );
        if ( $issued )
        {
            self::confirm( $attribute, $file['size'] );
            self::remember( $key, $file['etag'] );
        }
        elseif ( $may === null )
            self::mark( $attribute, self::signedLinks() ? 0 : (int)self::size( $key ) );
        else
            self::confirm( $attribute, $key === '' ? 0 : (int)self::size( $key ) );
        return true;
    }

    /** Marks the path of an attribute as not checked, see store() */
    public static function mark( $attribute, $size = 0 )
    {
        $attribute->setAttribute( 'data_float', (float)self::NOT_CONFIRMED );
        $attribute->setAttribute( 'data_int', (int)min( (int)$size, 2147483647 ) );
    }

    /** Takes the mark away and stores the size: only where the path was checked */
    public static function confirm( $attribute, $size )
    {
        $attribute->setAttribute( 'data_float', (float)0 );
        self::setSize( $attribute, $size );
    }

    /** @return bool whether the path of an attribute was not checked, see store() */
    public static function notConfirmed( $attribute )
    {
        return (float)$attribute->attribute( 'data_float' ) < 0;
    }

    // ---- uploads from the browser to the bucket: what was given out, and how often

    /** Remembers a key this server gave out for one draft */
    public static function issue( $key, $attribute, $size, $type )
    {
        $http = eZHTTPTool::instance();
        $issued = $http->hasSessionVariable( 'expmatrix_issued' ) ? (array)$http->sessionVariable( 'expmatrix_issued' ) : array();
        $issued[$key] = array( $attribute->attribute( 'id' ) . '/' . $attribute->attribute( 'version' ), (int)$size, $type );
        $http->setSessionVariable( 'expmatrix_issued', array_slice( $issued, -50, null, true ) );
    }

    /** @return array|null slot, size, type of a key given out in this session for this very draft */
    public static function issued( $key, $attribute )
    {
        $http = eZHTTPTool::instance();
        $issued = $http->hasSessionVariable( 'expmatrix_issued' ) ? (array)$http->sessionVariable( 'expmatrix_issued' ) : array();
        return isset( $issued[$key] ) && $issued[$key][0] === $attribute->attribute( 'id' ) . '/' . $attribute->attribute( 'version' ) ? $issued[$key] : null;
    }

    /**
     * The signature of an upload can be used again until it ends, so the file is looked at each time the draft is saved, and
     * once more when it is published: it must still be the one that was seen first (its ETag).
     *
     * @return array|false|null the file (head()) when it is what was signed: put there with our mark, size and type; false when it
     *                          is missing or another one; null when S3 gave no answer, so nothing is known
     */
    public static function arrived( $key, array $issued )
    {
        try
        {
            $file = expMatrixClient::instance()->head( $key );
        }
        catch ( RuntimeException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return null;
        }
        return $file !== null && $file['own'] && $file['size'] === $issued[1] && $file['type'] === $issued[2] && ( !isset( $issued[3] ) || $issued[3] === $file['etag'] ) ? $file : false;
    }

    private static function remember( $key, $etag )
    {
        $http = eZHTTPTool::instance();
        $issued = (array)$http->sessionVariable( 'expmatrix_issued' );
        $issued[$key][3] = $etag;
        $http->setSessionVariable( 'expmatrix_issued', $issued );
    }

    /**
     * Counts an upload of the current user. The number is changed only while it is still the one that was read, in a
     * transaction, so uploads at the same time, also on several servers, each count.
     *
     * @return bool false when there were too many in this hour (expmatrix.ini UploadsPerHour, default 60), or it cannot be said
     */
    public static function countUpload()
    {
        $limit = (int)expMatrixClient::setting( 'UploadsPerHour', 60 );
        $db = eZDB::instance();
        $name = "name = 'expmatrix_uploads_" . (int)eZUser::currentUser()->attribute( 'contentobject_id' ) . "'";
        $read = function () use ( $db, $name ) {
            $rows = $db->arrayQuery( "SELECT value FROM ezsite_data WHERE $name" );
            return is_array( $rows ) ? ( $rows ? (string)$rows[0]['value'] : false ) : null;      // false: no row yet
        };
        for ( $try = 0; $try < 40; $try++ )
        {
            $value = $read();
            if ( $value === null )
                return false;
            $hour = (int)floor( time() / 3600 );
            $parts = explode( ':', (string)$value );
            $count = (int)$parts[0] === $hour && isset( $parts[1] ) ? (int)$parts[1] + 1 : 1;
            if ( $count > $limit )
                return false;
            $mine = "$hour:$count:" . bin2hex( random_bytes( 6 ) );
            try
            {
                $db->setErrorHandling( eZDB::ERROR_HANDLING_EXCEPTIONS );
                if ( $value === false )
                {
                    // two first uploads at the same time: the second row is refused (primary key), and that one tries again
                    if ( $db->query( "INSERT INTO ezsite_data ( name, value ) VALUES ( " . substr( $name, 7 ) . ", '$mine' )" ) )
                        return true;
                }
                else
                {
                    $db->begin();
                    // LIKE without a wildcard: Oracle compares no CLOB with =
                    $db->query( "UPDATE ezsite_data SET value = '$mine' WHERE $name AND value LIKE '" . $db->escapeString( $value ) . "'" );
                    $won = $read() === $mine;
                    if ( $db->commit() && $won )
                        return true;
                }
            }
            catch ( Exception $e )
            {
                eZDebug::writeNotice( $e->getMessage(), __METHOD__ );
                if ( $db->transactionCounter() > 0 )        // some drivers have rolled back already
                    $db->rollback();
            }
            finally
            {
                $db->setErrorHandling( eZDB::ERROR_HANDLING_STANDARD );
            }
            usleep( random_int( 1000, 20000 ) );
        }
        return false;
    }

    /** @return bool whether posted forms are protected against other sites */
    public static function formsProtected()
    {
        return class_exists( 'ezxFormToken' ) && ezxFormToken::isEnabled() && in_array( 'ezformtoken', eZExtension::activeExtensions(), true );
    }

    /**
     * data_int holds up to 2 GB only: the exact size is in data_float, data_int stops at its limit. A marked attribute keeps
     * its mark (confirm() takes it away).
     */
    public static function setSize( $attribute, $size )
    {
        if ( self::notConfirmed( $attribute ) )
            return;
        $attribute->setAttribute( 'data_float', (float)$size );
        $attribute->setAttribute( 'data_int', (int)min( (int)$size, 2147483647 ) );
    }
}
