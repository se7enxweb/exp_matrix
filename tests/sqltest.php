<?php
/**
 * What the extension asks the database, without one: every statement is caught, and looked at for what an engine would not
 * understand. With the mongodb extension of PHP the conditions also go through the translation of the MongoDB driver.
 * Run in the root of an installation: php extension/exp_matrix/tests/sqltest.php
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once 'autoload.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixrename.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixmigration.php';

class expMatrixTestDatabase extends eZDBInterface
{
    public $seen = array();
    public $answers = array();
    public function __construct() {}
    public function databaseName() { return 'caught'; }
    public function escapeString( $text ) { return str_replace( "'", "''", (string)$text ); }
    public function query( $sql, $server = false ) { $this->seen[] = $sql; return true; }
    public function arrayQuery( $sql, $parameters = array(), $server = false )
    {
        $this->seen[] = $sql;
        foreach ( $this->answers as $part => $rows )
            if ( strpos( $sql, $part ) !== false )
                return $rows;
        return strpos( $sql, 'COUNT(' ) !== false ? array( array( 'n' => 0 ) ) : array();
    }
    public function begin() { return true; }
    public function commit() { return true; }
    public function rollback() { return true; }
    public function transactionCounter() { return 0; }
    public function setErrorHandling( $handling ) {}
}
$count = $failed = 0;
$ok = function ( $what, $condition, $more = '' ) use ( &$count, &$failed ) {
    $count++;
    $failed += $condition ? 0 : 1;
    echo ( $condition ? 'PASS ' : 'FAIL ' ) . $what . ( $condition ? '' : ": $more" ) . "\n";
};
$db = new expMatrixTestDatabase();
eZDB::setInstance( $db );
expMatrixClient::$testSettings = array( 'UploadsPerHour' => 1 );

$key = "uploads/a_b/100%!_it's.txt";
$ok( 'a file nothing uses', expMatrixRename::references( $key ) === 0 );
expMatrixMigration::state();
expMatrixMigration::otherPolicies();
$read = count( $db->seen );
foreach ( $db->seen as $sql )
    echo "SQL $sql\n";
foreach ( $db->seen as $sql )
{
    $where = substr( $sql, (int)strpos( $sql, ' WHERE ' ) + 7 );
    $ok( 'portable: ' . substr( $sql, 0, 60 ), strpos( $sql, '\\' ) === false && !preg_match( "/`|\"|LIMIT|<> ''|!=|\\bAS id\\b/", $sql ) && ( strpos( $sql, 'LIKE' ) === false || strpos( $sql, "ESCAPE '!'" ) !== false ), $sql );
}
if ( class_exists( 'MongoDB\\BSON\\Regex' ) && class_exists( 'expMongoDB' ) )
{
    $driver = ( new ReflectionClass( 'expMongoDB' ) )->newInstanceWithoutConstructor();
    $parse = new ReflectionMethod( 'expMongoDB', 'parseWhereClause' );
    if ( PHP_VERSION_ID < 80100 )
        $parse->setAccessible( true );
    foreach ( $db->seen as $sql )
    {
        preg_match( '/\sFROM\s+(\w+)\s+WHERE\s+(.*)\z/s', $sql, $m );
        $filter = $parse->invoke( $driver, $m[2], $m[1] );
        $ok( 'MongoDB understands: ' . substr( $sql, 0, 60 ), is_array( $filter ) && $filter, json_encode( $filter ) );
        if ( strpos( $sql, 'LIKE' ) === false )
            continue;
        $regex = null;
        $values = array( $filter );
        while ( $values )
        {
            $value = array_pop( $values );
            if ( $value instanceof MongoDB\BSON\Regex )
                $regex = $value;
            elseif ( is_array( $value ) )
                $values = array_merge( $values, array_values( $value ) );
        }
        $match = function ( $text ) use ( $regex ) { return $regex && preg_match( '#' . $regex->getPattern() . '#' . $regex->getFlags(), $text ) === 1; };
        $ok( '... and finds this path, also with spaces around it, not a similar one', $match( $key ) && $match( "  $key " ) && !$match( str_replace( '_', 'X', $key ) ) && !$match( str_replace( '%', 'zz', $key ) ), $regex ? $regex->getPattern() : 'no LIKE' );
    }
}
else
    echo "NOT RUN the translation of the MongoDB driver: PHP has no mongodb extension here\n";
echo $failed ? "FAIL $failed of $count" : "PASS all $count", ' (PHP ' . PHP_VERSION . ")\n";
exit( $failed ? 1 : 0 );
