{* Default path. *}
<div class="block">
    <label for="ContentClass_expmatrix_default_{$class_attribute.id}">{'Default path'|i18n( 'extension/exp_matrix' )}:</label>
    <input class="box" type="text" id="ContentClass_expmatrix_default_{$class_attribute.id}" name="ContentClass_expmatrix_default_{$class_attribute.id}" value="{$class_attribute.data_text1|wash}" size="30" maxlength="50" />
</div>

{* Largest file. *}
<div class="block">
    <label for="ContentClass_expmatrix_max_size_{$class_attribute.id}">{'Largest file'|i18n( 'extension/exp_matrix' )}:</label>
    <input type="text" id="ContentClass_expmatrix_max_size_{$class_attribute.id}" name="ContentClass_expmatrix_max_size_{$class_attribute.id}" value="{$class_attribute.data_int1}" size="6" maxlength="6" />&nbsp;{'MB (0: the limit of the site)'|i18n( 'extension/exp_matrix' )}
</div>
