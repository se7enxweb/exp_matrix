<?php
/**
 * File containing the expmatrixparts.php cronjob: gives up uploads in parts that this extension began and nobody finished in 7 days.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once dirname( __DIR__ ) . '/classes/expmatrixparts.php';

if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    eZCLI::instance()->warning( $problem );
    return;
}
try
{
    eZCLI::instance()->output( 'Unfinished uploads given up: ' . expMatrixParts::cleanUp( expMatrixClient::instance() ) );
}
catch ( RuntimeException $e )
{
    eZCLI::instance()->error( $e->getMessage() );
}
