#!/usr/bin/env php
<?php
/**
 * Asks the S3 service whether it honours the conditions that keep existing files from being overwritten
 *
 * @alias exp:matrix:check
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;

require_once 'autoload.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixclient.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => "Asks the S3 service whether it honours the conditions that keep existing files from being overwritten.\n"
                                     . "It makes two empty files in a new folder below WritePrefix, tries to overwrite one, to copy and to put parts together onto the other, and to delete one\n"
                                     . "with a wrong condition, and deletes both. No other file is touched. In a bucket with versioning the two deleted files leave\n"
                                     . "old versions and delete markers behind.\n\nIt asks before. Without a terminal (ssh with a command, cron, a pipe) it cannot ask: give --yes there.\n\ncheck.php --yes",
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[yes]', '', array( 'yes' => 'Do not ask before the two files are made' ), false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

// lists of templates made before the extension was activated: a page shows nothing at all for the attribute then
$stale = 0;
foreach ( (array)glob( eZSys::cacheDirectory() . '/override/override_*.php' ) as $list )
    $stale += strpos( (string)file_get_contents( $list ), 'datatype/view/expmatrix.tpl' ) === false ? 1 : 0;
if ( $stale )
    $cli->warning( "$stale list(s) of templates on this server do not know the extension: pages show nothing for its attribute there, unless they belong to a siteaccess without it. Clear the caches design_base, template-override, template and content; see INSTALL.md" );
else
    $cli->output( 'The lists of templates on this server know the extension' );

$failed = true;
try
{
    $client = expMatrixClient::instance();
    $folder = $client->lock()->prefix();
    $cli->output( 'This makes two empty files in a new folder below "' . $folder . '" of the bucket ' . expMatrixClient::setting( 'Bucket' ) . ' and deletes them again. In a bucket with versioning their old versions stay.' );
    $go = $options['yes'] ? true : expMatrixCommandLine::confirm( 'Go on? (yes/no) ' );
    if ( $go === null )
        $cli->error( 'Nothing was done: there is no terminal to ask at. Run the command again with --yes to go on without the question.' );
    elseif ( !$go )
        $cli->warning( 'Nothing was done' );
    else
    {
        $result = $client->testConditions();
        $failed = (bool)$result['left'];
        foreach ( array( 'put' => 'upload onto an existing file', 'copy' => 'copy onto an existing file', 'parts' => 'parts put together onto one', 'delete' => 'delete with a wrong If-Match' ) as $what => $text )
        {
            $cli->output( sprintf( '%-30s %s', $text, $result[$what] === 'honoured' ? 'refused by the service, as it should be' : 'NOT refused: ' . $result[$what] ) );
            $failed = $failed || $result[$what] !== 'honoured';
        }
        foreach ( $result['left'] as $key )
            $cli->warning( "still there, please delete it: $key" );
        if ( array_diff( array( $result['put'], $result['copy'], $result['parts'], $result['delete'] ), array( 'honoured' ) ) )
            $cli->error( 'Two people who write the same name at the same moment can overwrite each other here; see doc/security.md' );
    }
}
catch ( RuntimeException $e )
{
    $cli->error( $e->getMessage() );
}

$script->shutdown( $failed ? 1 : 0 );
