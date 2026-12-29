<?php
/**
 * File containing the expMatrixType class.
 *
 * @copyright Copyright (C) 1999 - 2015 Brookins Consulting. All rights reserved.
 * @copyright Copyright (C) 2013 - 2015 Think Creative. All rights reserved.
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 2 ) . '/classes/expmatrixrename.php';
require_once dirname( __DIR__, 2 ) . '/classes/expmatrixpanel.php';

/**
 * A file in an S3 bucket: data_text holds its key (path), data_float its size, data_int the size up to 2 GB.
 *
 * S3 is asked only when a form is saved, never when content is shown.
 */

class expMatrixType extends eZDataType
{
    const DATA_TYPE_STRING = 'expmatrix';
    const DEFAULT_STRING_FIELD = "data_text1";
    const DEFAULT_STRING_VARIABLE = "_expmatrix_default_";
    const MAX_SIZE_FIELD = "data_int1";
    const MAX_SIZE_VARIABLE = "_expmatrix_max_size_";
    const FILE_VARIABLE = "_expmatrix_file_";

    /** @var array attribute id . version => array( key, size ) of the uploads of this request */
    private static $uploaded = array();

    /** @var array the same key => array( key, file ) of an upload from the browser that was just looked at */
    private static $seen = array();

    /*!
     Construction of the class, note that the second parameter in eZDataType
     is the actual name showed in the datatype dropdown list.
    */
    function __construct()
    {
        parent::__construct( static::DATA_TYPE_STRING, self::label(),
                             array( 'serialize_supported' => true,
                                    'object_serialize_map' => array( 'data_text' => 'text' ) ) );
    }

    /** @return string the name in the list of datatypes */
    protected static function label()
    {
        $label = ezpI18n::tr( 'extension/exp_matrix', 'Matrix file (S3 compatible storage)' );
        return static::DATA_TYPE_STRING === self::DATA_TYPE_STRING ? $label : $label . ' [' . static::DATA_TYPE_STRING . ']';
    }

    /*!
     Sets the default value.
    */
    function initializeObjectAttribute( $contentObjectAttribute, $currentVersion, $originalContentObjectAttribute )
    {
        if ( $currentVersion != false )
        {
            foreach ( array( 'data_text', 'data_int', 'data_float' ) as $field )
                $contentObjectAttribute->setAttribute( $field, $originalContentObjectAttribute->attribute( $field ) );
        }
        else
        {
            $contentClassAttribute = $contentObjectAttribute->contentClassAttribute();
            $default = $contentClassAttribute->attribute( 'data_text1' );
            if ( $default !== '' && $default !== NULL )
            {
                $contentObjectAttribute->setAttribute( 'data_text', $default );
            }
        }
    }

    /*!
     Fetches the http post variables for collected information
    */
    function fetchCollectionAttributeHTTPInput( $collection, $collectionAttribute, $http, $base, $contentObjectAttribute )
    {
        if ( $http->hasPostVariable( $base . "_expmatrix_path_" . $contentObjectAttribute->attribute( "id" ) ) )
        {
            $dataText = $http->postVariable( $base . "_expmatrix_path_" . $contentObjectAttribute->attribute( "id" ) );
            $collectionAttribute->setAttribute( 'data_text', $dataText );
            return true;
        }
        return false;
    }

    /*!
     Simple string insertion is supported.
    */
    function isSimpleStringInsertionSupported()
    {
        return true;
    }

    /*!
     Inserts the string \a $string in the \c 'data_text' database field.
    */
    function insertSimpleString( $object, $objectVersion, $objectLanguage,
                                 $objectAttribute, $string,
                                 &$result )
    {
        $result = array( 'errors' => array(),
                         'require_storage' => true );
        if ( !$this->fromString( $objectAttribute, $string ) )
        {
            $result['errors'][] = array( 'description' => ezpI18n::tr( 'extension/exp_matrix', 'You may not link to this file. Upload your own file or ask an administrator.' ) );
            return false;
        }
        $objectAttribute->setContent( $string );
        return true;
    }

    /*!
     Checks the path or the chosen file. A file is uploaded here, so a failure can still be shown with the form;
     fetchObjectAttributeHTTPInput() takes the result.
    */
    function validateObjectAttributeHTTPInput( $http, $base, $objectAttribute )
    {
        $id = $objectAttribute->attribute( 'id' );
        $classAttribute = $objectAttribute->contentClassAttribute();
        $fileName = $base . self::FILE_VARIABLE . $id;
        $maxSize = expMatrixFiles::maxFormSize( $classAttribute->attribute( self::MAX_SIZE_FIELD ) );
        $state = eZHTTPFile::canFetch( $fileName, $maxSize );
        if ( $state === eZHTTPFile::UPLOADEDFILE_OK )
            return $this->upload( $objectAttribute, $fileName );
        if ( $state === eZHTTPFile::UPLOADEDFILE_EXCEEDS_PHP_LIMIT || $state === eZHTTPFile::UPLOADEDFILE_EXCEEDS_MAX_SIZE )
            return $this->invalid( $objectAttribute, expMatrixPanel::tooLarge( $classAttribute->attribute( self::MAX_SIZE_FIELD ) ) );
        if ( $state !== eZHTTPFile::UPLOADEDFILE_DOES_NOT_EXIST )
            return $this->invalid( $objectAttribute, ezpI18n::tr( 'extension/exp_matrix', 'The file did not reach the server.' ) );

        $key = $this->postedKey( $http, $base, $objectAttribute );
        if ( $key === null || $key === '' )
        {
            if ( $objectAttribute->validateIsRequired() && ( $key === '' || !$this->hasObjectAttributeContent( $objectAttribute ) ) )
                return $this->invalid( $objectAttribute, ezpI18n::tr( 'kernel/classes/datatypes', 'Input required.' ) );
            return eZInputValidator::STATE_ACCEPTED;
        }
        $issued = expMatrixFiles::issued( $key, $objectAttribute );
        $same = $key === trim( (string)$objectAttribute->attribute( 'data_text' ) );
        if ( $same && !$issued )
            return eZInputValidator::STATE_ACCEPTED;            // as stored, whatever older versions let in
        if ( expMatrixLock::keyProblem( $key ) !== '' )
            return $this->invalid( $objectAttribute, ezpI18n::tr( 'extension/exp_matrix', 'This is not a path of a file in the bucket. Write it without a slash at the start, for example folder/file.pdf.' ) );
        if ( $issued )
        {
            $file = expMatrixFiles::arrived( $key, $issued );
            if ( $file === null )
                return $this->invalid( $objectAttribute, self::tryAgain() );
            if ( $file === false )
                return $this->invalid( $objectAttribute, ezpI18n::tr( 'extension/exp_matrix', 'The upload did not reach the bucket completely. Upload the file again.' ) );
            self::$seen[$id . '/' . $objectAttribute->attribute( 'version' )] = array( $key, $file );
        }
        if ( expMatrixFiles::mayPointTo( $key, $objectAttribute ) === false )
            return $this->invalid( $objectAttribute, ezpI18n::tr( 'extension/exp_matrix', 'You may not link to this file. Upload your own file or ask an administrator.' ) );
        return eZInputValidator::STATE_ACCEPTED;
    }

    function fetchObjectAttributeHTTPInput( $http, $base, $contentObjectAttribute )
    {
        $slot = $contentObjectAttribute->attribute( 'id' ) . '/' . $contentObjectAttribute->attribute( 'version' );
        if ( isset( self::$uploaded[$slot] ) )
        {
            $contentObjectAttribute->setAttribute( 'data_text', self::$uploaded[$slot][0] );
            expMatrixFiles::confirm( $contentObjectAttribute, self::$uploaded[$slot][1] );
            unset( self::$uploaded[$slot] );
            return true;
        }
        $key = $this->postedKey( $http, $base, $contentObjectAttribute );
        $file = isset( self::$seen[$slot] ) && self::$seen[$slot][0] === $key ? self::$seen[$slot][1] : null;
        unset( self::$seen[$slot] );
        if ( $key === null )
            return false;
        // What the validation refused, a draft does not get either. A mark goes only with the checkbox (expMatrixFiles::store())
        return expMatrixFiles::store( $contentObjectAttribute, $key, $http->hasPostVariable( $base . '_expmatrix_confirm_' . $contentObjectAttribute->attribute( 'id' ) ), $file );
    }

    /** @return string what an editor reads when S3 gave no answer about an upload */
    public static function tryAgain()
    {
        return ezpI18n::tr( 'extension/exp_matrix', 'The bucket did not answer, so the uploaded file could not be checked. Nothing was published. Try again in a moment; you need not upload the file again.' );
    }

    /** The file of an upload from the browser is looked at once more: its signature can still be used */
    function onPublish( $contentObjectAttribute, $contentObject, $publishedNodes )
    {
        $key = trim( (string)$contentObjectAttribute->attribute( 'data_text' ) );
        $issued = expMatrixFiles::issued( $key, $contentObjectAttribute );
        $file = $issued ? expMatrixFiles::arrived( $key, $issued ) : null;
        if ( !$issued || $file )
            return;
        if ( $file === null )
            self::stopPublishing( $contentObjectAttribute );
        eZDebug::writeError( 'The file of attribute ' . (int)$contentObjectAttribute->attribute( 'id' ) . ' is not the one that was saved; it is not given out', __METHOD__ );
        expMatrixFiles::mark( $contentObjectAttribute );
        $contentObjectAttribute->store();
    }

    /**
     * Ends a publishing that has begun. The kernel has no answer of a datatype for that, so everything it wrote is taken
     * back, the version is a draft again, and the editor is sent to its form, which says why (expmatrix_edit_info).
     *
     * @throws expMatrixException where no edit form is behind the request
     */
    private static function stopPublishing( $attribute )
    {
        $db = eZDB::instance();
        if ( $db->transactionCounter() > 0 )
            $db->rollback();
        // the kernel counts open publishings: this one ends here, with a transaction that has nothing in it
        $db->begin();
        eZContentOperationCollection::commitTransaction();
        if ( $db->transactionCounter() > 0 )
            $db->rollback();
        eZContentObject::clearCache( array( $attribute->attribute( 'contentobject_id' ) ) );
        eZDebug::writeError( 'S3 did not answer about the file of attribute ' . (int)$attribute->attribute( 'id' ) . '; the version is not published', __METHOD__ );
        $view = isset( $GLOBALS['eZRequestedModuleParams'] ) ? $GLOBALS['eZRequestedModuleParams'] : array( 'module_name' => '', 'function_name' => '' );
        if ( !eZExecution::isWebRequest() || $view['module_name'] !== 'content' || !in_array( $view['function_name'], array( 'edit', 'versionview' ), true ) )
            throw new expMatrixException( self::tryAgain() );
        eZHTTPTool::instance()->setSessionVariable( 'expmatrix_try_again', $attribute->attribute( 'id' ) . '/' . $attribute->attribute( 'version' ) );
        $url = 'content/edit/' . (int)$attribute->attribute( 'contentobject_id' ) . '/' . (int)$attribute->attribute( 'version' ) . '/' . $attribute->attribute( 'language_code' );
        eZURI::transformURI( $url );
        eZHTTPTool::redirect( $url );
        eZExecution::cleanExit();
    }

    /** @return string|null the posted path, null when the form has none */
    private function postedKey( $http, $base, $attribute )
    {
        $name = $base . '_expmatrix_path_' . $attribute->attribute( 'id' );
        // The field's name in override templates made for ezs3upload
        if ( !$http->hasPostVariable( $name ) )
            $name = $base . '_ezstring_data_text_' . $attribute->attribute( 'id' );
        if ( !$http->hasPostVariable( $name ) )
            return null;
        $key = $http->postVariable( $name );
        return is_string( $key ) ? trim( $key ) : null;
    }

    private function invalid( $attribute, $message )
    {
        $attribute->setValidationError( $message );
        return eZInputValidator::STATE_INVALID;
    }

    /** Uploads the chosen file under a key made here */
    private function upload( $attribute, $fileName )
    {
        $file = eZHTTPFile::fetch( $fileName );
        $name = $file ? (string)$file->attribute( 'original_filename' ) : '';
        if ( !$file || !expMatrixFiles::nameAllowed( $name ) )
            return $this->invalid( $attribute, ezpI18n::tr( 'extension/exp_matrix', 'Files of this type are not accepted.' ) );
        if ( !expMatrixFiles::countUpload() )
            return $this->invalid( $attribute, ezpI18n::tr( 'extension/exp_matrix', 'You have uploaded very many files in this hour. Try again later.' ) );
        try
        {
            list( $key, $stored ) = expMatrixFiles::putNew( expMatrixClient::instance(), $file->attribute( 'filename' ), self::directoryOf( $attribute ), $name );
        }
        catch ( expMatrixLockedException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            return $this->invalid( $attribute, ezpI18n::tr( 'extension/exp_matrix', 'Uploading is switched off on this site. Nothing was sent.' ) );
        }
        catch ( expMatrixException $e )
        {
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
            if ( expMatrixFiles::isTaken( $e ) )
                return $this->invalid( $attribute, ezpI18n::tr( 'extension/exp_matrix', 'No free name was found for this file. Give the file another name and upload it again.' ) );
            return $this->invalid( $attribute, ezpI18n::tr( 'extension/exp_matrix', 'The file could not be stored in the bucket. Try again, or ask an administrator to look at the error log.' ) );
        }
        self::$uploaded[$attribute->attribute( 'id' ) . '/' . $attribute->attribute( 'version' )] = array( $key, $stored['size'] );
        return eZInputValidator::STATE_ACCEPTED;
    }

    /** @return string the address of the parent in the content tree, the folder of new uploads */
    public static function directoryOf( $attribute )
    {
        $version = $attribute->attribute( 'object_version' );
        $node = $version ? $version->attribute( 'temp_main_node' ) : null;
        $parent = $node ? eZContentObjectTreeNode::fetch( $node->attribute( 'parent_node_id' ) ) : null;
        return $parent ? (string)$parent->attribute( 'path_identification_string' ) : '';
    }

    public static function sizeText( $bytes )
    {
        return $bytes >= 1073741824 ? round( $bytes / 1073741824, 1 ) . ' GB' : round( $bytes / 1048576, 1 ) . ' MB';
    }

    // ---- the class attribute: default path, largest size in MB (0: the limit of expmatrix.ini)

    function initializeClassAttribute( $classAttribute )
    {
        if ( $classAttribute->attribute( self::MAX_SIZE_FIELD ) === null )
            $classAttribute->setAttribute( self::MAX_SIZE_FIELD, 0 );
        if ( $classAttribute->attribute( self::DEFAULT_STRING_FIELD ) === null )
            $classAttribute->setAttribute( self::DEFAULT_STRING_FIELD, '' );
    }

    function validateClassAttributeHTTPInput( $http, $base, $classAttribute )
    {
        $name = $base . self::MAX_SIZE_VARIABLE . $classAttribute->attribute( 'id' );
        if ( $http->hasPostVariable( $name ) && !preg_match( '/^\s*\d{0,6}\s*\z/', (string)$http->postVariable( $name ) ) )
            return eZInputValidator::STATE_INVALID;
        return eZInputValidator::STATE_ACCEPTED;
    }

    function fetchClassAttributeHTTPInput( $http, $base, $classAttribute )
    {
        $id = $classAttribute->attribute( 'id' );
        if ( $http->hasPostVariable( $base . self::MAX_SIZE_VARIABLE . $id ) )
            $classAttribute->setAttribute( self::MAX_SIZE_FIELD, (int)$http->postVariable( $base . self::MAX_SIZE_VARIABLE . $id ) );
        if ( $http->hasPostVariable( $base . self::DEFAULT_STRING_VARIABLE . $id ) )
            $classAttribute->setAttribute( self::DEFAULT_STRING_FIELD, trim( (string)$http->postVariable( $base . self::DEFAULT_STRING_VARIABLE . $id ) ) );
        return true;
    }

    function serializeContentClassAttribute( $classAttribute, $attributeNode, $attributeParametersNode )
    {
        $dom = $attributeParametersNode->ownerDocument;
        foreach ( array( 'max-size' => self::MAX_SIZE_FIELD, 'default-string' => self::DEFAULT_STRING_FIELD ) as $name => $field )
        {
            $node = $dom->createElement( $name );
            $node->appendChild( $dom->createTextNode( (string)$classAttribute->attribute( $field ) ) );
            $attributeParametersNode->appendChild( $node );
        }
    }

    function unserializeContentClassAttribute( $classAttribute, $attributeNode, $attributeParametersNode )
    {
        $size = $attributeParametersNode->getElementsByTagName( 'max-size' )->item( 0 );
        $default = $attributeParametersNode->getElementsByTagName( 'default-string' )->item( 0 );
        $classAttribute->setAttribute( self::MAX_SIZE_FIELD, $size ? (int)$size->textContent : 0 );
        $classAttribute->setAttribute( self::DEFAULT_STRING_FIELD, $default ? $default->textContent : '' );
    }

    /*!
     Store the content. Since the content has been stored in function
     fetchObjectAttributeHTTPInput(), this function is with empty code.
    */
    function storeObjectAttribute( $objectattribute )
    {
    }

    /*!
     Returns the meta data used for storing search indices.
    */
    function metaData( $contentObjectAttribute )
    {
        return $contentObjectAttribute->attribute( 'data_text' );
    }
    /*!
     \return string representation of an contentobjectattribute data for simplified export

    */
    function toString( $contentObjectAttribute )
    {
        return $contentObjectAttribute->attribute( 'data_text' );
    }

    function fromString( $contentObjectAttribute, $string )
    {
        $key = trim( (string)$string );
        // Commands on the server are trusted, unless they run for a limited user; everything else is asked like the form
        if ( !expMatrixCommandLine::trusted() )
            return expMatrixFiles::store( $contentObjectAttribute, $key );
        // The same path again says nothing about its mark
        if ( $key !== '' && $key === trim( (string)$contentObjectAttribute->attribute( 'data_text' ) ) && expMatrixFiles::notConfirmed( $contentObjectAttribute ) )
            return true;
        $contentObjectAttribute->setAttribute( 'data_text', $key );
        expMatrixFiles::confirm( $contentObjectAttribute, 0 );
        return true;
    }

    // ---- packages: the path, and whether it was checked

    function serializeContentObjectAttribute( $package, $objectAttribute )
    {
        $node = parent::serializeContentObjectAttribute( $package, $objectAttribute );
        if ( expMatrixFiles::notConfirmed( $objectAttribute ) )
            $node->setAttribute( 'not-confirmed', '1' );
        return $node;
    }

    function unserializeContentObjectAttribute( $package, $objectAttribute, $attributeNode )
    {
        $text = $attributeNode->getElementsByTagName( 'text' )->item( 0 );
        $key = $text ? trim( $text->textContent ) : '';
        if ( $key !== '' && $attributeNode->getAttribute( 'not-confirmed' ) === '1' )
        {
            $objectAttribute->setAttribute( 'data_text', expMatrixLock::keyProblem( $key ) === '' ? $key : '' );
            expMatrixFiles::mark( $objectAttribute );
        }
        elseif ( !$this->fromString( $objectAttribute, $key ) )
        {
            $objectAttribute->setAttribute( 'data_text', '' );
            expMatrixFiles::confirm( $objectAttribute, 0 );
            eZDebug::writeError( 'The user who imports may not link to the file of attribute ' . (int)$objectAttribute->attribute( 'id' ) . '; its path is left out', __METHOD__ );
        }
    }

    /*!
     Returns the text.
    */
    function title( $objectAttribute, $name = null)
    {
        return $objectAttribute->attribute( 'data_text' );
    }

    function isIndexable()
    {
        return true;
    }

    function isInformationCollector()
    {
        // datatype missing basic ezstring info colector bits in datatype
        return false;
    }

    function sortKey( $contentObjectAttribute )
    {
        $trans = eZCharTransform::instance();
        return $trans->transformByGroup( $contentObjectAttribute->attribute( 'data_text' ), 'lowercase' );
    }

    function sortKeyType()
    {
        return 'string';
    }

    function hasObjectAttributeContent( $contentObjectAttribute )
    {
        return trim( $contentObjectAttribute->attribute( 'data_text' ) ) != '';
    }

    function diff( $old, $new, $options = false )
    {
        $diff = new eZDiff();
        $diff->setDiffEngineType( $diff->engineType( 'text' ) );
        $diff->initDiffEngine();
        $diffObject = $diff->diff( $old->content(), $new->content() );
        return $diffObject;
    }

    function supportsBatchInitializeObjectAttribute()
    {
        return true;
    }

    function batchInitializeObjectAttributeData( $classAttribute )
    {
        $default = $classAttribute->attribute( 'data_text1' );
        if ( $default !== '' && $default !== NULL )
        {
            $db = eZDB::instance();
            $default = "'" . $db->escapeString( $default ) . "'";
            $trans = eZCharTransform::instance();
            $lowerCasedDefault = $trans->transformByGroup( $default, 'lowercase' );
            return array( 'data_text' => $default, 'sort_key_string' => $lowerCasedDefault );
        }

        return array();
    }

    /*!
     Returns the content.
    */
    function objectAttributeContent( $contentObjectAttribute )
    {
        return $contentObjectAttribute->attribute( 'data_text' );
    }

    function objectDisplayInformation( $objectAttribute, $mergeInfo = false )
    {
        $info = array( 'edit' => array( 'grouped_input' => true ),
                       'collection' => array( 'grouped_input' => true ) );
        return eZDataType::objectDisplayInformation( $objectAttribute, $info );
    }
}

eZDataType::register( expMatrixType::DATA_TYPE_STRING, 'expMatrixType' );

?>