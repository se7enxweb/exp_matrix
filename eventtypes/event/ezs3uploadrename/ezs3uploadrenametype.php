<?php
/**
 * The workflow event under its name in the extension ezs3upload, until "./console exp:matrix:migrate --apply".
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__ ) . '/expmatrixrename/expmatrixrenametype.php';

if ( !class_exists( 'eZS3UploadRenameType', false ) )
{
    class eZS3UploadRenameType extends expMatrixRenameType
    {
        const WORKFLOW_TYPE_STRING = 'ezs3uploadrename';
    }

    eZWorkflowEventType::registerEventType( eZS3UploadRenameType::WORKFLOW_TYPE_STRING, 'eZS3UploadRenameType' );
}
