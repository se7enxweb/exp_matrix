#!/usr/bin/env php
<?php
/**
 * Moves content of the extension ezs3upload to the names of Exponential Matrix
 *
 * @alias exp:matrix:migrate
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;

require_once 'autoload.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixmigration.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => "Moves content of the extension ezs3upload (class and object attributes, workflow events, the policy download) to the names of Exponential Matrix.\n"
                                                      . "Shows what would be done; --apply does it. Back again: --back --apply; content made with the new names stays. Files in the bucket and settings files are not touched.",
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[apply][back]', '', array( 'apply' => 'Change the database', 'back' => 'From the new names to the old ones' ) );
$script->initialize();

$conflict = expMatrixMigration::conflict();
if ( $conflict !== '' )
    $cli->warning( $conflict );
$back = (bool)$options['back'];
$failed = 0;
try
{
    $sum = 0;
    foreach ( expMatrixMigration::state() as $what => $count )
    {
        $sum += $count[$back ? 1 : 0];
        $cli->output( sprintf( '%-18s %6d to move, %6d moved already', $what, $count[$back ? 1 : 0], $count[$back ? 0 : 1] ) );
    }
    $others = $back ? array() : expMatrixMigration::otherPolicies();
    if ( $others )
        $cli->warning( "These policies are not moved, because they allow more than the download of content one may read. Give the roles\nexpmatrix/read, upload or manage in the administration, if that is what they are for:\n  " . implode( "\n  ", $others ) );
    if ( !$sum )
        $cli->output( 'Nothing to do.' );
    elseif ( !$options['apply'] )
        $cli->output( 'Nothing was changed. Run it again with --apply, after a backup of the database.' );
    else
    {
        expMatrixMigration::apply( $back );
        $cli->output( 'Done. The way back: ./console exp:matrix:migrate ' . ( $back ? '--apply' : '--back --apply' ) );
        if ( !$back )
            $cli->output( 'Now replace ezs3upload in override conditions and own templates, and copy s3.ini [S3Settings] to expmatrix.ini [MatrixSettings].' );
    }
}
catch ( RuntimeException $e )
{
    $cli->error( $e->getMessage() );
    $failed = 1;
}

$script->shutdown( $failed );
