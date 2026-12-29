<?php /* #?ini charset="utf-8"?

[CronjobSettings]
ExtensionDirectories[]=exp_matrix

[CronjobPart-expmatrix]
Scripts[]=expmatrixrename.php
Scripts[]=expmatrixparts.php

# Only gives up uploads of large files that nobody finished in 7 days
[CronjobPart-expmatrix-parts]
Scripts[]=expmatrixparts.php

# The name of the part in ezs3upload, for crontabs that are not changed yet
[CronjobPart-rename_aws_s3_files]
Scripts[]=expmatrixrename.php

*/ ?>
