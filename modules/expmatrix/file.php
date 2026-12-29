<?php
/**
 * expmatrix/file/<id>: one file of the bucket, with the content that uses it, rename and delete.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 2 ) . '/classes/expmatrixmanager.php';

// Every answer, a refusal too: a cache in front of the site would keep it for the next visitor
header( 'Cache-Control: private, no-store' );
/** @var eZModule $Module */
$Module = $Params['Module'];
$http = eZHTTPTool::instance();
$key = expMatrixManager::decode( (string)$Params['FileID'] );
if ( $key === null || $key === '' || substr( $key, -1 ) === '/' )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
$slash = strrpos( $key, '/' );
$folder = $slash === false ? '' : substr( $key, 0, $slash + 1 );

$errors = array();
$file = null;
$newName = $key;
try
{
    $manager = new expMatrixManager( expMatrixClient::instance() );
    if ( $Module->isCurrentAction( 'Rename' ) )
    {
        $newName = (string)$http->postVariable( 'NewName', '' );
        $done = $manager->rename( $key, $newName, $http->hasPostVariable( 'Repoint' ) );
        expMatrixManager::remember( $done['deleted'] ? 'renamed' : 'copied', expMatrixFiles::baseName( $done['key'] ) );
        return $Module->redirectTo( '/expmatrix/file/' . expMatrixManager::encode( $done['key'] ) );
    }
    if ( $Module->isCurrentAction( 'Delete' ) )
    {
        $manager->delete( $key, $http->hasPostVariable( 'DeleteUsed' ) );
        expMatrixManager::remember( 'deleted', expMatrixFiles::baseName( $key ) );
        return $Module->redirectTo( '/expmatrix/files' . ( $folder !== '' ? '/(folder)/' . expMatrixManager::encode( $folder ) : '' ) );
    }
}
catch ( RuntimeException $e )
{
    $errors[] = expMatrixManager::message( $e );
}
try
{
    $file = isset( $manager ) ? $manager->file( $key ) : null;
}
catch ( RuntimeException $e )
{
    $errors[] = expMatrixManager::message( $e );
}
if ( $file === null && !$errors )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );

$tpl = eZTemplate::factory();
$tpl->setVariable( 'file', $file === null ? false : $file );
$tpl->setVariable( 'key', $key );
$tpl->setVariable( 'new_name', $newName );
$tpl->setVariable( 'folder', $folder );
$tpl->setVariable( 'crumbs', expMatrixManager::crumbs( $folder ) );
$tpl->setVariable( 'errors', $errors );
$tpl->setVariable( 'message', expMatrixManager::remembered() );
$tpl->setVariable( 'may_manage', expMatrixManager::may( 'manage' ) );
$tpl->setVariable( 'link_seconds', expMatrixFiles::linkSeconds() );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:expmatrix/file.tpl' );
$Result['path'] = array( array( 'url' => '/expmatrix/files', 'text' => ezpI18n::tr( 'extension/exp_matrix', 'Exponential Matrix File Manager' ) ),
                         array( 'url' => false, 'text' => expMatrixFiles::baseName( $key ) ) );
