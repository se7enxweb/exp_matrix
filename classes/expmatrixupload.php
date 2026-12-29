<?php
/**
 * File containing the expMatrixUpload class.
 *
 * @copyright Copyright (C) 1999 - 2015 Brookins Consulting. All rights reserved.
 * @copyright Copyright (C) 2013 - 2015 Think Creative. All rights reserved.
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixfiles.php';

/** Uploads local files and files of other sites to the bucket and stores their path in content. */
class expMatrixUpload
{
    /** Owner of new objects */
    public static $creatorID = 14;

    /**
     * @param string $file local file
     * @param string $key path in the bucket, must be free
     * @param int|false $nodeID node whose attribute gets the path
     * @param bool $remove delete the local file when all is done
     * @param bool $create make a new object for the file
     * @return string what went wrong, '' when all is done
     */
    public static function upload( $file, $key, $nodeID = false, $remove = false, $create = false )
    {
        if ( !expMatrixFiles::nameAllowed( expMatrixFiles::baseName( $key ) ) )
            return 'files of this type are not accepted';
        try
        {
            $mime = eZMimeType::findByURL( $key );
            $stored = expMatrixClient::instance()->put( $file, $key, $mime['name'] );
        }
        catch ( RuntimeException $e )
        {
            return $e->getMessage();        // the local file stays
        }
        $done = true;
        if ( $nodeID )
            $done = self::storeInNode( $key, $nodeID, $stored['size'] );
        elseif ( $create )
            $done = self::storeInNewObject( $key, $stored['size'] );
        if ( !$done )
            return 'uploaded, but the content could not be stored (see error.log)';
        if ( $remove )
            unlink( $file );
        return '';
    }

    private static function storeInNode( $key, $nodeID, $size )
    {
        $node = eZContentObjectTreeNode::fetch( (int)$nodeID );
        $object = $node ? $node->object() : null;
        $identifier = $object ? key( expMatrixFiles::matrixAttributes( $object->dataMap() ) ) : null;
        if ( $identifier === null )
        {
            eZDebug::writeError( "Node $nodeID has no content with a file attribute", __METHOD__ );
            return false;
        }
        return eZContentFunctions::updateAndPublishObject( $object, array( 'attributes' => array( $identifier => $key ) ) )
            && self::storeSize( $object->attribute( 'id' ), $identifier, $key, $size );
    }

    private static function storeInNewObject( $key, $size )
    {
        $class = eZContentClass::fetchByIdentifier( (string)expMatrixClient::setting( 'ClassIdentifier', '' ) );
        $identifier = $class ? key( expMatrixFiles::matrixAttributes( $class->dataMap() ) ) : null;
        if ( $identifier === null )
        {
            eZDebug::writeError( 'expmatrix.ini [MatrixSettings] ClassIdentifier is not a class with a file attribute', __METHOD__ );
            return false;
        }
        $object = eZContentFunctions::createAndPublishObject( array(
            'creator_id' => self::$creatorID, 'class_identifier' => $class->attribute( 'identifier' ), 'parent_node_id' => (int)expMatrixClient::setting( 'ParentNodeID', 2 ),
            'attributes' => array( expMatrixClient::setting( 'TitleAttributeIdentifier', 'title' ) => expMatrixFiles::baseName( $key ), $identifier => $key ) ) );
        return $object && self::storeSize( $object->attribute( 'id' ), $identifier, $key, $size );
    }

    /** @return bool false when the content did not take the path: a limited user is signed in, expMatrixCommandLine::trusted() */
    private static function storeSize( $objectID, $identifier, $key, $size )
    {
        $object = eZContentObject::fetch( $objectID, true );
        $map = $object ? $object->dataMap() : array();
        if ( !isset( $map[$identifier] ) || trim( (string)$map[$identifier]->attribute( 'data_text' ) ) !== $key )
        {
            eZDebug::writeError( "Object $objectID did not take the path: the user who is signed in may not link to it", __METHOD__ );
            return false;
        }
        expMatrixFiles::confirm( $map[$identifier], $size );
        $map[$identifier]->store();
        eZContentCacheManager::clearContentCacheIfNeeded( $objectID );
        return true;
    }

    /**
     * Downloads a file of another site into a new file in $storagedir.
     *
     * @return string|false the path of the local file
     */
    public static function downloadFile( $url, $storagedir )
    {
        $directory = rtrim( $storagedir === '' ? eZSys::varDirectory() . '/tmp' : $storagedir, '/' );
        if ( !is_dir( $directory ) && !eZDir::mkdir( $directory, false, true ) )
            return false;
        $path = $directory . '/' . bin2hex( random_bytes( 6 ) ) . '-' . expMatrixFiles::cleanName( rawurldecode( (string)parse_url( $url, PHP_URL_PATH ) ) );
        $file = fopen( $path, 'xb' );
        if ( !$file )
            return false;
        $curl = curl_init( $url );
        curl_setopt_array( $curl, array( CURLOPT_FILE => $file, CURLOPT_FAILONERROR => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
                                         CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                                         CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 60 ) );
        $done = curl_exec( $curl );
        $error = curl_error( $curl );
        unset( $curl );
        fclose( $file );
        if ( !$done )
        {
            unlink( $path );
            eZDebug::writeError( "$url: $error", __METHOD__ );
            return false;
        }
        return $path;
    }
}
