<?php
/** Runs one script of the extension with test settings: runscript.php <script> <settings as JSON> [arguments]. Only for pathtest.php. */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once 'autoload.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixrename.php';
expMatrixClient::$testSettings = json_decode( $argv[2], true );
if ( parse_url( expMatrixClient::$testSettings['Endpoint'], PHP_URL_HOST ) !== '127.0.0.1' )
    exit( "not a test endpoint\n" );
$scriptFile = $argv[1];
$argv = array_merge( array( $scriptFile ), array_slice( $argv, 3 ) );
$argc = count( $argv );
$_SERVER['argv'] = $GLOBALS['argv'] = $argv;
$_SERVER['argc'] = $GLOBALS['argc'] = $argc;
if ( strpos( $scriptFile, '/cronjobs/' ) !== false )
{
    $cli = eZCLI::instance();
    $script = eZScript::instance( array( 'use-session' => false, 'use-modules' => true, 'use-extensions' => true, 'user' => true ) );
    $script->startup();
    error_reporting( E_ALL );         // startup() leaves out what PHP calls deprecated
    $script->initialize();
    require $scriptFile;
    $script->shutdown();
}
require $scriptFile;
