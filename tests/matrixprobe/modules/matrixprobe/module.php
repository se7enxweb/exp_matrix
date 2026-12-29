<?php
/** Only for filetest.php in a throwaway installation: a path that arrives by eZContentObjectAttribute::fromString() in a web request */
$Module = array( 'name' => 'matrixprobe' );
$ViewList = array( 'fromstring' => array( 'script' => 'fromstring.php', 'functions' => array( 'run' ), 'params' => array( 'AttributeID', 'Version', 'Key' ) ) );
$FunctionList = array( 'run' => array() );
