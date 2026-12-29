#!/usr/bin/env php
<?php
/**
 * Copies a file in the bucket to a new path; the old file stays
 *
 * @alias exp:matrix:rename-file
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
$script = eZScript::instance( array( 'description' => 'Copies a file in the bucket to a new path; the old file stays' . "\n\n" . 'rename-file.php --old-path=Media/a.pdf --new-path=Media/b.pdf',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[old-path:][new-path:][delete-old]', '',
                                array( 'old-path' => 'Path of the file. Required',
                                       'new-path' => 'New path, no file may exist there. Required',
                                       'delete-old' => 'Delete the old file, if this extension put it there and no content points to it' ),
                                false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

$failed = true;
if ( !$options['old-path'] || !$options['new-path'] )
    $cli->error( '--old-path and --new-path are required' );
else
{
    $result = expMatrixRename::move( expMatrixClient::instance(), $options['old-path'], $options['new-path'] );
    $failed = $result['state'] !== expMatrixRename::COPIED;
    if ( $failed )
        $cli->error( $result['state'] . ( $result['reason'] !== '' ? ': ' . $result['reason'] : ': there is a file with the new path already' ) );
    else
    {
        $cli->output( 'copied and checked' );
        $references = expMatrixRename::references( $options['old-path'] );
        if ( $references )
            $cli->warning( $references === PHP_INT_MAX ? 'the content could not be asked; the old file stays' : "$references content attributes (all versions) still point to the old path; the old file stays" );
        elseif ( $options['delete-old'] )
        {
            try
            {
                expMatrixClient::instance()->delete( $options['old-path'] );
                $cli->output( 'the old file is deleted' );
            }
            catch ( RuntimeException $e )
            {
                $cli->warning( 'the old file stays: ' . $e->getMessage() );
            }
        }
    }
}

$script->shutdown( $failed ? 1 : 0 );
