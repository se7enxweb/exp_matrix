<?php
require_once 'extension/exp_matrix/classes/expmatrixmanager.php';
if ( parse_url( (string)expMatrixClient::setting( 'Endpoint' ), PHP_URL_HOST ) !== '127.0.0.1' )
    return $Params['Module']->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
$attribute = eZContentObjectAttribute::fetch( (int)$Params['AttributeID'], (int)$Params['Version'] );
$result = $attribute->fromString( expMatrixManager::decode( $Params['Key'] ) );
$Result = array( 'content' => '<pre>PROBE ' . json_encode( array( 'sapi' => PHP_SAPI, 'worker' => class_exists( 'Q_WebServer', false ), 'commandline' => class_exists( 'expMatrixCommandLine' ) && expMatrixCommandLine::is(),
                                                                'accepted' => $result, 'path' => $attribute->attribute( 'data_text' ) ) ) . ' END</pre>', 'path' => array() );
