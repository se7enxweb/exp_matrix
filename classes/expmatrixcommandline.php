<?php
/**
 * File containing the expMatrixCommandLine class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

/** Tells a command on the server from a web request. Needs nothing else, so commands ask it before they load anything. */
final class expMatrixCommandLine
{
    /**
     * PHP_SAPI alone does not say it: an application server written in PHP (Exponential Velocity) answers web requests in
     * processes of the command line.
     *
     * @return bool
     */
    public static function is()
    {
        return PHP_SAPI === 'cli' && !isset( $_SERVER['REQUEST_METHOD'] ) && !class_exists( 'Q_WebServer', false )
            && !( class_exists( 'expKernelServices' ) && expKernelServices::persistentWorker() );
    }

    /**
     * Asks a yes or no question at the terminal. Without one (ssh with a command, cron, a pipe) nobody can answer, and reading would wait
     * for ever: then nothing is asked.
     *
     * @return bool|null null when nobody can be asked
     */
    public static function confirm( $question )
    {
        if ( !defined( 'STDIN' ) || !stream_isatty( STDIN ) )
            return null;
        fwrite( STDOUT, $question );
        return strtolower( trim( (string)fgets( STDIN ) ) ) === 'yes';
    }

    /**
     * The extension may lie in the installation without being used. Every command that needs the bucket asks this first.
     *
     * @return string why nothing can be done, '' when a bucket is named
     */
    public static function notSetUp()
    {
        if ( trim( (string)expMatrixClient::setting( 'Bucket' ) ) !== '' )
            return '';
        return 'Exponential Matrix is not set up here: no bucket is named in settings/override/expmatrix.ini.append.php'
             . ( in_array( 'exp_matrix', eZExtension::activeExtensions(), true ) ? '' : ', and the extension is not active' ) . '. The steps are in extension/exp_matrix/INSTALL.md. Nothing was done.';
    }

    /**
     * Whether what a command stores is taken without a question: nobody is signed in, or an administrator (full access).
     * A program that runs for a limited user, such as an MCP server on stdin and stdout, is asked like the web.
     *
     * @return bool
     */
    public static function trusted()
    {
        if ( !self::is() )
            return false;
        $user = eZUser::currentUser();
        return !$user->isRegistered() || $user->hasAccessTo( '*', '*' )['accessWord'] === 'yes';
    }
}
