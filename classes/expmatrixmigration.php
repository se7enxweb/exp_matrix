<?php
/**
 * File containing the expMatrixMigration class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixfiles.php';

/**
 * Moves the content of a site from the names of the extension ezs3upload to those of Exponential Matrix, and back.
 * Files in the bucket and settings files are not touched. Every step can be run twice.
 *
 * What was moved is written down in ezsite_data first, so the way back takes only that, not what was made with the new names.
 */
class expMatrixMigration
{
    const RECORD = 'expmatrix_migration';

    /** table, column, old name, new name, the column that is written down, a condition. Of the policies only the one with the same meaning */
    const NAMES = array(
        'class attributes' => array( 'ezcontentclass_attribute', 'data_type_string', 'ezs3upload', 'expmatrix', 'id', '' ),
        'object attributes' => array( 'ezcontentobject_attribute', 'data_type_string', 'ezs3upload', 'expmatrix', 'contentclassattribute_id', '' ),
        'workflow events' => array( 'ezworkflow_event', 'workflow_type_string', 'event_ezs3uploadrename', 'event_expmatrixrename', 'id', '' ),
        'policies' => array( 'ezpolicy', 'module_name', 'exps3upload', 'expmatrix', 'id', " AND function_name = 'download'" ) );

    /** @return array what => array( rows to move there, rows to move back ) */
    public static function state()
    {
        $record = self::record();
        $state = array();
        foreach ( self::NAMES as $what => $name )
        {
            $count = 0;
            foreach ( self::conditions( $what, true, $record ) as $condition )
                $count += (int)self::rows( "SELECT COUNT(*) AS n FROM $name[0] WHERE $condition" )[0]['n'];
            $state[$what] = array( (int)self::rows( "SELECT COUNT(*) AS n FROM $name[0] WHERE " . self::conditions( $what, false, $record )[0] )[0]['n'], $count );
        }
        return $state;
    }

    /** @return string[] policies of the old module that are not moved, because they allow more or something else: an administrator decides */
    public static function otherPolicies()
    {
        $list = array();
        foreach ( self::rows( "SELECT id, role_id, function_name FROM ezpolicy WHERE module_name = 'exps3upload'" ) as $row )
        {
            if ( $row['function_name'] === 'download' )
                continue;
            $role = eZRole::fetch( $row['role_id'] );
            $list[] = 'role "' . ( $role ? $role->attribute( 'name' ) : $row['role_id'] ) . '": exps3upload/' . $row['function_name'] . ' (policy ' . (int)$row['id'] . ')';
        }
        return $list;
    }

    /**
     * @param bool $back to the names of ezs3upload
     * @throws RuntimeException says whether something was changed
     */
    public static function apply( $back = false )
    {
        $db = eZDB::instance();
        $before = self::state();
        $record = self::record();
        $step = 'the record of what is moved';
        $done = false;
        $db->setErrorHandling( eZDB::ERROR_HANDLING_EXCEPTIONS );      // else a failed statement in a transaction ends the script
        try
        {
            $db->begin();
            if ( !$back )
            {
                foreach ( self::NAMES as $what => $name )
                    foreach ( self::rows( "SELECT DISTINCT $name[4] FROM $name[0] WHERE " . self::conditions( $what, false, $record )[0] ) as $row )
                        $record[$what][] = (int)$row[$name[4]];
                self::writeRecord( array_map( function ( $ids ) { return array_values( array_unique( $ids ) ); }, $record ) );
            }
            foreach ( self::NAMES as $what => $name )
            {
                $step = $what;
                foreach ( self::conditions( $what, $back, $record ) as $condition )
                    if ( !$db->query( "UPDATE $name[0] SET $name[1] = '" . $name[$back ? 2 : 3] . "' WHERE $condition" ) )
                        throw new RuntimeException( 'the database refused it' );
            }
            $step = $back ? 'the record of what is moved' : 'the end of the transaction';
            if ( $back )
                self::writeRecord( array() );
            $done = $db->commit();
        }
        catch ( Exception $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            if ( $db->transactionCounter() > 0 )        // some drivers have rolled back already
                $db->rollback();
        }
        finally
        {
            $db->setErrorHandling( eZDB::ERROR_HANDLING_STANDARD );
        }
        if ( !$done )
            throw new RuntimeException( "$step could not be moved. " . self::whatChanged( $before, $back ) );
        eZCache::clearByID( array( 'classid', 'sortkey', 'content', 'template-block', 'user_info_cache' ) );
    }

    /** Not every database has transactions, and they can be switched off: look instead of promising */
    private static function whatChanged( array $before, $back )
    {
        try
        {
            $after = self::state();
        }
        catch ( RuntimeException $e )
        {
            return 'The database does not answer: it is not known whether something was changed. Look with exp:matrix:migrate';
        }
        if ( $after === $before )
            return 'Nothing was changed';
        $changed = array();
        foreach ( $after as $what => $count )
            if ( $count !== $before[$what] )
                $changed[] = $what;
        return 'A part was changed and stays changed (this database did not take it back): ' . implode( ', ', $changed )
            . '. The site works with both names. Run it again, or undo the part with ' . ( $back ? '--apply' : '--back --apply' );
    }

    /** @return string[] conditions for the rows to move; the way back: only what is written down */
    private static function conditions( $what, $back, array $record )
    {
        $name = self::NAMES[$what];
        if ( !$back )
            return array( "$name[1] = '$name[2]'$name[5]" );
        $conditions = array();
        foreach ( array_chunk( $record[$what], 500 ) as $ids )
            $conditions[] = "$name[1] = '$name[3]'$name[5] AND $name[4] IN ( " . implode( ', ', array_map( 'intval', $ids ) ) . ' )';
        return $conditions;
    }

    /** @return array what => ids that were moved */
    private static function record()
    {
        $row = eZSiteData::fetchByName( self::RECORD );
        $record = $row ? json_decode( (string)$row->attribute( 'value' ), true ) : array();
        return array_map( function ( $ids ) { return is_array( $ids ) ? $ids : array(); }, array_intersect_key( (array)$record, self::NAMES ) ) + array_fill_keys( array_keys( self::NAMES ), array() );
    }

    private static function writeRecord( array $record )
    {
        $row = eZSiteData::fetchByName( self::RECORD );
        if ( !$row )
            $row = eZSiteData::create( self::RECORD, '' );
        $row->setAttribute( 'value', json_encode( (object)$record ) );
        $row->store();
        if ( self::record() !== $record + array_fill_keys( array_keys( self::NAMES ), array() ) )
            throw new RuntimeException( 'the record was not stored' );
    }

    private static function rows( $sql )
    {
        $rows = eZDB::instance()->arrayQuery( $sql );
        if ( !is_array( $rows ) )
            throw new RuntimeException( 'the database cannot be read' );
        return $rows;
    }

    /** @return string a warning when the extension ezs3upload is active as well, or '' */
    public static function conflict()
    {
        return in_array( 'ezs3upload', eZExtension::activeExtensions(), true ) && is_dir( eZExtension::baseDirectory() . '/ezs3upload' )
            ? ezpI18n::tr( 'extension/exp_matrix', 'The extension ezs3upload is active as well. Deactivate it: Exponential Matrix takes its place, reads its settings and shows its content.' ) : '';
    }
}
