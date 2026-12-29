<?php
/**
 * expmatrix/panel/<action>: what the file manager in the edit form asks for and does. The answers are JSON.
 *
 * GET:  list (folder, search, next), tree (folder, next), file (file). The folder, the words and the file are encoded.
 * POST: upload (folder, UploadFile, ClassAttribute), folder (folder, name), copy (key, new), rename (key, new, repoint),
 *       delete (key, used). One request does one named thing to one file. The extension ezformtoken asks for the form token.
 *
 * The view needs expmatrix/read. expMatrixManager asks for expmatrix/upload and expmatrix/manage and for the write lock.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 2 ) . '/classes/expmatrixpanel.php';

// Every answer, a refusal too: a cache in front of the site would keep it for the next visitor
header( 'Cache-Control: private, no-store' );
$Module = $Params['Module'];
$posted = strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) === 'POST';
$answer = expMatrixPanel::answer( (string)$Params['Action'], $posted, $Params );
if ( $answer === null )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );

while ( ob_get_level() > 1 )
    ob_end_clean();
if ( ob_get_level() )
    ob_clean();
header( 'Content-Type: application/json; charset=utf-8' );
header( 'X-Content-Type-Options: nosniff' );
echo json_encode( $answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG );
eZExecution::cleanExit();
