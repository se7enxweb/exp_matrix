<?php
/**
 * File containing the expMatrixRenameType class.
 *
 * @copyright Copyright (C) 1999 - 2015 Brookins Consulting. All rights reserved.
 * @copyright Copyright (C) 2013 - 2015 Think Creative. All rights reserved.
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

require_once dirname( __DIR__, 3 ) . '/classes/expmatrixrename.php';

/**
 * After publishing: renames the file in the bucket when its path was changed (expMatrixRename).
 *
 * The content is published already when this runs, so a failure cannot take it back and must not hold up the events
 * behind this one: the workflow goes on, the content points to the old file again, and the reason is in the workflow's
 * information, in error.log and in expmatrix.log.
 */
class expMatrixRenameType extends eZWorkflowEventType
{
    const WORKFLOW_TYPE_STRING = "expmatrixrename";

    public function __construct()
    {
        $label = ezpI18n::tr( 'extension/exp_matrix', 'Exponential Matrix: rename files in the bucket' );
        parent::__construct( static::WORKFLOW_TYPE_STRING, static::WORKFLOW_TYPE_STRING === self::WORKFLOW_TYPE_STRING ? $label : $label . ' [' . static::WORKFLOW_TYPE_STRING . ']' );
        $this->setTriggerTypes( array( 'content' => array( 'publish' => array( 'after' ) ) ) );
    }

    function execute( $process, $event )
    {
        $parameters = $process->attribute( 'parameter_list' );
        $object = eZContentObject::fetch( $parameters['object_id'] );
        if ( !$object )
        {
            eZDebug::writeError( 'There is no object ' . (int)$parameters['object_id'], __METHOD__ );
            return eZWorkflowType::STATUS_WORKFLOW_CANCELLED;
        }
        try
        {
            $lines = expMatrixRename::run( $object );
        }
        catch ( expMatrixException $e )       // the settings are not complete
        {
            $lines = array( $e->getMessage() );
            eZDebug::writeError( $e->getMessage(), __METHOD__ );
        }
        if ( $lines )
            $this->setInformation( implode( "\n", $lines ) );
        return eZWorkflowType::STATUS_ACCEPTED;
    }
}

eZWorkflowEventType::registerEventType( expMatrixRenameType::WORKFLOW_TYPE_STRING, "expMatrixRenameType" );
