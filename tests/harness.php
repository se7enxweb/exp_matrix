<?php
/** What the tests share: the stand-in for S3 on a free local port, and PASS/FAIL lines. */
class expMatrixTestHarness
{
    public $dir;
    public $endpoint;
    private $server;
    private $failed = 0;
    private $count = 0;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/expmatrix-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
        mkdir( $this->dir, 0700 );
        $probe = stream_socket_server( 'tcp://127.0.0.1:0' );
        $port = (int)substr( strrchr( stream_socket_get_name( $probe, false ), ':' ), 1 );
        fclose( $probe );
        $this->endpoint = "http://127.0.0.1:$port";
        // -n leaves out php.ini, and with it JSON where that is a module of its own (packages of PHP 7.4)
        exec( escapeshellarg( PHP_BINARY ) . ' -n -r "exit( function_exists( \'json_encode\' ) ? 0 : 1 );"', $none, $noJson );
        $this->server = proc_open( array_merge( array( PHP_BINARY, '-n' ), $noJson ? array( '-d', 'extension=json' ) : array(), array( '-S', "127.0.0.1:$port", __DIR__ . '/fakes3.php' ) ),
            array( array( 'file', '/dev/null', 'r' ), array( 'file', "$this->dir/server.out", 'a' ), array( 'file', "$this->dir/server.out", 'a' ) ),
            $pipes, $this->dir, array( 'EXPMATRIX_FAKE_DIR' => $this->dir ) );
        for ( $i = 0; $i < 100 && !$this->up( $port ); $i++ )
            usleep( 50000 );
        register_shutdown_function( array( $this, 'stop' ) );
    }

    private function up( $port )
    {
        $socket = @fsockopen( '127.0.0.1', $port );
        return $socket ? fclose( $socket ) : false;
    }

    public function stop()
    {
        if ( $this->server )
            proc_terminate( $this->server );
        $this->server = null;
    }

    /** Invented keys, the stand-in as the endpoint */
    public function settings( $access = null, $prefix = 'x-uploads-test/' )
    {
        $settings = array( 'Key' => 'TESTKEYID', 'SecretKey' => 'not-a-real-secret', 'Bucket' => 'fake-bucket', 'Endpoint' => $this->endpoint, 'Timeout' => 5,
                           'WritePrefix' => $prefix );
        if ( $access !== null )
            $settings['WriteAccess'] = $access;
        return $settings;
    }

    /** Puts a file into the stand-in directly, without the extension */
    public function seed( $key, $body, array $headers = array() )
    {
        $file = "$this->dir/" . hash( 'sha256', $key );
        file_put_contents( "$file.body", $body );
        file_put_contents( "$file.json", json_encode( array( 'key' => $key, 'size' => strlen( $body ), 'etag' => '"' . md5( $body ) . '"', 'headers' => (object)$headers ) ) );
    }

    /** @return string|null the content of a file in the stand-in */
    public function stored( $key )
    {
        $file = "$this->dir/" . hash( 'sha256', $key ) . '.body';
        return is_file( $file ) ? file_get_contents( $file ) : null;
    }

    public function behave( $how )
    {
        file_put_contents( "$this->dir/behave", $how );
    }

    /** @return array the requests since the last call */
    public function requests()
    {
        $log = "$this->dir/requests.log";
        $lines = is_file( $log ) ? file( $log, FILE_IGNORE_NEW_LINES ) : array();
        file_put_contents( $log, '' );
        return array_map( function ( $line ) { return json_decode( $line, true ); }, $lines );
    }

    public function writes()
    {
        return count( array_filter( $this->requests(), function ( $r ) { return !in_array( $r['method'], array( 'GET', 'HEAD' ), true ); } ) );
    }

    public function ok( $what, $condition, $more = '' )
    {
        $this->count++;
        if ( !$condition )
            $this->failed++;
        echo ( $condition ? 'PASS ' : 'FAIL ' ) . $what . ( $condition || $more === '' ? '' : ": $more" ) . "\n";
    }

    /** $call is refused by the lock and nothing at all reached the stand-in */
    public function refused( $what, $call )
    {
        $this->requests();
        try
        {
            $call();
            $why = 'not refused';
        }
        catch ( Throwable $e )
        {
            $why = strpos( $e->getMessage(), 'S3 write lock: ' ) === 0 ? '' : get_class( $e ) . ' ' . $e->getMessage();
        }
        $sent = count( $this->requests() );
        $this->ok( $what . ' is refused, 0 requests', $why === '' && $sent === 0, "$why, $sent requests" );
    }

    /** $call fails with expMatrixException */
    public function fails( $what, $call, $words = '' )
    {
        try
        {
            $call();
            $this->ok( $what, false, 'no exception' );
        }
        catch ( expMatrixException $e )
        {
            $this->ok( $what, $words === '' || strpos( $e->getMessage(), $words ) !== false, $e->getMessage() );
        }
    }

    public function finish()
    {
        $this->stop();
        echo ( $this->failed ? "FAIL $this->failed of" : 'PASS all' ) . " $this->count (PHP " . PHP_VERSION . ")\n";
        return $this->failed ? 1 : 0;
    }
}
