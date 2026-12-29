<?php
/** One of several processes of filetest.php that upload the same name at the same moment: putnames.php <directory> <file> <start>. Prints the key. */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once 'autoload.php';
$arguments = array_slice( $argv, 1, 3 );
$_SERVER['argv'] = array( $argv[0], '--allow-root-user' );
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => false, 'use-extensions' => true ) );
$script->startup();
error_reporting( E_ALL );             // startup() leaves out what PHP calls deprecated
$script->initialize();
require_once dirname( __DIR__ ) . '/classes/expmatrixfiles.php';
if ( parse_url( (string)expMatrixClient::setting( 'Endpoint' ), PHP_URL_HOST ) !== '127.0.0.1' )
    $script->shutdown( 2 );
usleep( (int)max( 0, 1000000 * ( (float)$arguments[2] - microtime( true ) ) ) );
list( $key ) = expMatrixFiles::putNew( expMatrixClient::instance(), $arguments[1], $arguments[0], 'Same name.txt' );
echo "KEY $key\n";
$script->shutdown( 0 );
