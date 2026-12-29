<?php
/**
 * Makes the throwaway site of runall.sh in an unpacked Exponential: settings with invented keys and a clean database.
 *
 *   php extension/exp_matrix/tests/makesite.php <sqlite|mysqli|postgresql> <port of the site> <port of the stand-in> <database> [<port of the server>]
 *
 * The server of the database is one on this machine: 127.0.0.1, user and password from EXPMATRIX_DB_USER and EXPMATRIX_DB_PASSWORD.
 * An installation that has settings of its own is refused.
 */
if ( PHP_SAPI !== 'cli' || isset( $_SERVER['REQUEST_METHOD'] ) )
    return;
error_reporting( E_ALL );
$stop = function ( $why ) { fwrite( STDERR, "FAIL makesite.php: $why\n" ); exit( 2 ); };
$classes = array( 'sqlite' => array( 'eZSQLite3DB', 'sqlite3' ), 'mysqli' => array( 'eZMySQLiDB', 'mysqli' ), 'postgresql' => array( 'eZPostgreSQLDB', 'postgresql' ) );
if ( $argc < 5 || !isset( $classes[$argv[1]] ) || !preg_match( '/^[a-z0-9_]+\z/', $argv[4] ) || ( $argv[1] !== 'sqlite' && empty( $argv[5] ) ) )
    $stop( 'see the head of the file' );
list( , $kind, $port, $fakePort, $name ) = $argv;
$server = $kind !== 'sqlite';
$dbPort = $server ? (int)$argv[5] : '';
$login = $server ? (string)getenv( 'EXPMATRIX_DB_USER' ) : '';
$password = $server ? (string)getenv( 'EXPMATRIX_DB_PASSWORD' ) : '';
$root = getcwd();
$mine = 'Exponential Matrix throwaway';
if ( !is_file( 'autoload.php' ) || !is_file( 'extension/exp_matrix/classes/expmatrixclient.php' ) )
    $stop( 'run it in the root of an Exponential with extension/exp_matrix' );
foreach ( (array)glob( 'settings/override/*.ini.append.php' ) as $file )
    if ( in_array( basename( $file ), array( 'site.ini.append.php', 'expmatrix.ini.append.php', 's3.ini.append.php' ), true ) && strpos( (string)file_get_contents( $file ), $mine ) === false )
        $stop( "$file is not one of a throwaway site" );

$ini = function ( $file, $text ) use ( $mine, $stop ) {
    if ( !is_dir( dirname( $file ) ) )
        mkdir( dirname( $file ), 0777, true );
    if ( file_put_contents( $file, "<?php /* #?ini charset=\"utf-8\"?\n# $mine\n$text*/ ?>\n" ) === false )
        $stop( "$file cannot be written" );
};
$ini( 'settings/override/site.ini.append.php', "[DatabaseSettings]
DatabaseImplementation={$classes[$kind][1]}
Database=" . ( $server ? $name : "$name.db" ) . "
Server=" . ( $server ? "127.0.0.1\nPort=$dbPort" : '' ) . "
User=$login
Password=$password
[SiteSettings]
SiteName=$mine
SiteURL=127.0.0.1:$port
DefaultAccess=matrixsite
SiteList[]
SiteList[]=matrixsite
SiteList[]=matrixpublic
SiteList[]=matrixgerman
[SiteAccessSettings]
CheckValidity=false
AvailableSiteAccessList[]
AvailableSiteAccessList[]=matrixsite
AvailableSiteAccessList[]=matrixpublic
AvailableSiteAccessList[]=matrixgerman
MatchOrder=uri
[ExtensionSettings]
ActiveExtensions[]
ActiveExtensions[]=ezformtoken
ActiveExtensions[]=ezjscore
ActiveExtensions[]=ezoe
ActiveExtensions[]=exp_matrix
ActiveExtensions[]=matrixprobe
[MailSettings]
Transport=file
[DebugSettings]
DebugOutput=disabled
AlwaysLog[]=deprecated
" );
$ini( 'settings/override/expmatrix.ini.append.php', "[MatrixSettings]
Key=TESTKEYID
SecretKey=not-a-real-secret
Bucket=fake-bucket
Endpoint=http://127.0.0.1:$fakePort
WriteAccess=prefix
WritePrefix=uploads/
BrowserUpload=enabled
UploadsPerHour=4
" );
foreach ( array( 'matrixsite' => 'eng-US', 'matrixpublic' => 'eng-US', 'matrixgerman' => 'ger-DE' ) as $access => $locale )
{
    // as the setup wizard writes it for an administration: without it the content tree is refused with 403
    $ini( "settings/siteaccess/$access/contentstructuremenu.ini.append.php", "[TreeMenu]\nDynamic=enabled\n" );
    $ini( "settings/siteaccess/$access/site.ini.append.php", "[SiteAccessSettings]
RequireUserLogin=false
[DesignSettings]
SiteDesign=admin4
AdditionalSiteDesignList[]
AdditionalSiteDesignList[]=admin3
AdditionalSiteDesignList[]=admin2
AdditionalSiteDesignList[]=admin
[RegionalSettings]
Locale=$locale
TextTranslation=enabled
ContentObjectLocale=eng-US
SiteLanguageList[]
SiteLanguageList[]=eng-US
" );
}
$ini( 'settings/siteaccess/matrixpublic/expmatrix.ini.append.php', "[MatrixSettings]\nDownloadLinks=public\n" );

require 'autoload.php';
if ( !$server && !is_dir( 'var/storage/sqlite3' ) )
    mkdir( 'var/storage/sqlite3', 0777, true );
$class = $classes[$kind][0];
$db = new $class( array( 'server' => '127.0.0.1', 'port' => (int)$dbPort, 'user' => $login, 'password' => $password, 'database' => $server ? $name : "$root/var/storage/sqlite3/$name.db",
    'use_slave_server' => false, 'slave_server' => '', 'slave_port' => false, 'slave_user' => '', 'slave_password' => '', 'slave_database' => '', 'socket' => false, 'charset' => 'utf-8',
    'is_internal_charset' => false, 'builtin_encoding' => $server, 'connect_retries' => 1, 'use_persistent_connection' => false, 'show_errors' => false ) );
$GLOBALS['eZDBGlobalInstance'] = $db;
$messages = array();
if ( !expKernelTableSchema::install( array(), $db, "$root/share/db_schema.dba", $messages ) )
    $stop( 'no tables: ' . implode( '; ', $messages ) );
if ( $db->insertFile( "$root/kernel/sql/" . ( is_file( "$root/kernel/sql/$kind/cleandata.sql" ) ? $kind : 'common' ), 'cleandata.sql', false ) === false )
    $stop( 'no data' );
if ( $kind === 'postgresql' && method_exists( $db, 'correctSequenceValues' ) )
    $db->correctSequenceValues();
$objects = count( $db->arrayQuery( 'SELECT id FROM ezcontentobject' ) );
if ( !$objects )
    $stop( 'the database is empty' );
echo "PASS the site is there, $kind, $objects objects\n";
