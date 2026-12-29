#!/usr/bin/env php
<?php
/**
 * Downloads files of another site, uploads them and stores their paths in existing content
 *
 * @alias exp:matrix:upload-list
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
$script = eZScript::instance( array( 'description' => 'Downloads files of another site, uploads them and stores their paths in existing content' . "\n\n" . 'upload-list.php --subdirectory=upload/ --list=files.txt --removetempfile',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[subdirectory:][list:][storage-dir:][removetempfile]', '',
                                array( 'subdirectory' => 'Folder in the bucket, for example upload/ (must fit WritePrefix of expmatrix.ini)',
                                       'list' => 'Text file, one line per file: address, space, node ID. Required',
                                       'storage-dir' => 'Local folder for the downloads, default var/<site>/tmp',
                                       'removetempfile' => 'Delete each downloaded file after a successful upload' ),
                                false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

$report = function ( $error, $name ) use ( $cli ) {
    if ( $error !== '' )
        $cli->error( "$name: $error" );
    else
        $cli->output( "$name: uploaded" );
    return $error === '';
};
$failed = 0;
$lines = $options['list'] && is_readable( $options['list'] ) ? file( $options['list'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) : false;
if ( $lines === false )
{
    $cli->error( '--list is required: a readable text file' );
    $script->shutdown( 1 );
}
foreach ( $lines as $line )
{
    $parts = preg_split( '/\s+/', trim( $line ) );
    if ( $parts[0] === '' || $parts[0][0] === '#' )
        continue;
    $nodeID = isset( $parts[1] ) ? $parts[1] : '';
    if ( !ctype_digit( $nodeID ) )
    {
        $cli->error( $parts[0] . ': no node ID behind the address' );
        $failed++;
        continue;
    }
    $path = expMatrixUpload::downloadFile( $parts[0], (string)$options['storage-dir'] );
    $name = expMatrixFiles::cleanName( rawurldecode( (string)parse_url( $parts[0], PHP_URL_PATH ) ) );
    if ( $path === false )
        $cli->error( $parts[0] . ': not downloaded' );
    if ( $path === false || !$report( expMatrixUpload::upload( $path, $options['subdirectory'] . $name, $nodeID, (bool)$options['removetempfile'] ), $name ) )
        $failed++;
}
$cli->output( $failed . ' failed' );

$script->shutdown( $failed ? 1 : 0 );
