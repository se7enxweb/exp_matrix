<?php
/**
 * The pages in a real browser: Chromium through Playwright for Python (pagetest.py), light and dark, 1440 px and 960 px at double
 * size, English and German. Pictures of all pages go to the folder pages/ of the run.
 *
 *   bash extension/exp_matrix/tests/runall.sh sqlite pagetest
 *
 * Not among the tests runall.sh takes by itself, because it needs Playwright: pip install playwright && playwright install chromium
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require __DIR__ . '/accesssite.php';

$folder = "uploads/show-$run/";
$long = 'Product photo with a very long name that does not end soon enough for a narrow page 2026-12-29.png';
foreach ( array( "Jahresbericht Gr\u{f6}\u{df}e 2026.pdf" => 91234, 'price-list.csv' => 512, 'film.mp4' => 734003200 ) as $name => $size )
{
    $seed( $folder . $name, 'x' );
    $file = $options['fake'] . '/' . hash( 'sha256', $folder . $name ) . '.json';
    file_put_contents( $file, json_encode( array( 'size' => $size ) + json_decode( file_get_contents( $file ), true ) ) );
}
// a real picture, 640 x 360, with unused bytes behind it so that it has a usual size
$chunk = function ( $type, $data ) { return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) ); };
$rows = '';
for ( $y = 0; $y < 360; $y++ )
{
    $rows .= "\0";
    for ( $x = 0; $x < 640; $x++ )
        $rows .= chr( 40 + (int)( $x / 4 ) ) . chr( 90 + (int)( $y / 3 ) ) . chr( 160 );
}
$picture = "\x89PNG\r\n\x1a\n" . $chunk( 'IHDR', pack( 'NNC5', 640, 360, 8, 2, 0, 0, 0 ) ) . $chunk( 'IDAT', gzcompress( $rows ) ) . $chunk( 'IEND', '' );
$seed( $folder . $long, str_pad( $picture, 2345678, "\0" ), array( 'content-type' => 'image/png' ) );
$seed( $folder . 'no picture.jpg', 'x' );
for ( $i = 1; $i <= 6; $i++ )
    $seed( $folder . "Folder $i/file.txt", 'x' );
file_put_contents( $options['fake'] . '/own.txt', 'hello' );
expMatrixClient::instance()->put( $options['fake'] . '/own.txt', $folder . 'to-rename.txt', 'text/plain' );
$shown = $make( 'Shown', $folder . 'price-list.csv', 1 );
list( $version ) = $draft( $shown, $boss );
eZUser::setCurrentlyLoggedInUser( $admin, $admin->attribute( 'contentobject_id' ) );

$pictures = dirname( $options['fake'] ) . '/pages';
if ( !is_dir( $pictures ) )
    mkdir( $pictures );
file_put_contents( $options['fake'] . '/dropped.txt', 'dropped' );
$facts = array( 'base' => preg_replace( '#[^/]*\z#', '', rtrim( $options['url'], '/' ) ), 'login' => "boss$run", 'password' => 'Matrix-Test-1!', 'folder' => $folder, 'file' => $options['fake'] . '/dropped.txt', 'pictures' => $pictures,
                'files' => 'expmatrix/files/(folder)/' . expMatrixManager::encode( $folder ), 'one' => 'expmatrix/file/' . expMatrixManager::encode( $folder . $long ),
                'none' => 'expmatrix/file/' . expMatrixManager::encode( $folder . 'no picture.jpg' ),
                'edit' => 'content/edit/' . $shown->attribute( 'id' ) . '/' . $version->attribute( 'version' ) . '/eng-US' );
file_put_contents( "$pictures/facts.json", json_encode( $facts ) );
$python = getenv( 'EXPMATRIX_PYTHON' ) ?: 'python3';
$process = proc_open( array( $python, __DIR__ . '/pagetest.py', "$pictures/facts.json" ), array( array( 'file', '/dev/null', 'r' ), array( 'pipe', 'w' ), array( 'redirect', 1 ) ), $pipes );
$ended = false;
while ( ( $line = fgets( $pipes[1] ) ) !== false )
{
    if ( preg_match( '/^(PASS|FAIL) ([^\t]*)\t?(.*)$/', rtrim( $line ), $m ) )
        $ok( $m[2], $m[1] === 'PASS', $m[3] );
    elseif ( trim( $line ) === 'END' )
        $ended = true;
    else
        echo $line;
}
$ok( 'the browser ran to its end', proc_close( $process ) === 0 && $ended );
$ok( 'the file that was dropped is in the folder that was typed', $inBucket( $folder . 'Folder 2/dropped.txt' ) && !$inBucket( $folder . 'dropped.txt' ) );
$ok( 'the file is renamed after a new sign-in', $inBucket( $folder . "umbenannt-\u{fc}.txt" ) && !$inBucket( $folder . 'to-rename.txt' ) );
$finish();
