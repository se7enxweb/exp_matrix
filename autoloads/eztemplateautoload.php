<?php
/**
 * The template operators of Exponential Matrix.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_matrix
 */

$eZTemplateOperatorArray = array();
$eZTemplateOperatorArray[] = array( 'script' => 'extension/exp_matrix/autoloads/expmatrixtemplatefunctions.php',
                                    'class' => 'expMatrixTemplateFunctions',
                                    'operator_names' => array( 'expmatrix_link',
                                                               'expmatrix_edit_info',
                                                               'expmatrix_signed_url',
                                                               'aws_s3_sigpolicydoc',
                                                               'aws_s3_policydoc64',
                                                               'is_mac_user' ) );
