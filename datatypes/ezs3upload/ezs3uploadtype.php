<?php
/**
 * The datatype under its name in the extension ezs3upload, so that existing content works until
 * "./console exp:matrix:migrate --apply" has moved it to expmatrix.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__ ) . '/expmatrix/expmatrixtype.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixmigration.php';

// Not when the old extension is active as well and was loaded first
if ( !class_exists( 'ezs3uploadType', false ) )
{
    class ezs3uploadType extends expMatrixType
    {
        const DATA_TYPE_STRING = 'ezs3upload';

        /** While the old extension is active too, its edit template would win, and that one does not know the write lock */
        private function template()
        {
            return expMatrixMigration::conflict() === '' ? self::DATA_TYPE_STRING : expMatrixType::DATA_TYPE_STRING;
        }

        function viewTemplate( $contentobjectAttribute )
        {
            return $this->template();
        }

        function editTemplate( $contentobjectAttribute )
        {
            return $this->template();
        }
    }

    eZDataType::register( ezs3uploadType::DATA_TYPE_STRING, 'ezs3uploadType' );
}
