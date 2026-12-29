<?php
/** Only for runall.sh: the throwaway site behind the web server of PHP, php -S 127.0.0.1:<port> -t <root of the site> router.php */
if ( PHP_SAPI !== 'cli-server' )
    exit;
$matrixRoot = $_SERVER['DOCUMENT_ROOT'];
$matrixPath = (string)parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
if ( preg_match( '#^/(design|extension/[^/]+/design|var/([^/]+/)?cache|share/icons|lib)/#', $matrixPath ) && !preg_match( '/\.php\z/i', $matrixPath ) && is_file( $matrixRoot . $matrixPath ) )
    return false;
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = "$matrixRoot/index.php";
chdir( $matrixRoot );
require "$matrixRoot/index.php";
