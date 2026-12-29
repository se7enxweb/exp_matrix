<?php /* #?ini charset="utf-8"?

[ezjscServer]
FunctionList[]=expmatrix

[ezjscServer_expmatrix]
# Users need the policy ezjscore/call (function list: expmatrix); the function itself asks for the owner of an open draft.
# RequirePolicy is not set here: a value in an extension would win over the one of a siteaccess.
Class=expMatrixServerFunctions
Functions[]=expmatrix

*/ ?>
