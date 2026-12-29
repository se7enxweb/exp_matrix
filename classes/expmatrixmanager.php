<?php
/**
 * File containing the expMatrixManager class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixrename.php';

/**
 * What the file manager (expmatrix/files and expmatrix/file) shows and does. Changes go through expMatrixClient, so
 * the write lock decides; this class asks it beforehand, to offer only what will work.
 */
class expMatrixManager
{
    const PICTURES = array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif' );

    /** Pages of 1000 names a search looks at before it stops and offers to go on */
    const SEARCH_PAGES = 5;

    private $client;

    public function __construct( expMatrixClient $client )
    {
        $this->client = $client;
    }

    // ---- names in addresses

    /** @return string a key as one part of an address */
    public static function encode( $key )
    {
        return rtrim( strtr( base64_encode( (string)$key ), '+/', '-_' ), '=' );
    }

    /** @return string|null */
    public static function decode( $id )
    {
        $key = is_string( $id ) && preg_match( '/^[A-Za-z0-9_-]*\z/', $id ) ? base64_decode( strtr( $id, '-_', '+/' ), true ) : false;
        return $key === false || !preg_match( '//u', $key ) || strlen( $key ) > 1024 || strpos( $key, "\0" ) !== false ? null : $key;
    }

    // ---- who may

    /** @param string $function read, upload or manage */
    public static function may( $function )
    {
        $access = eZUser::currentUser()->hasAccessTo( 'expmatrix', $function );
        return $access['accessWord'] === 'yes';
    }

    /** @return string why nothing can be changed at all, or '' */
    public function lockReason()
    {
        if ( !expMatrixFiles::formsProtected() )
            return ezpI18n::tr( 'extension/exp_matrix', 'Files can be changed only while the extension ezformtoken is active. It protects forms against other sites.' );
        $lock = $this->client->lock();
        if ( $lock->mode() === expMatrixLock::DISABLED )
            return ezpI18n::tr( 'extension/exp_matrix', 'Writing to the bucket is switched off (expmatrix.ini, WriteAccess).' );
        return '';
    }

    /** @return string why $key cannot be written to, or '' */
    public function writeReason( $key, $folder = false )
    {
        $reason = $this->lockReason();
        if ( $reason !== '' )
            return $reason;
        try
        {
            $this->client->lock()->assertWritable( $key, $folder );
            return '';
        }
        catch ( expMatrixLockedException $e )
        {
            return $this->client->lock()->mode() === expMatrixLock::PREFIX
                ? ezpI18n::tr( 'extension/exp_matrix', 'Only files in the folder %folder can be changed (expmatrix.ini, WritePrefix).', null, array( '%folder' => expMatrixClient::setting( 'WritePrefix' ) ) )
                : ezpI18n::tr( 'extension/exp_matrix', 'This path cannot be used.' );
        }
    }

    // ---- showing

    /** @return array files, folders, next of one folder ('' is the bucket) */
    public function folder( $folder, $next = '' )
    {
        $list = $this->client->listFiles( $folder, self::perPage(), $next, true );
        $files = array_filter( $list['files'], function ( $file ) use ( $folder ) { return $file['key'] !== $folder; } );
        $folders = array();
        foreach ( $list['folders'] as $key )
            $folders[] = array( 'name' => substr( $key, strlen( $folder ), -1 ), 'id' => self::encode( $key ) );
        return array( 'files' => $this->rows( $files, $folder ), 'folders' => $folders, 'next' => $list['next'] );
    }

    /** @return array files (in and below $folder) whose path below it contains $words, looked (how many were looked at), next */
    public function search( $folder, $words, $next = '' )
    {
        $found = array();
        $looked = 0;
        for ( $page = 0; $page < self::SEARCH_PAGES && count( $found ) < self::perPage(); $page++ )
        {
            $list = $this->client->listFiles( $folder, 1000, $next );
            $next = $list['next'];
            foreach ( $list['files'] as $file )
            {
                $looked++;
                if ( substr( $file['key'], -1 ) !== '/' && mb_stripos( substr( $file['key'], strlen( $folder ) ), $words, 0, 'UTF-8' ) !== false )
                    $found[] = $file;
            }
            if ( $next === '' )
                break;
        }
        return array( 'files' => $this->rows( $found, $folder ), 'looked' => $looked, 'next' => $next );
    }

    /** @return array keys of the files in and below a folder, without the entries of folders; next */
    public function tree( $folder, $next = '' )
    {
        $list = $this->client->listFiles( $folder, 1000, $next );
        $keys = array_values( array_filter( array_column( $list['files'], 'key' ), function ( $key ) { return substr( $key, -1 ) !== '/'; } ) );
        return array( 'keys' => $keys, 'next' => $list['next'] === '' ? '' : self::encode( $list['next'] ) );
    }

    private function rows( array $files, $folder )
    {
        // a name with a . or .. part has no address that can be asked for: not known
        $public = array_fill_keys( array_column( $files, 'key' ), null );
        $askable = array_filter( array_column( $files, 'key' ), function ( $key ) { return !expMatrixFiles::hasDotPart( $key ); } );
        foreach ( array_chunk( $askable, expMatrixClient::MAX_PUBLIC_KEYS ) as $keys )
            $public = array_replace( $public, $this->client->publicState( $keys ) );
        $rows = array();
        foreach ( $files as $file )
            $rows[] = array( 'name' => substr( $file['key'], strlen( $folder ) ), 'id' => self::encode( $file['key'] ), 'size' => $file['size'],
                             'type' => self::mimeType( $file['key'] ), 'modified' => (int)strtotime( $file['modified'] ), 'public' => self::publicWord( $public[$file['key']] ) );
        return $rows;
    }

    /** @return string yes, no or unknown (for templates) */
    private static function publicWord( $state )
    {
        return $state === null ? 'unknown' : ( $state ? 'yes' : 'no' );
    }

    /** @return array|null everything about one file */
    public function file( $key )
    {
        $file = $this->client->head( $key );
        if ( $file === null )
            return null;
        $public = $this->client->publicState( array( $key ) );
        $usage = self::usage( $key );
        $reason = $this->writeReason( $key );
        return array( 'key' => $key, 'name' => expMatrixFiles::baseName( $key ), 'id' => self::encode( $key ), 'size' => $file['size'], 'type' => $file['type'], 'modified' => $file['modified'],
                      'public' => self::publicWord( $public[$key] ), 'own' => $file['own'], 'usage' => $usage, 'preview' => $this->preview( $key, $file['size'] ),
                      'write_reason' => $reason,
                      'delete_reason' => $reason !== '' ? $reason : ( $file['own'] ? '' : ezpI18n::tr( 'extension/exp_matrix', 'This file was not put there by this extension, so it is not deleted here.' ) ) );
    }

    /** @return string yes, large, or no: whether expmatrix/preview has a picture. A file can have the name of a picture and be none */
    private function preview( $key, $size )
    {
        if ( !in_array( self::mimeType( $key ), self::PICTURES, true ) )
            return 'no';
        if ( $size > self::previewLimit() )
            return 'large';
        $start = '';
        try
        {
            $this->client->read( $key, self::previewLimit(), function ( $piece ) use ( &$start ) {
                $start .= $piece;
                return strlen( $start ) < 16;
            } );
        }
        catch ( RuntimeException $e )
        {
            // stopped after the first bytes, or not read at all: $start tells
        }
        return self::pictureType( $start ) !== '' ? 'yes' : 'no';
    }

    /** @return int bytes; expmatrix.ini PreviewSizeLimit in KB */
    public static function previewLimit()
    {
        return 1024 * max( 1, min( 51200, (int)expMatrixClient::setting( 'PreviewSizeLimit', 5120 ) ) );
    }

    /** @return string the type of a picture by its first bytes (16 are enough), '' for everything else */
    public static function pictureType( $bytes )
    {
        if ( strncmp( $bytes, "\xFF\xD8\xFF", 3 ) === 0 )
            return 'image/jpeg';
        if ( strncmp( $bytes, "\x89PNG\r\n\x1A\n", 8 ) === 0 )
            return 'image/png';
        if ( in_array( substr( $bytes, 0, 6 ), array( 'GIF87a', 'GIF89a' ), true ) )
            return 'image/gif';
        if ( substr( $bytes, 0, 4 ) === 'RIFF' && substr( $bytes, 8, 4 ) === 'WEBP' )
            return 'image/webp';
        if ( in_array( substr( $bytes, 4, 8 ), array( 'ftypavif', 'ftypavis' ), true ) )
            return 'image/avif';
        return '';
    }

    /**
     * Content that holds the path, one entry for each object.
     *
     * @return array objects (id, name, url_alias, current, may_edit), hidden (objects this user may not read), known
     */
    public static function usage( $key )
    {
        $rows = expMatrixRename::usage( $key );
        $ids = array();
        foreach ( (array)$rows as $row )
            $ids[$row['contentobject_id']][] = (int)$row['version'];
        $usage = array( 'objects' => array(), 'hidden' => 0, 'known' => $rows !== null, 'may_edit' => true );
        foreach ( $ids as $id => $versions )
        {
            $object = eZContentObject::fetch( $id );
            if ( !$object || !$object->attribute( 'can_edit' ) )
                $usage['may_edit'] = false;
            if ( !$object || !$object->attribute( 'can_read' ) )
            {
                $usage['hidden']++;
                continue;
            }
            $node = $object->attribute( 'main_node' );
            $usage['objects'][] = array( 'id' => (int)$id, 'name' => $object->attribute( 'name' ), 'url_alias' => $node ? $node->attribute( 'url_alias' ) : '',
                                         'current' => in_array( (int)$object->attribute( 'current_version' ), $versions, true ) );
        }
        $usage['count'] = count( $usage['objects'] ) + $usage['hidden'];
        return $usage;
    }

    // ---- changing; each returns the key it made (or true), and throws a RuntimeException whose message is for the user

    /**
     * @param eZHTTPFile $file
     * @param int $classMegabytes the limit of a class attribute, 0 for none
     * @param string $name another name than the one the file has
     * @param bool $again it was tried before: a file with the very same content that is there already is the one that is meant
     */
    public function upload( $folder, $file, $classMegabytes = 0, $name = '', $again = false )
    {
        self::assertMay( 'upload' );
        clearstatcache( true, $file->attribute( 'filename' ) );        // a long-running PHP process may remember the size of an earlier file of this name
        $key = $folder . expMatrixFiles::cleanName( $name !== '' ? $name : $file->attribute( 'original_filename' ) );
        $this->assertWritable( $key );
        self::assertName( $key );
        if ( $file->attribute( 'filesize' ) > expMatrixFiles::maxFormSize( $classMegabytes ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'The file is too large.' ) );
        if ( $again )
        {
            $there = $this->client->head( $key );
            if ( $there !== null && $there['own'] && $there['size'] === (int)filesize( $file->attribute( 'filename' ) ) && trim( $there['etag'], '"' ) === md5_file( $file->attribute( 'filename' ) ) )
                return $key;
        }
        $this->assertFree( $key );
        $this->client->put( $file->attribute( 'filename' ), $key, expMatrixFiles::storedType( $key ) );
        self::audit( 'upload', $key );
        return $key;
    }

    /**
     * Looks at the names of files that are to be uploaded into one folder, with one question to the bucket for all of them.
     *
     * A name that content holds counts as taken, also when its file is gone: readers of that content would get the new file.
     *
     * @return array for each name: name (as it would be stored), taken, free (a name nobody has), or error; with
     *         UniqueFolder=enabled also folder (a random one below $folder, where every name is free)
     */
    public function freeNames( $folder, array $names )
    {
        self::assertMay( 'upload' );
        $this->assertWritable( $folder . 'x' );
        $unique = expMatrixFiles::uniqueFolder();
        $held = $unique ? array() : expMatrixFiles::inContent( $folder );
        $taken = array();
        $next = '';
        for ( $page = 0; $page < 20 && !$unique; $page++ )
        {
            $list = $this->client->listFiles( $folder, 1000, $next, true );
            foreach ( $list['files'] as $file )
                $taken[(string)substr( $file['key'], strlen( $folder ) )] = true;
            foreach ( $list['folders'] as $key )
                $taken[substr( $key, strlen( $folder ), -1 )] = true;
            if ( ( $next = $list['next'] ) === '' )
                break;
        }
        $isTaken = function ( $name ) use ( $folder, $taken, $next, $held ) {
            return isset( $taken[$name] ) || isset( $held[$folder . $name] ) || ( $next !== '' && $this->client->head( $folder . $name ) !== null );    // a very large folder
        };
        $rows = array();
        foreach ( $names as $given )
        {
            $name = expMatrixFiles::cleanName( $given );
            $reason = expMatrixFiles::nameAllowed( $given ) ? $this->writeReason( $folder . $name ) : ezpI18n::tr( 'extension/exp_matrix', 'Files of this type are not accepted.' );
            if ( $reason !== '' )
            {
                $rows[] = array( 'error' => $reason );
                continue;
            }
            if ( $unique )
            {
                $rows[] = array( 'name' => $name, 'taken' => false, 'free' => $name, 'folder' => $folder . expMatrixFiles::randomFolder() );
                continue;
            }
            for ( $i = 0; $isTaken( $free = expMatrixFiles::numbered( $name, $i ) ); $i++ );
            $rows[] = array( 'name' => $name, 'taken' => $free !== $name, 'free' => $free );
        }
        return $rows;
    }

    public function newFolder( $folder, $name )
    {
        self::assertMay( 'upload' );
        if ( trim( (string)$name ) === '' )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'Enter a name for the folder.' ) );
        $key = $folder . expMatrixFiles::cleanName( $name ) . '/';
        $this->assertWritable( $key, true );
        $this->assertFree( $key );
        $this->client->createFolder( $key );
        self::audit( 'new-folder', $key );
        return $key;
    }

    /** Copies a file to a free path. Both paths are inside of WritePrefix; the client checks the copy */
    public function copyTo( $old, $new )
    {
        self::assertMay( 'upload' );
        $new = trim( (string)$new );
        if ( $new === $old )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'This is the name the file has already.' ) );
        $this->assertWritable( $old );
        $this->assertWritable( $new );
        self::assertName( $new );
        $this->assertFree( $new );
        $this->assertCopyable( $old );
        $this->client->copy( $old, $new );
        self::audit( 'copy', $old, $new );
        return $new;
    }

    /** @return array key, content (attributes that point to the new path now), old (what became of the old file) */
    public function rename( $old, $new, $repoint )
    {
        self::assertMay( 'manage' );
        $new = trim( (string)$new );
        if ( $new === $old )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'This is the name the file has already.' ) );
        $this->assertWritable( $old );
        $this->assertWritable( $new );
        self::assertName( $new );
        $usage = self::usage( $old );
        if ( $repoint && !$usage['known'] )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'The content could not be asked.' ) );
        if ( $repoint && $usage['count'] && !$usage['may_edit'] )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'You may not edit all content that uses this file, so its links cannot be changed.' ) );
        $this->assertFree( $new );
        $this->assertCopyable( $old );
        $copy = $this->client->copy( $old, $new );
        self::audit( 'rename', $old, $new );
        $changed = $repoint ? expMatrixRename::repoint( $old, $new, $copy['size'] ) : 0;
        $deleted = false;
        if ( expMatrixRename::references( $old ) === 0 )
        {
            try
            {
                $deleted = $this->client->delete( $old );
            }
            catch ( RuntimeException $e )       // not of this extension, or S3 did not delete it: the old file stays
            {
                eZDebug::writeNotice( $e->getMessage(), __METHOD__ );
            }
        }
        return array( 'key' => $new, 'content' => $changed, 'deleted' => $deleted );
    }

    /** @param bool $used the user has confirmed that content uses the file */
    public function delete( $key, $used )
    {
        self::assertMay( 'manage' );
        $this->assertWritable( $key );
        $usage = self::usage( $key );
        if ( !$usage['known'] || ( $usage['count'] && !$used ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'Content uses this file. Confirm that it is to be deleted all the same.' ) );
        if ( !$this->client->delete( $key ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'There is no such file any more.' ) );
        self::audit( 'delete', $key );
        return true;
    }

    private static function assertMay( $function )
    {
        if ( !self::may( $function ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'You do not have the right to do this.' ) );
    }

    private function assertWritable( $key, $folder = false )
    {
        $reason = $this->writeReason( $key, $folder );
        if ( $reason !== '' )
            throw new RuntimeException( $reason );
    }

    private static function assertName( $key )
    {
        if ( !expMatrixFiles::nameAllowed( expMatrixFiles::baseName( $key ) ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'Files of this type are not accepted.' ) );
    }

    /** Content can hold the path of a file that is gone. Its readers would get the new file */
    public static function assertNotHeld( $key )
    {
        if ( isset( expMatrixFiles::inContent( $key )[$key] ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'Content still has a file of this name. Choose another name.' ), expMatrixFiles::TAKEN );
    }

    /** For everything that makes a file: upload, copy, rename and move. The path a file has now is not asked about */
    private function assertFree( $key )
    {
        if ( $this->client->head( $key ) !== null )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'There is a file of this name already. It is not overwritten.' ), expMatrixFiles::TAKEN );
        self::assertNotHeld( $key );
    }

    /** S3 copies 5 GB at once, and a rename is a copy. Such a file comes from another program: uploads here end at 5 GB */
    private function assertCopyable( $key )
    {
        $file = $this->client->head( $key );
        if ( $file !== null && $file['size'] > expMatrixClient::MAX_PUT )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'This file is larger than 5 GB. The storage service copies at most 5 GB at once, so the file cannot be renamed, moved or copied here. The program that put it into the bucket can upload it again under the new name.' ) );
    }

    /** What the next page says about a change that was carried out: uploaded, deleted, folder, renamed or copied, and the name */
    public static function remember( $what, $name )
    {
        eZHTTPTool::instance()->setSessionVariable( 'expmatrix_message', array( $what, $name ) );
    }

    /** @return array what, name; both '' when nothing was changed. It is said once */
    public static function remembered()
    {
        $http = eZHTTPTool::instance();
        $said = $http->hasSessionVariable( 'expmatrix_message' ) ? $http->sessionVariable( 'expmatrix_message' ) : null;
        if ( $said !== null )
            $http->removeSessionVariable( 'expmatrix_message' );
        return is_array( $said ) && count( $said ) === 2 ? array( 'what' => (string)$said[0], 'name' => (string)$said[1] ) : array( 'what' => '', 'name' => '' );
    }

    /** The right, the path and the ending for a new file, also while its parts are under way */
    public function assertUpload( $key )
    {
        self::assertMay( 'upload' );
        $this->assertWritable( $key );
        self::assertName( $key );
    }

    public static function audit( $action, $key, $new = '' )
    {
        eZAudit::writeAudit( 'exp_matrix', array( 'action' => $action, 'file' => $key ) + ( $new !== '' ? array( 'new file' => $new ) : array() ) );
    }

    // ---- helpers

    /** @return string a message for the page. What S3 or the connection says can hold the name of the bucket: that goes to the log */
    public static function message( RuntimeException $e )
    {
        if ( !$e instanceof expMatrixException && !$e instanceof expMatrixLockedException )
            return $e->getMessage();
        eZDebug::writeError( $e->getMessage(), 'Exponential Matrix' );
        if ( $e instanceof expMatrixLockedException )
            return ezpI18n::tr( 'extension/exp_matrix', 'This path cannot be used.' );
        return ezpI18n::tr( 'extension/exp_matrix', 'The bucket did not answer as expected. The reason is in error.log.' );
    }

    /** @return int */
    public static function perPage()
    {
        return max( 10, min( expMatrixClient::MAX_PUBLIC_KEYS, (int)expMatrixClient::setting( 'FilesPerPage', 50 ) ) );
    }

    public static function mimeType( $key )
    {
        $mime = eZMimeType::findByURL( $key );
        return (string)$mime['name'];
    }

    /** @return array the folders above and with $folder: name, id */
    public static function crumbs( $folder )
    {
        $crumbs = array();
        $path = '';
        foreach ( array_filter( explode( '/', (string)$folder ), 'strlen' ) as $part )
        {
            $path .= $part . '/';
            $crumbs[] = array( 'name' => $part, 'id' => self::encode( $path ) );
        }
        return $crumbs;
    }
}
