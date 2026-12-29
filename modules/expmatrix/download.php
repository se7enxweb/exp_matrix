<?php
/**
 * expmatrix/download/<attribute id>/<version>: sends a reader of the content on to a signed address of the file.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 2 ) . '/classes/expmatrixfiles.php';

// Every answer, a refusal too: a cache in front of the site would keep it for the next visitor
header( 'Cache-Control: private, no-store' );
$Module = $Params['Module'];
$version = (int)$Params['Version'];
$attribute = $version > 0 ? eZContentObjectAttribute::fetch( (int)$Params['AttributeID'], $version ) : null;
if ( !$attribute || !in_array( $attribute->attribute( 'data_type_string' ), expMatrixFiles::TYPES, true ) || trim( (string)$attribute->attribute( 'data_text' ) ) === '' )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );

$object = $attribute->attribute( 'object' );
if ( !$object || $object->attribute( 'status' ) == eZContentObject::STATUS_ARCHIVED )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
// With public links the bucket decides who gets a file, so nothing is signed. With signed links a path that was not checked
// when it was entered (expMatrixFiles::store()) is not given out
$sign = expMatrixFiles::signedLinks();
if ( $sign && expMatrixFiles::notConfirmed( $attribute ) )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
// The rules of content/download, with its filter for extensions
$denied = \Exponential\View\Kernel\Content\Download::access( $object, $attribute, $version, (int)$object->attribute( 'current_version' ) );
if ( $denied !== null )
    return $Module->handleError( $denied, 'kernel' );

try
{
    expMatrixFiles::sendTo( expMatrixClient::instance(), trim( $attribute->attribute( 'data_text' ) ), $sign );
}
catch ( RuntimeException $e )
{
    eZDebug::writeError( $e->getMessage(), 'expmatrix/download' );
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
}
