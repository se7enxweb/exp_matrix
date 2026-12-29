<?php
/**
 * The extension lies in the installation and is not active, and it has no settings: nothing of it may act.
 *
 * ONLY for the throwaway site of runall.sh, as its last test: it takes the extension out of the settings, and puts it back at the end.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
$options = getopt( '', array( 'throwaway', 'url:', 'public-url:', 'fake:', 'allow-root-user' ) );
$mine = 'Exponential Matrix throwaway';
$site = 'settings/override/site.ini.append.php';
$matrix = 'settings/override/expmatrix.ini.append.php';
if ( !isset( $options['throwaway'], $options['url'], $options['fake'] ) || !is_file( 'autoload.php' ) || strpos( (string)@file_get_contents( $site ), $mine ) === false || strpos( (string)@file_get_contents( $matrix ), $mine ) === false )
{
    fwrite( STDERR, "Only for the throwaway site of runall.sh\n" );
    exit( 2 );
}
$count = $failed = 0;
$ok = function ( $what, $condition, $more = '' ) use ( &$count, &$failed ) {
    $count++;
    $failed += $condition ? 0 : 1;
    echo ( $condition ? 'PASS ' : 'FAIL ' ) . $what . ( $condition ? '' : ': ' . substr( preg_replace( '/\s+/', ' ', (string)$more ), 0, 500 ) ) . "\n";
};
$run = function ( array $arguments ) {
    exec( implode( ' ', array_map( 'escapeshellarg', array_merge( array( PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=1' ), $arguments ) ) ) . ' 2>&1 < /dev/null', $output, $code );
    return array( $code, implode( "\n", $output ) );
};
// what PHP says, not the kernel's own notes
$broken = function ( $text ) { return (bool)preg_match( '/(Fatal error|Warning|Notice|Deprecated|Parse error): .+ on line \d+|Uncaught/s', $text ); };
$get = function ( $path ) use ( $options ) {
    $curl = curl_init( $options['url'] . $path );
    curl_setopt_array( $curl, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120 ) );
    $body = (string)curl_exec( $curl );
    return array( (int)curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), $body );
};
$before = array( $site => file_get_contents( $site ), $matrix => file_get_contents( $matrix ) );
$log = $options['fake'] . '/requests.log';
$asked = is_file( $log ) ? filesize( $log ) : 0;
$restore = function () use ( $before, $run ) {
    foreach ( $before as $file => $text )
        file_put_contents( $file, $text );
    $run( array( 'bin/php/ezcache.php', '--clear-all', '--allow-root-user' ) );
};
register_shutdown_function( $restore );

// what the kernel reads, in a process of its own: once with the extension and once without
$settings = array( 'content.ini' => array( 'DataTypeSettings', 'AvailableDataTypes' ), 'workflow.ini' => array( 'EventSettings', 'AvailableEventTypes' ), 'module.ini' => array( 'ModuleSettings', 'ModuleList' ),
                   'site.ini' => array( 'RoleSettings', 'PolicyOmitList' ), 'design.ini' => array( 'ExtensionSettings', 'DesignExtensions' ), 'ezjscore.ini' => array( 'ezjscServer', 'FunctionList' ),
                   'menu.ini' => array( 'Leftmenu_setup', 'Links' ), 'cronjob.ini' => array( 'CronjobSettings', 'ExtensionDirectories' ) );
file_put_contents( $options['fake'] . '/settings.php', '<?php require "autoload.php"; $s = eZScript::instance( array( "use-session" => false, "use-modules" => false, "use-extensions" => true ) ); $s->startup(); $s->initialize();
$known = array(); foreach ( ' . var_export( $settings, true ) . ' as $file => $name ) { $ini = eZINI::instance( $file ); $v = $ini->hasVariable( $name[0], $name[1] ) ? (array)$ini->variable( $name[0], $name[1] ) : array();
if ( preg_grep( "/exp_?matrix|ezs3upload/i", array_merge( array_values( $v ), array_map( "strval", array_keys( $v ) ) ) ) ) $known[] = $file; }
if ( eZINI::instance( "cronjob.ini" )->hasGroup( "CronjobPart-expmatrix" ) ) $known[] = "cron part"; if ( in_array( "exp_matrix", eZExtension::activeExtensions(), true ) ) $known[] = "active";
echo "KNOWN:" . implode( ",", $known ) . ";"; $s->shutdown( 0 );' );
$known = function () use ( $run, $options ) {
    list( , $output ) = $run( array( $options['fake'] . '/settings.php', '--allow-root-user' ) );
    return preg_match( '/KNOWN:([^;]*);/', $output, $m ) ? $m[1] : $output;
};
// active first: what the checks below look for is there, so that they can fail
$ok( 'active: every setting of it is read', $known() === implode( ',', array_keys( $settings ) ) . ',cron part,active', $known() );
$ok( 'active: the file manager is a page', !in_array( $get( '/expmatrix/files' )[0], array( 0, 404 ), true ) );

file_put_contents( $site, str_replace( array( "ActiveExtensions[]=exp_matrix\n", "ActiveExtensions[]=matrixprobe\n" ), '', $before[$site] ) );
file_put_contents( $matrix, "<?php /* #?ini charset=\"utf-8\"?\n# $mine\n*/ ?>\n" );
list( $code, $output ) = $run( array( 'bin/php/ezpgenerateautoloads.php', '-e' ) );
$own = implode( ' ', preg_grep( '/exp_?matrix/i', explode( "\n", $output ) ) );
$ok( 'the list of classes is made, without a word about the extension', $code === 0 && !$broken( $output ) && $own === '', "exit $code $own" );
list( $code, $output ) = $run( array( 'bin/php/ezcache.php', '--clear-all', '--allow-root-user' ) );
$ok( 'the caches are cleared without an error', $code === 0 && !$broken( $output ), "exit $code $output" );

// ---- what the kernel knows
$ok( 'not active, and no setting of it is read: datatype, event, module, policy, design, ezjscore, menu, cron', $known() === '', $known() );
$classes = is_file( 'var/autoload/ezp_extension.php' ) ? require 'var/autoload/ezp_extension.php' : array();
$own = array_keys( array_filter( $classes, function ( $file ) { return strpos( $file, 'extension/exp_matrix/' ) === 0; } ) );
$kernel = require 'autoload/ezp_kernel.php';
$ok( 'none of its classes has the name of a kernel class', $own && !array_intersect( array_map( 'strtolower', $own ), array_map( 'strtolower', array_keys( $kernel ) ) ), count( $own ) . ' classes' );
$overrides = is_file( 'var/autoload/ezp_override.php' ) ? (array)require 'var/autoload/ezp_override.php' : array();
$ok( 'it overrides no kernel class', !preg_grep( '#extension/exp_matrix/#', $overrides ), json_encode( $overrides ) );

// ---- what a visitor gets
list( $status, $page ) = $get( '/user/login' );
$ok( 'a page is answered as usual', $status === 200 && !$broken( $page ), "HTTP $status" );
foreach ( array( '/expmatrix/files', '/expmatrix/panel/list', '/expmatrix/download/1/1/a.txt' ) as $path )
{
    list( $status, $page ) = $get( $path );
    $ok( "$path does not exist", $status === 404, "HTTP $status" );
}

// ---- commands and cron
list( $code, $output ) = $run( array( 'bin/php/console', 'list', '--allow-root-user' ) );
$ok( 'the list of commands is there without an error', $code === 0 && !$broken( $output ), "exit $code $output" );
file_put_contents( $options['fake'] . '/list.txt', "http://127.0.0.1:1/a.txt 1\n" );
foreach ( array( 'check' => array( '--yes' ), 'rename-file' => array( '--old-path=uploads/a.txt', '--new-path=uploads/b.txt' ), 'rename' => array(), 'sizes' => array(), 'upload' => array( '--file=' . $options['fake'] . '/list.txt' ),
                 'upload-url' => array( '--url=http://127.0.0.1:1/a.txt' ), 'upload-list' => array( '--list=' . $options['fake'] . '/list.txt' ), 'upload-list-new' => array( '--list=' . $options['fake'] . '/list.txt' ) ) as $name => $arguments )
{
    list( $code, $output ) = $run( array_merge( array( "extension/exp_matrix/bin/php/$name.php", '--allow-root-user' ), $arguments ) );
    $ok( "$name.php says in one sentence that nothing is set up", $code === 1 && !$broken( $output ) && strpos( $output, 'is not set up here' ) !== false && strpos( $output, 'not active' ) !== false && substr_count( trim( $output ), "\n" ) === 0, "exit $code $output" );
}
list( $code, $output ) = $run( array( 'bin/php/console', 'exp:matrix:check', '--allow-root-user' ) );
$ok( 'exp:matrix:check through the console: the same', $code !== 0 && !$broken( $output ) && strpos( $output, 'is not set up here' ) !== false, "exit $code $output" );
list( $code, $output ) = $run( array( 'extension/exp_matrix/bin/php/migrate.php', '--allow-root-user' ) );
$ok( 'migrate.php only looks', $code === 0 && !$broken( $output ) && strpos( $output, 'Nothing to do' ) !== false, "exit $code $output" );
list( $code, $output ) = $run( array( 'runcronjobs.php', 'expmatrix', '--allow-root-user' ) );
$ok( 'its cron part runs nothing', !$broken( $output ) && strpos( $output, 'expmatrixrename.php' ) === false, "exit $code $output" );
clearstatcache();
$ok( 'the bucket was never asked', ( is_file( $log ) ? filesize( $log ) : 0 ) === $asked );

echo ( $failed ? "FAIL $failed of" : 'PASS all' ) . " $count (PHP " . PHP_VERSION . ")\n";
exit( $failed ? 1 : 0 );
