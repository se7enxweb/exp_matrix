{* The file is sent with the form, or with BrowserUpload=enabled straight to the bucket. No key of the bucket is ever in this page. *}
{default attribute_base='ContentObjectAttribute'
         html_class='full'}
{let info=$attribute|expmatrix_edit_info
     id_base=concat( 'ezcoa-', cond( ne( $attribute_base, 'ContentObjectAttribute' ), concat( $attribute_base, '-' ), '' ), $attribute.contentclassattribute_id, '_', $attribute.contentclass_attribute_identifier )
     class_base=concat( 'ezcc-', $attribute.object.content_class.identifier, ' ezcca-', $attribute.object.content_class.identifier, '_', $attribute.contentclass_attribute_identifier )}

{if $attribute.has_content}
<div class="block">
    <label>{'Current file'|i18n( 'extension/exp_matrix' )}:</label>
    <a href="{$attribute|expmatrix_link|wash}">{$attribute.data_text|wash}</a>
    {if $attribute.data_float|gt( 0 )}({$attribute.data_float|si( byte )}){elseif $attribute.data_int|gt( 0 )}({$attribute.data_int|si( byte )}){else}({'size not known: the file was not found or S3 did not answer when this was saved'|i18n( 'extension/exp_matrix' )}){/if}
</div>
{/if}

{if $info.try_again}
<div class="block warning"><p>{$info.try_again|wash}</p></div>
{/if}

{if $info.not_confirmed}
<div class="block warning">
    <p>{'This path was not checked when it was entered: there was no file of this name, or the user may not see all files. Signed links do not give it out, and a rename leaves it alone, until a user who may see all files confirms it.'|i18n( 'extension/exp_matrix' )}</p>
    {if $info.may_confirm}<label><input type="checkbox" name="{$attribute_base}_expmatrix_confirm_{$attribute.id}" value="1" /> {'I have looked at the file with this path, and readers of this content may have it'|i18n( 'extension/exp_matrix' )}</label>{/if}
</div>
{/if}

{if $info.panel}<div class="a4-expmatrix-box">{include uri='design:expmatrix/panel.tpl' attribute=$attribute info=$info path_field=$id_base id=concat( $id_base, '_fm' )}</div>{/if}

{if $info.writable}
<div class="block" data-expmatrix-plain="{$id_base}"{if $info.browser_upload} data-expmatrix data-url={concat( 'ezjscore/call/expmatrix::form::', $attribute.id, '::', $attribute.version, '?ContentType=json' )|ezurl} data-path-field="{$id_base}" data-text-running="{'Uploading ...'|i18n( 'extension/exp_matrix' )|wash}" data-text-done="{'Uploaded. Save or publish to keep it.'|i18n( 'extension/exp_matrix' )|wash}" data-text-failed="{'The upload failed.'|i18n( 'extension/exp_matrix' )|wash}"{/if}>
    <label for="{$id_base}_file">{'New file for upload'|i18n( 'extension/exp_matrix' )}:</label>
    <input id="{$id_base}_file" class="box {$class_base}" type="file" data-exp-direct-upload="off"{if $info.browser_upload|not} data-expmatrix-most="{$info.max_size}" data-text-toolarge="{$info.too_large|wash}" aria-describedby="{$id_base}_limit" name="{$attribute_base}_expmatrix_file_{$attribute.id}"{/if} />
    <p id="{$id_base}_limit">{'Largest size: %size. An existing file is never replaced.'|i18n( 'extension/exp_matrix',, hash( '%size', $info.max_size|si( byte ) ) )}{if $info.larger} {$info.larger|wash}{/if}</p>
    <p class="a4-expmatrix-problem" role="alert" data-expmatrix-too-large></p>
    {if $info.browser_upload|not}{ezscript_require( 'expmatrix_plain.js' )}{/if}
    {if $info.browser_upload}
    <input class="button" type="button" data-expmatrix-start value="{'Upload'|i18n( 'extension/exp_matrix' )|wash}" />
    <progress hidden></progress> <span role="status"></span>
    {ezscript_require( 'expmatrix_upload.js' )}
    {/if}
</div>
{else}
<div class="block"><p>{'Uploading is switched off on this site. You can enter the path of an existing file.'|i18n( 'extension/exp_matrix' )}</p></div>
{/if}

<div class="block">
    <label for="{$id_base}">{'Path in the bucket'|i18n( 'extension/exp_matrix' )}:</label>
    <input id="{$id_base}" class="{eq( $html_class, 'half' )|choose( 'box', 'halfbox' )} {$class_base}" type="text" data-expmatrix-path size="70" maxlength="1024" name="{$attribute_base}_expmatrix_path_{$attribute.id}" value="{$info.path|wash}" />
    {if $info.note}<p>{$info.note|wash}</p>{/if}
</div>
{/let}
{/default}
