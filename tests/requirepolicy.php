<?php
/** Only for filetest.php: whether ezjscore lets a user call expmatrix::form in a siteaccess: REFUSAL and its reason, or none; and whether expmatrix/download needs no policy there: OMITTED yes or no */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once 'autoload.php';
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
error_reporting( E_ALL );             // startup() leaves out what PHP calls deprecated
$options = $script->getOptions( '[throwaway][id:]', '', array() );
$script->initialize();
require_once dirname( __DIR__ ) . '/classes/expmatrixclient.php';
if ( !$options['throwaway'] || parse_url( (string)expMatrixClient::setting( 'Endpoint' ), PHP_URL_HOST ) !== '127.0.0.1' )
    $script->shutdown( 2 );
$user = eZUser::fetch( (int)$options['id'] );
eZUser::setCurrentlyLoggedInUser( $user, (int)$options['id'], eZUser::NO_SESSION_REGENERATE );
$refusal = null;
ezjscServerRouter::getInstance( array( 'expmatrix', 'form', '1', '1' ), true, true, $refusal );
echo 'REFUSAL ' . ( $refusal === null ? 'none' : $refusal ) . "\n";
echo 'OMITTED ' . ( in_array( 'expmatrix/download', (array)eZINI::instance()->variable( 'RoleSettings', 'PolicyOmitList' ), true ) ? 'yes' : 'no' ) . "\n";
$script->shutdown( 0 );
