<?php
/**
 * File containing the expmatrixrename.php cronjob: renames files whose path was changed in the content.
 *
 * @copyright Copyright (C) 1999 - 2015 Brookins Consulting. All rights reserved.
 * @copyright Copyright (C) 2013 - 2015 Think Creative. All rights reserved.
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once dirname( __DIR__ ) . '/classes/expmatrixrename.php';

if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    eZCLI::instance()->warning( $problem );
    return;
}
$since = time() - 60 * max( 1, (int)expMatrixClient::setting( 'MinsAgo', 60 ) );
expMatrixRename::runSubtree( (int)expMatrixClient::setting( 'ParentNodeID', 2 ), $since, function ( $line ) { eZCLI::instance()->output( $line ); } );
