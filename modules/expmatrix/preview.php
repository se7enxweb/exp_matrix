<?php
/**
 * expmatrix/preview/<id>: a picture of the bucket for the file manager, sent through the server. Only for users with the
 * policy expmatrix/read, only pictures by their first bytes, up to PreviewSizeLimit.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 2 ) . '/classes/expmatrixmanager.php';

// Every answer, a refusal too: a cache in front of the site would keep it for the next visitor
header( 'Cache-Control: private, no-store' );
$Module = $Params['Module'];
$key = expMatrixManager::decode( (string)$Params['FileID'] );
if ( $key === null || $key === '' || substr( $key, -1 ) === '/' )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );

$start = '';
$type = '';
try
{
    expMatrixClient::instance()->read( $key, expMatrixManager::previewLimit(), function ( $piece ) use ( &$start, &$type ) {
        if ( $type === '' )
        {
            $start .= $piece;
            if ( strlen( $start ) < 16 )
                return true;
            $type = expMatrixManager::pictureType( $start );
            if ( $type === '' )
                return false;
            if ( ob_get_level() )
                ob_clean();
            header( 'Content-Type: ' . $type );
            header( 'X-Content-Type-Options: nosniff' );
            header( 'Content-Disposition: inline; filename="preview.' . substr( $type, 6 ) . '"' );
            header( "Content-Security-Policy: default-src 'none'; sandbox" );
            header_remove( 'Pragma' );
            header_remove( 'Expires' );
            $piece = $start;
        }
        echo $piece;
        return true;
    } );
}
catch ( RuntimeException $e )
{
    eZDebug::writeNotice( $e->getMessage(), 'expmatrix/preview' );
}
if ( $type === '' )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
eZExecution::cleanExit();
