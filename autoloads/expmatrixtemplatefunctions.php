<?php
/**
 * File containing the expMatrixTemplateFunctions class.
 *
 * @copyright Copyright (C) 1999 - 2015 Brookins Consulting. All rights reserved.
 * @copyright Copyright (C) 2013 - 2015 Think Creative. All rights reserved.
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__ ) . '/classes/expmatrixrename.php';
require_once dirname( __DIR__ ) . '/classes/expmatrixpanel.php';

/**
 * Template operators
 *
 * {$attribute|expmatrix_link}        the address of the file for a page: expmatrix/download (DownloadLinks=signed) or the bucket's
 * {$attribute|expmatrix_edit_info}   what the edit form shows: panel (the file manager), max_size, browser_upload, writable, note
 * {$path|expmatrix_signed_url}        a signed address, only below a folder of expmatrix.ini SignedUrlFolders[]; it ends after
 *                                    SignedLinkSeconds, so not in a cache-block. {$attribute|expmatrix_signed_url} is expmatrix_link
 *
 * aws_s3_policydoc64, aws_s3_sigpolicydoc and is_mac_user are names of the extension ezs3upload, for override templates
 * of a site. The first two signed uploads to any key of the bucket; they give an empty string now.
 */
class expMatrixTemplateFunctions
{
    function operatorList()
    {
        return array( 'expmatrix_link', 'expmatrix_edit_info', 'expmatrix_signed_url', 'aws_s3_sigpolicydoc', 'aws_s3_policydoc64', 'is_mac_user' );
    }

    function namedParameterPerOperator()
    {
        return true;
    }

    function namedParameterList()
    {
        return array( 'aws_s3_sigpolicydoc' => array( 'policydoc' => array( 'type' => 'string', 'required' => false, 'default' => '' ) ) )
            + array_fill_keys( $this->operatorList(), array() );
    }

    function modify( $tpl, $operatorName, $operatorParameters, $rootNamespace, $currentNamespace, &$operatorValue, $namedParameters )
    {
        switch ( $operatorName )
        {
            case 'expmatrix_link':
                $operatorValue = $operatorValue instanceof eZContentObjectAttribute ? expMatrixFiles::link( $operatorValue ) : '';
                break;
            case 'expmatrix_edit_info':
                $operatorValue = $operatorValue instanceof eZContentObjectAttribute ? self::editInfo( $operatorValue ) : array();
                break;
            case 'expmatrix_signed_url':
                $operatorValue = expMatrixFiles::signedUrlFor( $operatorValue, $tpl );
                break;
            case 'aws_s3_policydoc64':
            case 'aws_s3_sigpolicydoc':
                eZDebug::writeWarning( "$operatorName is retired: uploads are signed per file by the server", __METHOD__ );
                $operatorValue = '';
                break;
            case 'is_mac_user':
                $operatorValue = isset( $_SERVER['HTTP_USER_AGENT'] ) && stripos( $_SERVER['HTTP_USER_AGENT'], 'macintosh' ) !== false;
                break;
        }
    }

    private static function editInfo( $attribute )
    {
        try
        {
            $writable = expMatrixClient::instance()->lock()->writable();
        }
        catch ( expMatrixException $e )
        {
            $writable = false;
        }
        $browser = $writable && expMatrixClient::setting( 'BrowserUpload', 'disabled' ) === 'enabled';
        $megabytes = $attribute->contentClassAttribute()->attribute( 'data_int1' );
        $http = eZHTTPTool::instance();
        // a publishing that was stopped, said once (expMatrixType::onPublish())
        $again = $http->hasSessionVariable( 'expmatrix_try_again' ) && $http->sessionVariable( 'expmatrix_try_again' ) === $attribute->attribute( 'id' ) . '/' . $attribute->attribute( 'version' );
        if ( $again )
            $http->removeSessionVariable( 'expmatrix_try_again' );
        // an own upload that could not be checked stays in the field, so nobody has to upload it again
        $posted = $http->hasPostVariable( 'ContentObjectAttribute_expmatrix_path_' . $attribute->attribute( 'id' ) ) ? $http->postVariable( 'ContentObjectAttribute_expmatrix_path_' . $attribute->attribute( 'id' ) ) : '';
        $path = is_string( $posted ) && expMatrixFiles::issued( trim( $posted ), $attribute ) ? trim( $posted ) : $attribute->attribute( 'data_text' );
        return array( 'panel' => expMatrixPanel::info( $attribute, $path ), 'path' => $path, 'try_again' => $again ? expMatrixType::tryAgain() : '', 'writable' => $writable, 'browser_upload' => $browser, 'note' => expMatrixRename::editorNote( $attribute ),
                      'not_confirmed' => expMatrixFiles::notConfirmed( $attribute ), 'may_confirm' => expMatrixFiles::mayReadAll(),
                      'too_large' => expMatrixPanel::tooLarge( $megabytes ), 'larger' => $browser ? '' : expMatrixPanel::largerHint( $megabytes ),
                      'max_size' => $browser ? expMatrixFiles::maxSize( $megabytes ) : expMatrixFiles::maxFormSize( $megabytes ) );
    }
}
