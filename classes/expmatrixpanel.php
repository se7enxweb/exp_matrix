<?php
/**
 * File containing the expMatrixPanel class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixparts.php';

/** The file manager in the edit form: what the template needs, and the answers of expmatrix/panel. */
class expMatrixPanel
{
    const READS = array( 'list', 'tree', 'file', 'token' );
    const CHANGES = array( 'names', 'upload', 'folder', 'copy', 'rename', 'delete', 'begin', 'part', 'parts', 'end', 'drop' );

    /**
     * What the edit form needs for the panel, or false for a user without the policy expmatrix/read.
     *
     * @return array|false start (the folder it opens), may_upload, may_manage, reason (why nothing can be changed)
     */
    public static function info( $attribute, $path )
    {
        if ( !expMatrixManager::may( 'read' ) )
            return false;
        try
        {
            $manager = new expMatrixManager( expMatrixClient::instance() );
            $reason = $manager->lockReason();
        }
        catch ( expMatrixException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return false;
        }
        return array( 'start' => self::startFolder( $attribute, $path ), 'reason' => $reason, 'link' => self::ownLink( $attribute ), 'signed' => expMatrixFiles::signedLinks(),
                      'may_upload' => $reason === '' && expMatrixManager::may( 'upload' ), 'may_manage' => $reason === '' && expMatrixManager::may( 'manage' ),
                      'max_size' => expMatrixParts::maxSize( $attribute->contentClassAttribute()->attribute( 'data_int1' ) ), 'part_size' => expMatrixParts::partSize() );
    }

    /** @return string where a file goes that is too large for the plain file field; '' for a user the file manager is not there for */
    public static function largerHint( $classMegabytes = 0 )
    {
        $most = expMatrixParts::maxSize( $classMegabytes );
        if ( $most <= expMatrixFiles::maxFormSize( $classMegabytes ) || !expMatrixManager::may( 'read' ) || !expMatrixManager::may( 'upload' ) )
            return '';
        return ezpI18n::tr( 'extension/exp_matrix', 'The file manager in this form takes files up to %size. It needs JavaScript.', null, array( '%size' => expMatrixType::sizeText( $most ) ) );
    }

    /** @return string what the plain file field says about a file that is too large for it */
    public static function tooLarge( $classMegabytes = 0 )
    {
        return trim( ezpI18n::tr( 'extension/exp_matrix', 'The file is too large. The largest size is %size.', null, array( '%size' => expMatrixType::sizeText( expMatrixFiles::maxFormSize( $classMegabytes ) ) ) )
                     . ' ' . self::largerHint( $classMegabytes ) );
    }

    /**
     * The address of the file this content has, for "Copy the link". It never ends: with signed links it is the one of the site,
     * which asks for the right to read the content each time.
     *
     * @return string '' when there is none
     */
    private static function ownLink( $attribute )
    {
        if ( !expMatrixFiles::signedLinks() || expMatrixFiles::notConfirmed( $attribute ) )
            return '';
        $link = expMatrixFiles::link( $attribute );
        return $link === '' ? '' : eZSys::serverURL() . $link;
    }

    /** @return string the folder of the file, else the folder of the content's parent below WritePrefix */
    public static function startFolder( $attribute, $path )
    {
        $slash = strrpos( (string)$path, '/' );
        return $slash !== false ? substr( $path, 0, $slash + 1 ) : expMatrixFiles::uploadFolder( expMatrixType::directoryOf( $attribute ) );
    }

    /** @return array|null what the browser gets, null for an action that is not known or is asked in the wrong way */
    public static function answer( $action, $posted, array $params )
    {
        if ( !in_array( $action, $posted ? self::CHANGES : self::READS, true ) )
            return null;
        try
        {
            $client = expMatrixClient::instance();
            $manager = new expMatrixManager( $client );
            return $posted ? self::change( $manager, $client, $action ) : self::read( $manager, $action, $params );
        }
        catch ( RuntimeException $e )
        {
            $answer = array( 'error' => expMatrixManager::message( $e ) );
            // what may be gone in a moment: the browser asks again after a pause
            if ( $e instanceof expMatrixException && preg_match( '/\(HTTP (5\d\d|429)\)|cannot be reached/', $e->getMessage() ) )
                $answer['again'] = true;
            // somebody was faster: the browser asks for a free name
            if ( expMatrixFiles::isTaken( $e ) )
                $answer = array( 'error' => $e instanceof expMatrixException ? ezpI18n::tr( 'extension/exp_matrix', 'There is a file of this name already. It is not overwritten.' ) : $e->getMessage(), 'taken' => true );
            return $answer;
        }
    }

    private static function read( expMatrixManager $manager, $action, array $params )
    {
        // a page that is open for long: the token of the session that is running now
        if ( $action === 'token' )
            return array( 'token' => class_exists( 'ezxFormToken' ) ? (string)ezxFormToken::getToken() : '' );
        $folder = expMatrixManager::decode( isset( $params['Folder'] ) ? (string)$params['Folder'] : '' );
        $search = expMatrixManager::decode( isset( $params['Search'] ) ? (string)$params['Search'] : '' );
        $next = expMatrixManager::decode( isset( $params['Next'] ) ? (string)$params['Next'] : '' );
        $key = expMatrixManager::decode( isset( $params['File'] ) ? (string)$params['File'] : '' );
        if ( $folder === null || $search === null || $next === null || $key === null || !self::isFolder( $folder ) )
            return null;
        if ( $action === 'file' )
            return $key === '' || substr( $key, -1 ) === '/' ? null : self::file( $manager, $key );
        if ( $action === 'tree' )
            return $folder === '' ? null : $manager->tree( $folder, $next );

        $list = $search !== '' ? $manager->search( $folder, mb_substr( $search, 0, 100, 'UTF-8' ), $next ) : $manager->folder( $folder, $next );
        $files = array();
        $locale = eZLocale::instance();
        foreach ( $list['files'] as $file )
            $files[] = array( 'name' => $file['name'], 'key' => $folder . $file['name'], 'id' => $file['id'], 'size' => self::size( $file['size'] ), 'type' => $file['type'],
                              'modified' => $file['modified'] ? $locale->formatShortDateTime( $file['modified'] ) : '' );
        $folders = array();
        foreach ( isset( $list['folders'] ) ? $list['folders'] : array() as $row )
            $folders[] = array( 'name' => $row['name'], 'key' => $folder . $row['name'] . '/' );
        // with public links each file has an address that never ends
        if ( !expMatrixFiles::signedLinks() )
            foreach ( $files as $i => $file )
                $files[$i]['link'] = expMatrixFiles::hasDotPart( $file['key'] ) ? '' : expMatrixClient::instance()->url( $file['key'] );
        return array( 'folder' => $folder, 'files' => $files, 'folders' => $folders, 'looked' => isset( $list['looked'] ) ? $list['looked'] : 0,
                      'next' => $list['next'] === '' ? '' : expMatrixManager::encode( $list['next'] ), 'write_reason' => $manager->writeReason( $folder . 'x' ) );
    }

    private static function file( expMatrixManager $manager, $key )
    {
        $file = $manager->file( $key );
        if ( $file === null )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'There is no such file any more.' ) );
        return array( 'key' => $key, 'size' => self::size( $file['size'] ), 'preview' => $file['preview'], 'write_reason' => $file['write_reason'], 'delete_reason' => $file['delete_reason'],
                      'known' => $file['usage']['known'], 'count' => $file['usage']['count'], 'hidden' => $file['usage']['hidden'], 'may_edit' => $file['usage']['may_edit'],
                      'objects' => array_column( $file['usage']['objects'], 'name' ) );
    }

    /** @return array the ticket of an upload in parts as the browser sent it back; expMatrixParts asks for its proof */
    private static function ticket( $text )
    {
        return array( 'key' => $text( 'key' ), 'upload' => $text( 'upload' ), 'size' => (int)$text( 'size' ), 'part' => (int)$text( 'part' ), 'time' => (int)$text( 'time' ), 'proof' => $text( 'proof' ) );
    }

    /** @return int the limit in MB of the class attribute the form names, 0 for none */
    private static function classLimit( $text )
    {
        $attribute = eZContentClassAttribute::fetch( (int)$text( 'ClassAttribute' ) );
        return $attribute && in_array( $attribute->attribute( 'data_type_string' ), expMatrixFiles::TYPES, true ) ? (int)$attribute->attribute( 'data_int1' ) : 0;
    }

    private static function change( expMatrixManager $manager, expMatrixClient $client, $action )
    {
        $http = eZHTTPTool::instance();
        $text = function ( $name ) use ( $http ) {
            $value = $http->hasPostVariable( $name ) ? $http->postVariable( $name ) : '';
            return is_string( $value ) ? $value : '';
        };
        $folder = $text( 'folder' );
        $key = $text( 'key' );
        switch ( $action )
        {
            case 'part':
                return expMatrixParts::part( $manager, $client, self::ticket( $text ), (int)$text( 'number' ), eZHTTPFile::canFetch( 'PartFile' ) ? eZHTTPFile::fetch( 'PartFile' ) : null );
            case 'parts':
                return expMatrixParts::there( $manager, $client, self::ticket( $text ) );
            case 'end':
                return expMatrixParts::end( $manager, $client, self::ticket( $text ) );
            case 'drop':
                return expMatrixParts::drop( $manager, $client, self::ticket( $text ) );
        }
        if ( in_array( $action, array( 'upload', 'folder', 'names', 'begin' ), true ) )
        {
            if ( !self::isFolder( $folder ) )
                return null;
            if ( $action === 'folder' )
                return array( 'key' => $manager->newFolder( $folder, $text( 'name' ) ) );
            if ( $action === 'names' )
            {
                $names = json_decode( $text( 'names' ), true );
                return is_array( $names ) && count( $names ) <= 200 && $names === array_filter( $names, 'is_string' ) ? array( 'names' => $manager->freeNames( $folder, array_values( $names ) ) ) : null;
            }
            if ( $action === 'begin' )
                return expMatrixParts::begin( $manager, $client, $folder, $text( 'name' ), (int)$text( 'size' ), self::classLimit( $text ) );
            $file = eZHTTPFile::canFetch( 'UploadFile' ) ? eZHTTPFile::fetch( 'UploadFile' ) : null;
            if ( !is_object( $file ) )
                throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'No file arrived. Choose a file, and mind the size limit.' ) );
            return array( 'key' => $manager->upload( $folder, $file, self::classLimit( $text ), $text( 'name' ), $text( 'again' ) === '1' ) );
        }
        if ( $key === '' || substr( $key, -1 ) === '/' )
            return null;
        if ( $action === 'copy' )
            return array( 'key' => $manager->copyTo( $key, $text( 'new' ) ) );
        if ( $action === 'rename' )
            return $manager->rename( $key, $text( 'new' ), $text( 'repoint' ) === '1' );
        return array( 'deleted' => $manager->delete( $key, $text( 'used' ) === '1' ) );
    }

    private static function isFolder( $folder )
    {
        return $folder === '' || ( substr( $folder, -1 ) === '/' && $folder[0] !== '/' && !expMatrixFiles::hasDotPart( $folder ) );
    }

    private static function size( $bytes )
    {
        foreach ( array( 'GB' => 1073741824, 'MB' => 1048576, 'KB' => 1024 ) as $unit => $size )
            if ( $bytes >= $size )
                return eZLocale::instance()->formatNumber( round( $bytes / $size, 2 ) ) . ' ' . $unit;
        return (int)$bytes . ' B';
    }
}
