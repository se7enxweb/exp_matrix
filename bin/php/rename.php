#!/usr/bin/env php
<?php
/**
 * Renames the files whose path was changed in recently modified content
 *
 * @alias exp:matrix:rename
 *
 * @copyright Copyright (C) 1999 - 2015 Brookins Consulting. All rights reserved.
 * @copyright Copyright (C) 2013 - 2015 Think Creative. All rights reserved.
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;

require_once 'autoload.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixupload.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixrename.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'Renames the files whose path was changed in recently modified content' . "\n\n" . 'rename.php --parent-node=2 --hours=1 --min=15',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[parent-node:][hours:][min:]', '',
                                array( 'parent-node' => 'Node whose subtree is searched, default expmatrix.ini ParentNodeID',
                                       'hours' => 'Content modified in the last hours',
                                       'min' => '... and minutes; default expmatrix.ini MinsAgo' ),
                                false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

$minutes = 60 * (float)$options['hours'] + (float)$options['min'];
if ( $minutes <= 0 )
    $minutes = max( 1, (int)expMatrixClient::setting( 'MinsAgo', 60 ) );
$parent = $options['parent-node'] ? $options['parent-node'] : expMatrixClient::setting( 'ParentNodeID', 2 );
$failed = !is_numeric( $parent );
if ( $failed )
    $cli->error( '--parent-node is a number' );
else
{
    $count = expMatrixRename::runSubtree( (int)$parent, time() - (int)( 60 * $minutes ), function ( $line ) use ( $cli ) { $cli->output( $line ); } );
    $cli->output( "$count objects looked at" );
}

$script->shutdown( $failed ? 1 : 0 );
