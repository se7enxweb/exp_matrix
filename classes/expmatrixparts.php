<?php
/**
 * File containing the expMatrixParts class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixmanager.php';

/**
 * Large files in parts: the browser sends part after part, S3 puts them together at the end, and only then is there a file.
 *
 * The browser gets a ticket: key, number of the upload, size, size of a part, time, and a proof that only this site can make, for this
 * user and for DAYS days. Each call asks for the proof, the policy and the write lock again. What was begun is remembered in ezsite_data,
 * so that several web servers know it and cleanUp() can give up what was left behind; uploads of others are never listed or touched.
 */
class expMatrixParts
{
    const DAYS = 7;
    const SMALLEST = 5242880;           // S3 takes no smaller part, except the last one
    const USUAL = 8388608;
    const MOST = 10000;
    const ROW = 'expmatrix_parts_';

    /** @return int bytes of one part for a file of this size; 0: the limits of PHP are too low for parts */
    public static function partSize( $size = 0 )
    {
        $limit = expMatrixFiles::phpLimit() - 65536;        // the other fields of the form
        if ( $limit < self::SMALLEST )
            return 0;
        $part = max( self::USUAL, (int)ceil( $size / self::MOST / 1048576 ) * 1048576 );
        return $part <= $limit ? $part : ( $limit * self::MOST >= $size ? $limit : 0 );
    }

    /** @return int the largest file the queue takes: in parts when that is possible, else what fits through a form */
    public static function maxSize( $classMegabytes = 0 )
    {
        return self::partSize() ? expMatrixFiles::maxSize( $classMegabytes ) : expMatrixFiles::maxFormSize( $classMegabytes );
    }

    /** @return array the ticket */
    public static function begin( expMatrixManager $manager, expMatrixClient $client, $folder, $name, $size, $classMegabytes = 0 )
    {
        self::cleanUp( $client, 3 );
        $key = $folder . expMatrixFiles::cleanName( $name );
        $manager->assertUpload( $key );
        expMatrixManager::assertNotHeld( $key );
        $part = self::partSize( $size );
        if ( $size < 1 || $size > self::maxSize( $classMegabytes ) || !$part )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'The file is too large.' ) );
        $upload = $client->beginParts( $key, expMatrixFiles::storedType( $key ) );
        $time = time();
        if ( !self::remember( $upload, array( 'key' => $key, 'time' => $time ) ) )
        {
            $client->dropParts( $key, $upload );        // not remembered: nobody would ever clean it up
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'The upload could not begin. Try again.' ) );
        }
        return array( 'key' => $key, 'upload' => $upload, 'size' => $size, 'part' => $part, 'time' => $time, 'proof' => $client->partsProof( $key, $upload, $size, $part, self::user(), $time ) );
    }

    /** @throws RuntimeException unless the ticket is one of this site for this user, not too old, and the user may still write there */
    private static function check( expMatrixManager $manager, expMatrixClient $client, array $ticket )
    {
        $proof = $client->partsProof( $ticket['key'], $ticket['upload'], $ticket['size'], $ticket['part'], self::user(), $ticket['time'] );
        if ( !hash_equals( $proof, $ticket['proof'] ) || $ticket['time'] < time() - self::DAYS * 86400 )
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'This upload is not known, or it is too old. Begin it again.' ) );
        $manager->assertUpload( $ticket['key'] );
    }

    /** One part. Its size is known beforehand, so a part that was cut off never counts */
    public static function part( expMatrixManager $manager, expMatrixClient $client, array $ticket, $number, $file )
    {
        self::check( $manager, $client, $ticket );
        if ( is_object( $file ) )
            clearstatcache( true, $file->attribute( 'filename' ) );        // a long-running PHP process may remember the size of an earlier file of this name
        $last = (int)ceil( $ticket['size'] / $ticket['part'] );
        $expected = $number === $last ? $ticket['size'] - ( $last - 1 ) * $ticket['part'] : $ticket['part'];
        if ( $number < 1 || $number > $last || !is_object( $file ) || filesize( $file->attribute( 'filename' ) ) !== $expected )
            throw new expMatrixException( 'a part of another size than announced cannot be reached' );       // the browser sends it again
        $client->putPart( $ticket['key'], $ticket['upload'], $number, $file->attribute( 'filename' ) );
        return array( 'number' => $number );
    }

    /** @return array parts: the numbers S3 has; gone: S3 does not know this upload any more */
    public static function there( expMatrixManager $manager, expMatrixClient $client, array $ticket )
    {
        self::check( $manager, $client, $ticket );
        $parts = $client->parts( $ticket['key'], $ticket['upload'] );
        if ( $parts === null && self::isFinished( $client, $ticket ) )
            return array( 'key' => $ticket['key'] );
        return array( 'parts' => array_keys( (array)$parts ), 'gone' => $parts === null );
    }

    /** Puts the parts together. The list comes from S3, and the client refuses it unless the sizes add up */
    public static function end( expMatrixManager $manager, expMatrixClient $client, array $ticket )
    {
        self::check( $manager, $client, $ticket );
        $parts = $client->parts( $ticket['key'], $ticket['upload'] );
        if ( $parts === null )
        {
            // the end was carried out before, but its answer was lost
            if ( self::isFinished( $client, $ticket ) )
                return array( 'key' => $ticket['key'] );
            throw new RuntimeException( ezpI18n::tr( 'extension/exp_matrix', 'This upload is not known, or it is too old. Begin it again.' ) );
        }
        try
        {
            expMatrixManager::assertNotHeld( $ticket['key'] );
        }
        catch ( RuntimeException $e )
        {
            if ( expMatrixFiles::isTaken( $e ) )
                self::giveUp( $client, $ticket['key'], $ticket['upload'] );
            throw $e;
        }
        self::remember( $ticket['upload'], array( 'key' => $ticket['key'], 'time' => $ticket['time'], 'etag' => expMatrixClient::partsEtag( $parts ) ) );
        try
        {
            $client->endParts( $ticket['key'], $ticket['upload'], $parts, $ticket['size'] );
        }
        catch ( expMatrixException $e )
        {
            if ( !expMatrixFiles::isTaken( $e ) )
                throw $e;
            if ( self::isFinished( $client, $ticket ) )
            {
                // somebody else has just sent the same content under this name: one file is enough
                try
                {
                    $client->dropParts( $ticket['key'], $ticket['upload'] );
                }
                catch ( RuntimeException $problem )       // it is still remembered: cleanUp() does it later
                {
                    eZDebug::writeWarning( $problem->getMessage(), __METHOD__ );
                }
                return array( 'key' => $ticket['key'] );
            }
            self::giveUp( $client, $ticket['key'], $ticket['upload'] );
            throw $e;
        }
        $manager->audit( 'upload', $ticket['key'] );
        return array( 'key' => $ticket['key'] );
    }

    public static function drop( expMatrixManager $manager, expMatrixClient $client, array $ticket )
    {
        self::check( $manager, $client, $ticket );
        self::giveUp( $client, $ticket['key'], $ticket['upload'] );
        return array( 'dropped' => true );
    }

    /**
     * Gives up uploads that were begun here more than DAYS days ago.
     *
     * @return int how many
     */
    public static function cleanUp( expMatrixClient $client, $most = 1000 )
    {
        $done = 0;
        $rows = eZDB::instance()->arrayQuery( "SELECT name, value FROM ezsite_data WHERE name LIKE '" . str_replace( '_', '!_', self::ROW ) . "%' ESCAPE '!'" );
        foreach ( is_array( $rows ) ? $rows : array() as $row )
        {
            $known = json_decode( (string)$row['value'], true );
            if ( !isset( $known['time'], $known['key'], $known['upload'] ) || $known['time'] >= time() - self::DAYS * 86400 )
                continue;
            if ( $done++ >= $most )
                break;
            try
            {
                self::giveUp( $client, $known['key'], $known['upload'] );
            }
            catch ( RuntimeException $e )       // S3 does not answer, or the key is outside of WritePrefix by now: the next time
            {
                eZDebug::writeWarning( $e->getMessage(), __METHOD__ );
            }
        }
        return min( $done, $most );
    }

    private static function giveUp( expMatrixClient $client, $key, $upload )
    {
        $client->dropParts( $key, $upload );
        eZDB::instance()->query( "DELETE FROM ezsite_data WHERE name = '" . self::row( $upload ) . "'" );
    }

    /** @return bool whether the file is there and is the one these parts made, by the ETag that was worked out before the end */
    private static function isFinished( expMatrixClient $client, array $ticket )
    {
        $rows = eZDB::instance()->arrayQuery( "SELECT value FROM ezsite_data WHERE name = '" . self::row( $ticket['upload'] ) . "'" );
        $known = $rows ? json_decode( (string)$rows[0]['value'], true ) : null;
        $file = !empty( $known['etag'] ) ? $client->head( $ticket['key'] ) : null;
        return $file !== null && $file['own'] && $file['size'] === $ticket['size'] && trim( $file['etag'], '"' ) === $known['etag'];
    }

    private static function remember( $upload, array $facts )
    {
        $db = eZDB::instance();
        $value = $db->escapeString( json_encode( $facts + array( 'upload' => $upload ), JSON_UNESCAPED_SLASHES ) );
        $rows = $db->arrayQuery( "SELECT name FROM ezsite_data WHERE name = '" . self::row( $upload ) . "'" );
        return (bool)$db->query( $rows ? "UPDATE ezsite_data SET value = '$value' WHERE name = '" . self::row( $upload ) . "'"
                                       : "INSERT INTO ezsite_data ( name, value ) VALUES ( '" . self::row( $upload ) . "', '$value' )" );
    }

    private static function row( $upload )
    {
        return self::ROW . substr( hash( 'sha256', $upload ), 0, 32 );
    }

    private static function user()
    {
        return (int)eZUser::currentUser()->attribute( 'contentobject_id' );
    }
}
