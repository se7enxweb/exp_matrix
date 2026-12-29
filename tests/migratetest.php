<?php
/**
 * The move from ezs3upload to Exponential Matrix, also when it fails half way, with and without transactions, and the way back.
 *
 * ONLY for a throwaway installation: it makes rows under the old names and puts a trigger on the table of the policies.
 *   php extension/exp_matrix/tests/migratetest.php --throwaway --allow-root-user
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require_once 'autoload.php';
$script = eZScript::instance( array( 'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
error_reporting( E_ALL );             // startup() leaves out what PHP calls deprecated
$options = $script->getOptions( '[throwaway][url:][public-url:][fake:]', '', array() );
$script->initialize();
require_once dirname( __DIR__ ) . '/classes/expmatrixmigration.php';
if ( !$options['throwaway'] || parse_url( (string)expMatrixClient::setting( 'Endpoint' ), PHP_URL_HOST ) !== '127.0.0.1' )
{
    fwrite( STDERR, "Only for a throwaway installation; see the head of this file\n" );
    $script->shutdown( 2 );
}
$count = $failed = 0;
$ok = function ( $what, $condition, $more = '' ) use ( &$count, &$failed ) {
    $count++;
    $failed += $condition ? 0 : 1;
    echo ( $condition ? 'PASS ' : 'FAIL ' ) . $what . ( $condition ? '' : ': ' . substr( preg_replace( '/\s+/', ' ', (string)$more ), 0, 400 ) ) . "\n";
};
$db = eZDB::instance();
$ini = eZINI::instance();
$run = bin2hex( random_bytes( 3 ) );
$admin = eZUser::fetchByName( 'admin' );
eZUser::setCurrentlyLoggedInUser( $admin, $admin->attribute( 'contentobject_id' ) );

/** A class with a file, one object */
$make = function ( $type ) use ( $run, $admin ) {
    $class = eZContentClass::create( $admin->attribute( 'contentobject_id' ), array( 'identifier' => "{$type}_$run", 'name' => $type, 'contentobject_name' => '<title>', 'version' => 0 ) );
    $class->store();
    $attributes = array();
    foreach ( array( array( 'title', 'ezstring' ), array( 'file', $type ) ) as $i => $row )
    {
        $a = eZContentClassAttribute::create( $class->attribute( 'id' ), $row[1], array( 'identifier' => $row[0], 'name' => $row[0], 'placement' => $i + 1, 'version' => 0 ) );
        $a->dataType()->initializeClassAttribute( $a );
        $attributes[] = $a;
    }
    $class->storeDefined( $attributes );
    eZContentClassClassGroup::create( $class->attribute( 'id' ), 0, 1, 'Content' )->store();
    eZContentFunctions::createAndPublishObject( array( 'creator_id' => 14, 'class_identifier' => "{$type}_$run", 'parent_node_id' => 2, 'attributes' => array( 'title' => $type, 'file' => 'a/b.pdf' ) ) );
};
$make( 'ezs3upload' );
$make( 'expmatrix' );
$workflow = eZWorkflow::create( 14 );
$workflow->store();
foreach ( array( 'event_ezs3uploadrename', 'event_expmatrixrename' ) as $type )
    eZWorkflowEvent::create( $workflow->attribute( 'id' ), $type )->store();
$role = eZRole::create( "Old $run" );
$role->store();
foreach ( array( array( 'exps3upload', 'download' ), array( 'exps3upload', 'anypath' ), array( 'exps3upload', '*' ), array( 'expmatrix', 'download' ), array( 'expmatrix', 'read' ) ) as $policy )
    $role->appendPolicy( $policy[0], $policy[1] );

/** Everything the move may touch, as text */
$all = function () use ( $db ) {
    $text = array();
    foreach ( array( 'ezcontentclass_attribute' => 'id, version, data_type_string', 'ezcontentobject_attribute' => 'id, version, data_type_string', 'ezworkflow_event' => 'id, version, workflow_type_string', 'ezpolicy' => 'id, module_name, function_name' ) as $table => $columns )
        foreach ( $db->arrayQuery( "SELECT $columns FROM $table ORDER BY " . ( strpos( $columns, 'version' ) ? 'id, version' : 'id' ) ) as $row )
            $text[] = $table . ' ' . implode( ' ', array_filter( $row, 'is_string', ARRAY_FILTER_USE_KEY ) );
    return $text;
};
$apply = function ( $back = false ) {
    try
    {
        expMatrixMigration::apply( $back );
        return '';
    }
    catch ( RuntimeException $e )
    {
        return $e->getMessage();
    }
};
$stop = function ( $on ) use ( $db ) {
    $statements = array(
        'sqlite' => array( "CREATE TRIGGER expmatrix_stop BEFORE UPDATE ON ezpolicy BEGIN SELECT RAISE( ABORT, 'stopped by the test' ); END", 'DROP TRIGGER expmatrix_stop' ),
        'mysql' => array( "CREATE TRIGGER expmatrix_stop BEFORE UPDATE ON ezpolicy FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'stopped by the test'", 'DROP TRIGGER expmatrix_stop' ),
        'postgresql' => array( "CREATE OR REPLACE FUNCTION expmatrix_stop() RETURNS trigger AS 'BEGIN RAISE EXCEPTION ''stopped by the test''; END' LANGUAGE plpgsql", 'DROP TRIGGER expmatrix_stop ON ezpolicy' ) )[$db->databaseName()];
    if ( $on )
    {
        $db->query( $statements[0] );
        if ( $db->databaseName() === 'postgresql' )
            $db->query( 'CREATE TRIGGER expmatrix_stop BEFORE UPDATE ON ezpolicy FOR EACH ROW EXECUTE PROCEDURE expmatrix_stop()' );
    }
    else
        $db->query( $statements[1] );
};

$before = $all();
$others = method_exists( 'expMatrixMigration', 'otherPolicies' ) ? implode( "\n", expMatrixMigration::otherPolicies() ) : '';
$ok( 'policies that allow more are listed with their role', strpos( $others, "Old $run" ) !== false && strpos( $others, 'exps3upload/anypath' ) !== false && strpos( $others, 'exps3upload/*' ) !== false && strpos( $others, 'exps3upload/download' ) === false, $others );
$ok( 'the way back before the move changes nothing', $apply( true ) === '' && $all() === $before );

// ---- it fails half way
$stop( true );
$why = $apply();
$ok( 'fails half way, with transactions: nothing is changed, and it says so', $all() === $before && strpos( $why, 'Nothing was changed' ) !== false, $why );
$ini->setVariable( 'DatabaseSettings', 'Transactions', 'disabled' );
$why = $apply();
$ok( 'fails half way, without transactions: says what is changed, not that nothing is', $all() !== $before && strpos( $why, 'Nothing was changed' ) === false && strpos( $why, 'class attributes' ) !== false && strpos( $why, 'Run it again' ) !== false, $why );
$stop( false );
$ok( '... the way back takes the part back', $apply( true ) === '' && $all() === $before, implode( '|', array_diff( $all(), $before ) ) );
$stop( true );
$apply();
$stop( false );
$ini->setVariable( 'DatabaseSettings', 'Transactions', 'enabled' );
$ok( '... or it is run again and goes on', $apply() === '' );

// ---- moved
$after = $all();
$ok( 'the old names are gone, except the policies that allow more', count( preg_grep( '/ezs3upload|exps3upload/', $after ) ) === 2 && count( preg_grep( '/exps3upload (anypath|\*)$/', $after ) ) === 2, implode( '|', preg_grep( '/s3upload/', $after ) ) );
$ok( 'no role has got more rights', count( preg_grep( '/^ezpolicy .* expmatrix (\*|manage|upload|anypath)$/', $after ) ) === 0 );
$ok( 'a second time changes nothing', $apply() === '' && $all() === $after );
$ok( 'the way back: exactly as before, content made as expmatrix stays expmatrix', $apply( true ) === '' && $all() === $before, implode( '|', array_diff( $all(), $before ) ) );
$ok( 'the way back a second time changes nothing', $apply( true ) === '' && $all() === $before );
$ok( 'and there again', $apply() === '' && $all() === $after );
$answer = array();
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( dirname( __DIR__ ) . '/bin/php/migrate.php' ) . ' --allow-root-user 2>&1', $answer, $code );
$ok( 'the command names the policies that are left', $code === 0 && strpos( implode( "\n", $answer ), 'exps3upload/anypath' ) !== false, implode( "\n", $answer ) );

echo $failed ? "FAIL $failed of $count" : "PASS all $count", ' (PHP ' . PHP_VERSION . ', ' . $db->databaseName() . ")\n";
$script->shutdown( $failed ? 1 : 0 );
