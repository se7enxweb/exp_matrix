<?php
/**
 * expmatrix/open/<id>: sends a user with the policy expmatrix/read on to a signed address of a file of the bucket.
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
try
{
    expMatrixFiles::sendTo( expMatrixClient::instance(), $key );
}
catch ( RuntimeException $e )
{
    eZDebug::writeError( $e->getMessage(), 'expmatrix/open' );
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
}
