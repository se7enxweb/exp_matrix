#!/usr/bin/env php
<?php
/**
 * Uploads a local file to the bucket
 *
 * @alias exp:matrix:upload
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
$script = eZScript::instance( array( 'description' => 'Uploads a local file to the bucket' . "\n\n" . 'upload.php --subdirectory=upload/ --file=var/import/a.pdf --nodeid=43',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[subdirectory:][file:][nodeid:][removetempfile]', '',
                                array( 'subdirectory' => 'Folder in the bucket, for example upload/ (must fit WritePrefix of expmatrix.ini)',
                                       'file' => 'Local file. Required',
                                       'nodeid' => 'Node whose attribute gets the path',
                                       'removetempfile' => 'Delete the local file after a successful upload' ),
                                false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

$failed = true;
if ( !$options['file'] )
    $cli->error( '--file is required' );
elseif ( $options['nodeid'] && !is_numeric( $options['nodeid'] ) )
    $cli->error( '--nodeid is a number' );
else
    $error = expMatrixUpload::upload( $options['file'], $options['subdirectory'] . expMatrixFiles::baseName( $options['file'] ), $options['nodeid'] ? $options['nodeid'] : false, (bool)$options['removetempfile'] );
if ( isset( $error ) )
{
    $failed = $error !== '';
    if ( $failed )
        $cli->error( $error );
    else
        $cli->output( 'uploaded' );
}

$script->shutdown( $failed ? 1 : 0 );
