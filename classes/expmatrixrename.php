<?php
/**
 * File containing the expMatrixRename class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixfiles.php';

/**
 * Renames files in the bucket after their path was changed in the content, without losing one: the file is copied to
 * the new name, the copy is checked, the old file stays. When the new name cannot be filled, the content goes back to
 * the old one, so its link keeps working.
 *
 * expmatrix.ini [MatrixSettings] DeleteAfterRename=enabled deletes the old file, but only one this extension has put there and
 * only when no attribute of any object, version or language points to it any more.
 */
class expMatrixRename
{
    const COPIED = 'copied';
    const EXISTS = 'exists';    // the new name is a file already: it was uploaded or chosen, nothing to copy
    const MISSING = 'missing';  // neither the old nor the new name is a file
    const FAILED = 'failed';

    /** @return string why a file cannot be renamed at all, '' when it can */
    public static function refusal( expMatrixLock $lock, $old, $new = null )
    {
        if ( !$lock->writable() )
            return 'writing to the bucket is switched off';
        if ( $lock->mode() === expMatrixLock::PREFIX )
            foreach ( $new === null ? array( $old ) : array( $old, $new ) as $key )
                if ( strncmp( $key, $lock->prefix(), strlen( $lock->prefix() ) ) !== 0 )
                    return 'only files below ' . $lock->prefix() . ' can be renamed';
        return '';
    }

    /**
     * What an editor should know before changing the path: a sentence, '' when the published file can be renamed.
     * Asks the settings only, not S3.
     */
    public static function editorNote( $attribute )
    {
        $object = $attribute->attribute( 'object' );
        if ( !$object || !$object->attribute( 'current_version' ) || $object->attribute( 'status' ) != eZContentObject::STATUS_PUBLISHED )
            return '';
        $map = $object->fetchDataMap( false, $attribute->attribute( 'language_code' ) );
        $identifier = $attribute->attribute( 'contentclass_attribute_identifier' );
        $old = isset( $map[$identifier] ) ? trim( (string)$map[$identifier]->attribute( 'data_text' ) ) : '';
        try
        {
            if ( $old === '' || self::refusal( expMatrixClient::instance()->lock(), $old ) === '' )
                return '';
        }
        catch ( expMatrixException $e )
        {
            return '';
        }
        return ezpI18n::tr( 'extension/exp_matrix', 'This file cannot be renamed: it is outside of the folder this site may write to. You can choose or upload another file. If you only change the path, publishing works and the file keeps its old path.' );
    }

    /** @return array state (a constant above), reason, size */
    public static function move( expMatrixClient $client, $old, $new )
    {
        try
        {
            $target = $client->head( $new );
            if ( $target !== null )
                return array( 'state' => self::EXISTS, 'reason' => '', 'size' => $target['size'] );
            $source = $client->head( $old );
            if ( $source === null )
                return array( 'state' => self::MISSING, 'reason' => 'the old file does not exist', 'size' => 0 );
        }
        catch ( RuntimeException $e )
        {
            // S3 gave no answer: nothing is known, so nothing is changed
            return array( 'state' => self::MISSING, 'reason' => $e->getMessage(), 'size' => 0 );
        }
        $refusal = expMatrixFiles::nameAllowed( expMatrixFiles::baseName( $new ) ) ? self::refusal( $client->lock(), $old, $new ) : 'files of this type are not accepted';
        if ( $refusal !== '' )
            return array( 'state' => self::FAILED, 'reason' => $refusal, 'size' => $source['size'] );
        try
        {
            $copy = $client->copy( $old, $new );
            return array( 'state' => self::COPIED, 'reason' => '', 'size' => $copy['size'] );
        }
        catch ( RuntimeException $e )
        {
            return array( 'state' => self::FAILED, 'reason' => $e->getMessage(), 'size' => $source['size'] );
        }
    }

    /**
     * Compares the published version of an object with the one before, in every language.
     *
     * @return array one line of text per file that was looked at
     */
    public static function run( eZContentObject $object )
    {
        $flagIdentifier = (string)expMatrixClient::setting( 'RenameAttributeIdentifier', 'aws_s3_renamed' );
        $current = (int)$object->attribute( 'current_version' );
        $previous = self::previousVersion( $object, $current );
        if ( !$previous )
            return array();

        $lines = array();
        $done = array();
        foreach ( $object->availableLanguages() as $language )
        {
            $map = $object->fetchDataMap( $current, $language );
            $oldMap = $object->fetchDataMap( $previous, $language );
            foreach ( expMatrixFiles::matrixAttributes( $map ) as $identifier => $attribute )
            {
                if ( !isset( $oldMap[$identifier] ) )
                    continue;
                $new = trim( (string)$attribute->attribute( 'data_text' ) );
                $old = trim( (string)$oldMap[$identifier]->attribute( 'data_text' ) );
                if ( $new === '' || $old === '' || $new === $old )
                    continue;

                // The old path was never checked, so its file may be somebody else's: it is not copied, and nothing is confirmed
                if ( expMatrixFiles::notConfirmed( $oldMap[$identifier] ) )
                {
                    $line = 'object ' . $object->attribute( 'id' ) . " $language: \"$old\" -> \"$new\": nothing done (the old path was not checked when it was entered)";
                    eZDebug::writeWarning( $line, __METHOD__ );
                    eZLog::write( $line, 'expmatrix.log' );
                    $lines[] = $line;
                    continue;
                }

                if ( !isset( $done["$old\n$new"] ) )
                    $done["$old\n$new"] = self::move( expMatrixClient::instance(), $old, $new );
                $result = $done["$old\n$new"];
                if ( $result['state'] === self::EXISTS && expMatrixFiles::notConfirmed( $attribute ) )
                    $result = array( 'state' => self::FAILED, 'reason' => 'another file has this name by now', 'size' => (int)$oldMap[$identifier]->attribute( 'data_float' ) );
                $line = 'object ' . $object->attribute( 'id' ) . " $language: \"$old\" -> \"$new\": " . $result['state'] . ( $result['reason'] !== '' ? ' (' . $result['reason'] . ')' : '' );

                if ( $result['state'] === self::COPIED || $result['state'] === self::EXISTS )
                {
                    expMatrixFiles::confirm( $attribute, $result['size'] );
                    $attribute->store();
                    if ( isset( $map[$flagIdentifier] ) && $map[$flagIdentifier]->attribute( 'data_type_string' ) === 'ezboolean' )
                    {
                        $map[$flagIdentifier]->setAttribute( 'data_int', 1 );
                        $map[$flagIdentifier]->store();
                    }
                    if ( $result['state'] === self::COPIED )
                        $line .= self::removeOld( $old );
                }
                elseif ( $result['state'] === self::FAILED )
                {
                    $attribute->setAttribute( 'data_text', $old );
                    expMatrixFiles::confirm( $attribute, $result['size'] );
                    $attribute->store();
                    $line .= '; the content points to the old file again';
                }
                if ( $result['state'] === self::FAILED || $result['state'] === self::MISSING )
                    eZDebug::writeError( $line, __METHOD__ );
                eZLog::write( $line, 'expmatrix.log' );
                $lines[] = $line;
            }
        }
        if ( $lines )
            eZContentCacheManager::clearContentCacheIfNeeded( $object->attribute( 'id' ) );
        return $lines;
    }

    /**
     * run() for the objects below a node that were modified since $since.
     *
     * @param callable $output gets each line
     * @return int objects looked at
     */
    public static function runSubtree( $parentNodeID, $since, $output )
    {
        $only = (string)expMatrixClient::setting( 'ClassIdentifier', '' );
        $rows = eZDB::instance()->arrayQuery( 'SELECT DISTINCT c.identifier FROM ezcontentclass c, ezcontentclass_attribute a WHERE a.contentclass_id=c.id AND a.version=0 AND c.version=0 AND a.' . expMatrixFiles::typeCondition() );
        $classes = array_column( (array)$rows, 'identifier' );
        if ( $only !== '' )
            $classes = array_values( array_intersect( $classes, array( $only ) ) );
        if ( !$classes )
        {
            $output( $only !== '' ? "The class $only (expmatrix.ini ClassIdentifier) has no file attribute" : 'No content class has a file attribute' );
            return 0;
        }
        $nodes = eZContentObjectTreeNode::subTreeByNodeID( array( 'ClassFilterType' => 'include', 'ClassFilterArray' => $classes, 'AttributeFilter' => array( 'and', array( 'modified', '>=', (int)$since ) ),
                                                                  'SortBy' => array( 'modified', false ), 'MainNodeOnly' => true, 'IgnoreVisibility' => true,
                                                                  'Limitation' => array() ), (int)$parentNodeID );
        foreach ( (array)$nodes as $node )
            foreach ( self::run( $node->attribute( 'object' ) ) as $line )
                $output( $line );
        return count( (array)$nodes );
    }

    /** @return int attributes, of every object, version and language, that hold this path */
    public static function references( $key )
    {
        $rows = self::usage( $key );
        return $rows === null ? PHP_INT_MAX : count( $rows );       // not known: treated as in use
    }

    /** @return array|null rows of id, version, contentobject_id, language_code that hold this path; null: not known */
    public static function usage( $key )
    {
        $db = eZDB::instance();
        $from = ' FROM ezcontentobject_attribute WHERE ' . expMatrixFiles::typeCondition() . ' AND ' . expMatrixFiles::contains( 'data_text', $key );
        try
        {
            $rows = $db->arrayQuery( "SELECT id, version, contentobject_id, language_code, data_text$from" );
            // A failed query can look like "no rows"; a count always has one
            $count = $rows ? array() : $db->arrayQuery( "SELECT COUNT(*) AS n$from" );
        }
        catch ( Exception $e )          // the MySQL driver of PHP throws
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return null;
        }
        if ( !is_array( $rows ) || ( !$rows && ( !isset( $count[0]['n'] ) || (int)$count[0]['n'] !== 0 ) ) )
            return null;
        // compared again here: only the whole path counts, with or without spaces around it (a link leaves them out), and a
        // collation may take upper and lower case as the same
        return array_values( array_filter( $rows, function ( $row ) use ( $key ) { return in_array( $key, array( (string)$row['data_text'], trim( (string)$row['data_text'] ) ), true ); } ) );
    }

    /**
     * Points all content, every version, from one path to another. A mark (expMatrixFiles::store()) stays.
     *
     * @return int attributes changed
     */
    public static function repoint( $old, $new, $size )
    {
        $objects = array();
        $rows = (array)self::usage( $old );
        foreach ( $rows as $row )
        {
            $attribute = eZContentObjectAttribute::fetch( $row['id'], $row['version'] );
            if ( !$attribute )
                continue;
            $attribute->setAttribute( 'data_text', $new );
            expMatrixFiles::setSize( $attribute, $size );
            $attribute->store();
            $objects[$row['contentobject_id']] = true;
        }
        foreach ( array_keys( $objects ) as $id )
            eZContentCacheManager::clearContentCacheIfNeeded( $id );
        return count( $rows );
    }

    /** @return string what became of the old file, for the log */
    public static function removeOld( $old )
    {
        if ( expMatrixClient::setting( 'DeleteAfterRename', 'disabled' ) !== 'enabled' )
            return '; the old file stays';
        if ( self::references( $old ) > 0 )
            return '; the old file stays, a version still points to it';
        try
        {
            return expMatrixClient::instance()->delete( $old ) ? '; the old file is deleted' : '';
        }
        catch ( RuntimeException $e )
        {
            return '; the old file stays (' . $e->getMessage() . ')';
        }
    }

    private static function previousVersion( eZContentObject $object, $current )
    {
        $previous = 0;
        foreach ( $object->versions() as $version )
        {
            $number = (int)$version->attribute( 'version' );
            if ( $number < $current && $number > $previous && $version->attribute( 'status' ) == eZContentObjectVersion::STATUS_ARCHIVED )
                $previous = $number;
        }
        return $previous;
    }
}
