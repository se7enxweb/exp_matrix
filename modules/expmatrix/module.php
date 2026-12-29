<?php
/**
 * The expmatrix module: the file manager, and download links for files of the datatype expmatrix.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

$Module = array( 'name' => 'Exponential Matrix', 'variable_params' => false );

$ViewList = array();
// Open to everyone by site.ini PolicyOmitList; the view itself asks whether the content may be read
$ViewList['download'] = array(
    'script' => 'download.php',
    'functions' => array( 'download' ),
    'params' => array( 'AttributeID', 'Version' ) );

// The file manager. Changes are posted; each asks for its own policy (upload, manage) and the form token
$ViewList['files'] = array(
    'script' => 'files.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezsetupnavigationpart',
    'single_post_actions' => array( 'UploadButton' => 'Upload', 'NewFolderButton' => 'NewFolder', 'FindFilesButton' => 'Search' ),
    'params' => array(),
    'unordered_params' => array( 'folder' => 'Folder', 'search' => 'Search', 'next' => 'Next' ) );
$ViewList['file'] = array(
    'script' => 'file.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezsetupnavigationpart',
    'single_post_actions' => array( 'RenameButton' => 'Rename', 'DeleteButton' => 'Delete' ),
    'params' => array( 'FileID' ) );
$ViewList['preview'] = array(
    'script' => 'preview.php',
    'functions' => array( 'read' ),
    'params' => array( 'FileID' ) );
$ViewList['open'] = array(
    'script' => 'open.php',
    'functions' => array( 'read' ),
    'params' => array( 'FileID' ) );
// For the upload queue and the file manager in the edit form: list, tree, file, token (GET); names, upload, folder, copy, rename,
// delete, and for large files begin, part, parts, end, drop (POST)
$ViewList['panel'] = array(
    'script' => 'panel.php',
    'functions' => array( 'read' ),
    'default_navigation_part' => 'ezsetupnavigationpart',
    'params' => array( 'Action' ),
    'unordered_params' => array( 'folder' => 'Folder', 'search' => 'Search', 'next' => 'Next', 'file' => 'File' ) );

$FunctionList = array();
$FunctionList['download'] = array();
// See and download every file of the bucket, and enter the path of any file in content
$FunctionList['read'] = array();
// Upload and copy files and make folders in the file manager
$FunctionList['upload'] = array();
// Rename, move and delete files in the file manager
$FunctionList['manage'] = array();
