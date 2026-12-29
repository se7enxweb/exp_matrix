#!/usr/bin/env php
<?php
/**
 * Downloads a file of another site and uploads it to the bucket
 *
 * @alias exp:matrix:upload-url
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
$script = eZScript::instance( array( 'description' => 'Downloads a file of another site and uploads it to the bucket' . "\n\n" . 'upload-url.php --subdirectory=upload/ --url=https://example.com/a.pdf --nodeid=43 --removetempfile',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[subdirectory:][url:][storage-dir:][nodeid:][removetempfile]', '',
                                array( 'subdirectory' => 'Folder in the bucket, for example upload/ (must fit WritePrefix of expmatrix.ini)',
                                       'url' => 'Address of the file. Required',
                                       'storage-dir' => 'Local folder for the download, default var/<site>/tmp',
                                       'nodeid' => 'Node whose attribute gets the path',
                                       'removetempfile' => 'Delete the downloaded file after a successful upload' ),
                                false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

$failed = true;
if ( !$options['url'] )
    $cli->error( '--url is required' );
elseif ( $options['nodeid'] && !is_numeric( $options['nodeid'] ) )
    $cli->error( '--nodeid is a number' );
else
{
    $name = expMatrixFiles::cleanName( rawurldecode( (string)parse_url( $options['url'], PHP_URL_PATH ) ) );
    $path = expMatrixUpload::downloadFile( $options['url'], (string)$options['storage-dir'] );
    if ( $path === false )
        $cli->error( 'The file could not be downloaded' );
    else
        $error = expMatrixUpload::upload( $path, $options['subdirectory'] . $name, $options['nodeid'] ? $options['nodeid'] : false, (bool)$options['removetempfile'] );
}
if ( isset( $error ) )
{
    $failed = $error !== '';
    if ( $failed )
        $cli->error( $error );
    else
        $cli->output( 'uploaded' );
}

$script->shutdown( $failed ? 1 : 0 );
