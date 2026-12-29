#!/usr/bin/env php
<?php
/**
 * Fills in the sizes of files that have none (asks S3, writes to the database only)
 *
 * @alias exp:matrix:sizes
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
$script = eZScript::instance( array( 'description' => 'Fills in the sizes of files that have none (asks S3, writes to the database only)' . "\n\n" . 'sizes.php --store',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
$script->startup();
$options = $script->getOptions( '[store]', '',
                                array( 'store' => 'Store the sizes; without it they are only shown' ),
                                false, array( 'user' => true ) );
$script->initialize();
if ( ( $problem = expMatrixCommandLine::notSetUp() ) !== '' )
{
    $cli->error( $problem );
    $script->shutdown( 1 );
}

$failed = 0;
$rows = eZDB::instance()->arrayQuery( "SELECT id, version FROM ezcontentobject_attribute WHERE " . expMatrixFiles::typeCondition() . " AND ( data_int IS NULL OR data_int = 0 ) AND ( data_float IS NULL OR data_float >= 0 )" );
$sizes = array();
foreach ( (array)$rows as $row )
{
    $attribute = eZContentObjectAttribute::fetch( $row['id'], $row['version'] );
    $key = trim( (string)$attribute->attribute( 'data_text' ) );
    if ( $key === '' )          // not in the query: for Oracle an empty text is NULL
        continue;
    if ( !array_key_exists( $key, $sizes ) )
        $sizes[$key] = expMatrixFiles::size( $key );
    if ( $sizes[$key] === null )
    {
        $cli->warning( "$key: not found" );
        $failed++;
        continue;
    }
    $cli->output( "$key: " . $sizes[$key] );
    if ( $options['store'] )
    {
        expMatrixFiles::setSize( $attribute, $sizes[$key] );
        $attribute->store();
    }
}

$script->shutdown( $failed ? 1 : 0 );
