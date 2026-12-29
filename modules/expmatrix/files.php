<?php
/**
 * expmatrix/files: the folders and files of the bucket, page by page, with search, upload and new folders.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 2 ) . '/classes/expmatrixmanager.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixmigration.php';

// Every answer, a refusal too: a cache in front of the site would keep it for the next visitor
header( 'Cache-Control: private, no-store' );
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixparts.php';

/** @var eZModule $Module */
$Module = $Params['Module'];
$http = eZHTTPTool::instance();
$folder = expMatrixManager::decode( (string)$Params['Folder'] );
$search = expMatrixManager::decode( (string)$Params['Search'] );
$next = expMatrixManager::decode( (string)$Params['Next'] );
if ( $folder === null || $search === null || $next === null || ( $folder !== '' && substr( $folder, -1 ) !== '/' ) )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
$here = '/expmatrix/files' . ( $folder !== '' ? '/(folder)/' . expMatrixManager::encode( $folder ) : '' );

if ( $Module->isCurrentAction( 'Search' ) )
{
    $words = trim( mb_substr( (string)$http->postVariable( 'SearchText', '' ), 0, 100, 'UTF-8' ) );
    return $Module->redirectTo( $here . ( $words !== '' ? '/(search)/' . expMatrixManager::encode( $words ) : '' ) );
}

$errors = array();
$messages = array();
$list = null;
$manager = null;
$uploadReason = '';
try
{
    $manager = new expMatrixManager( expMatrixClient::instance() );
    if ( $Module->isCurrentAction( 'Upload' ) )
    {
        $file = eZHTTPFile::canFetch( 'UploadFile' ) ? eZHTTPFile::fetch( 'UploadFile' ) : null;
        if ( !is_object( $file ) )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'No file arrived. Choose a file, and mind the size limit.' ) );
        $key = $manager->upload( $folder . ( expMatrixFiles::uniqueFolder() ? expMatrixFiles::randomFolder() : '' ), $file );
        expMatrixManager::remember( 'uploaded', expMatrixFiles::baseName( $key ) );
        return $Module->redirectTo( '/expmatrix/file/' . expMatrixManager::encode( $key ) );
    }
    if ( $Module->isCurrentAction( 'NewFolder' ) )
    {
        $key = $manager->newFolder( $folder, $http->postVariable( 'FolderName', '' ) );
        expMatrixManager::remember( 'folder', expMatrixFiles::baseName( $key ) );
        return $Module->redirectTo( '/expmatrix/files/(folder)/' . expMatrixManager::encode( $key ) );
    }
}
catch ( RuntimeException $e )
{
    $errors[] = expMatrixManager::message( $e );
}
if ( $manager )
{
    try
    {
        $list = $search !== '' ? $manager->search( $folder, $search, $next ) : $manager->folder( $folder, $next );
    }
    catch ( RuntimeException $e )
    {
        $errors[] = expMatrixManager::message( $e );
    }
    $uploadReason = $manager->writeReason( $folder . 'x' );
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'folder', $folder );
$tpl->setVariable( 'here', $here );
$tpl->setVariable( 'crumbs', expMatrixManager::crumbs( $folder ) );
$tpl->setVariable( 'search', $search );
$tpl->setVariable( 'list', $list === null ? false : $list + array( 'folders' => array(), 'looked' => 0 ) );
$tpl->setVariable( 'first_page', $next === '' );
$tpl->setVariable( 'first_url', $here . ( $search !== '' ? '/(search)/' . expMatrixManager::encode( $search ) : '' ) );
$tpl->setVariable( 'next_url', $list && $list['next'] !== '' ? $here . ( $search !== '' ? '/(search)/' . expMatrixManager::encode( $search ) : '' ) . '/(next)/' . expMatrixManager::encode( $list['next'] ) : '' );
$tpl->setVariable( 'errors', $errors );
$tpl->setVariable( 'message', expMatrixManager::remembered() );
$tpl->setVariable( 'warning', expMatrixMigration::conflict() );
$tpl->setVariable( 'may_upload', expMatrixManager::may( 'upload' ) );
$tpl->setVariable( 'upload_reason', $uploadReason );
$tpl->setVariable( 'max_size', expMatrixFiles::maxFormSize() );
$tpl->setVariable( 'queue_size', expMatrixParts::maxSize() );
$tpl->setVariable( 'part_size', expMatrixParts::partSize() );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:expmatrix/files.tpl' );
$Result['path'] = array( array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_matrix', 'Exponential Matrix File Manager' ) ) );
