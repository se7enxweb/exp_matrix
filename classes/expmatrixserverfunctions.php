<?php
/**
 * File containing the expMatrixServerFunctions class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once __DIR__ . '/expmatrixfiles.php';

/** ezjscore calls of the edit form */
class expMatrixServerFunctions extends ezjscServerFunctions
{
    /**
     * expmatrix::form::<attribute id>::<version> (POST name, size, type): the signed fields for one upload from the
     * browser to the bucket. Only for the owner of an open draft who may still edit the object; the form token is asked by
     * the extension ezformtoken, which must be active. The server makes the key and remembers it for this draft.
     */
    public static function form( $args )
    {
        $http = eZHTTPTool::instance();
        if ( strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) !== 'POST' )
            return array( 'error' => 'POST only' );
        if ( !expMatrixFiles::formsProtected() )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'Files can be changed only while the extension ezformtoken is active. It protects forms against other sites.' ) );
        if ( expMatrixClient::setting( 'BrowserUpload', 'disabled' ) !== 'enabled' )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'Uploading is switched off on this site. Nothing was sent.' ) );
        $attribute = isset( $args[1] ) ? eZContentObjectAttribute::fetch( (int)$args[0], (int)$args[1] ) : null;
        $version = $attribute && in_array( $attribute->attribute( 'data_type_string' ), expMatrixFiles::TYPES, true ) ? $attribute->attribute( 'object_version' ) : null;
        $user = eZUser::currentUser();
        if ( !$version || !$user->isRegistered() || $version->attribute( 'creator_id' ) != $user->attribute( 'contentobject_id' )
             || !in_array( (int)$version->attribute( 'status' ), array( eZContentObjectVersion::STATUS_DRAFT, eZContentObjectVersion::STATUS_INTERNAL_DRAFT ), true ) )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'This is not your draft.' ) );
        $object = $attribute->attribute( 'object' );
        if ( !$object || !$object->canEdit( false, false, false, $attribute->attribute( 'language_code' ) ) )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'You do not have the right to do this.' ) );

        $name = (string)$http->postVariable( 'name', '' );
        $size = (int)$http->postVariable( 'size', 0 );
        $maxSize = expMatrixFiles::maxSize( $attribute->contentClassAttribute()->attribute( 'data_int1' ) );
        if ( $name === '' || !expMatrixFiles::nameAllowed( $name ) )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'Files of this type are not accepted.' ) );
        if ( $size < 1 || $size > $maxSize )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'The file is too large. The largest size is %size.', null, array( '%size' => expMatrixType::sizeText( $maxSize ) ) ) );
        if ( !expMatrixFiles::countUpload() )
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'You have uploaded very many files in this hour. Try again later.' ) );
        try
        {
            // the size the browser named is the limit, not the largest size allowed
            $key = expMatrixFiles::newKey( expMatrixType::directoryOf( $attribute ), $name );
            $type = expMatrixFiles::storedType( $key );
            $form = expMatrixClient::instance()->signedForm( $key, $type, $size );
            expMatrixFiles::issue( $key, $attribute, $size, $type );
            return $form;
        }
        catch ( RuntimeException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return array( 'error' => ezpI18n::tr( 'extension/exp_matrix', 'Uploading is switched off on this site. Nothing was sent.' ) );
        }
    }
}
