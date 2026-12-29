<div class="block">
    <label>{'Default path'|i18n( 'extension/exp_matrix' )}:</label>
    <p>{if $class_attribute.data_text1}{$class_attribute.data_text1|wash}{else}<i>{'Empty'|i18n( 'extension/exp_matrix' )}</i>{/if}</p>
</div>
<div class="block">
    <label>{'Largest file'|i18n( 'extension/exp_matrix' )}:</label>
    <p>{$class_attribute.data_int1}&nbsp;{'MB (0: the limit of the site)'|i18n( 'extension/exp_matrix' )}</p>
</div>
