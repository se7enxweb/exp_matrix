{* expmatrix/file: one file of the bucket. Shared admin components only (components.css), no script *}
<div class="context-block a4-page">

<div class="box-header"><div class="box-ml">
<h1 class="context-title" dir="auto">{if $file}{$file.name|wash}{else}{'File'|i18n( 'extension/exp_matrix' )}{/if}</h1>
</div></div>

<div class="box-bc"><div class="box-ml"><div class="box-content">

{if $message.what|eq( 'uploaded' )}<div class="a4-notice is-ok" role="status"><p>{'%name is in the bucket.'|i18n( 'extension/exp_matrix',, hash( '%name', $message.name ) )|wash}</p></div>{/if}
{if $message.what|eq( 'renamed' )}<div class="a4-notice is-ok" role="status"><p>{'The file has its new name.'|i18n( 'extension/exp_matrix' )}</p></div>{/if}
{if $message.what|eq( 'copied' )}<div class="a4-notice is-ok" role="status"><p>{'The file is copied to the new name. The old file stays: content still uses it, or it was not put there by this extension.'|i18n( 'extension/exp_matrix' )}</p></div>{/if}
{foreach $errors as $error}<div class="a4-notice is-bad" role="alert"><p>{$error|wash}</p></div>{/foreach}

{if $file}
{include uri='design:expmatrix/crumbs.tpl' crumbs=$crumbs last=$file.name}

<section class="a4-card" aria-labelledby="expmatrix-file-title">
    <div class="a4-card-head"><h2 class="a4-h2" id="expmatrix-file-title">{'File'|i18n( 'extension/exp_matrix' )}</h2></div>
    <div class="a4-card-body">
    {if $file.preview|eq( 'yes' )}<p><a href={concat( 'expmatrix/open/', $file.id )|ezurl}><img class="a4-expmatrix-preview" src={concat( 'expmatrix/preview/', $file.id )|ezurl} alt="{'Preview of %name'|i18n( 'extension/exp_matrix',, hash( '%name', $file.name ) )|wash}" loading="lazy" /></a></p>{/if}
    {if $file.preview|eq( 'large' )}<p class="a4-meta">{'This picture is too large for a preview.'|i18n( 'extension/exp_matrix' )}</p>{/if}
    <dl class="a4-facts">
        <div><dt>{'Path'|i18n( 'extension/exp_matrix' )}</dt><dd dir="auto">{$file.key|wash}</dd></div>
        <div><dt>{'Size'|i18n( 'extension/exp_matrix' )}</dt><dd>{$file.size|si( byte )}</dd></div>
        <div><dt>{'Type'|i18n( 'extension/exp_matrix' )}</dt><dd>{$file.type|wash}</dd></div>
        <div><dt>{'Changed'|i18n( 'extension/exp_matrix' )}</dt><dd>{$file.modified|l10n( shortdatetime )}</dd></div>
        <div><dt>{'Access'|i18n( 'extension/exp_matrix' )}</dt><dd>{include uri='design:expmatrix/public.tpl' state=$file.public}</dd></div>
    </dl>
    </div>
    <div class="a4-card-foot">
        <a class="a4-btn a4-btn-primary" href={concat( 'expmatrix/open/', $file.id )|ezurl}>{'Open or download'|i18n( 'extension/exp_matrix' )}</a>
        <span class="a4-meta">{'The link is made for you and ends after %seconds seconds.'|i18n( 'extension/exp_matrix',, hash( '%seconds', $link_seconds ) )}</span>
    </div>
</section>

<section class="a4-card" aria-labelledby="expmatrix-usage-title">
    <div class="a4-card-head"><h2 class="a4-h2" id="expmatrix-usage-title">{'Content that uses this file'|i18n( 'extension/exp_matrix' )}</h2></div>
    <div class="a4-card-body">
    {if $file.usage.known|not}<p class="a4-bad-text">{'The content could not be asked.'|i18n( 'extension/exp_matrix' )}</p>
    {elseif $file.usage.count|eq( 0 )}<p class="a4-empty">{'No content uses it.'|i18n( 'extension/exp_matrix' )}</p>
    {else}
    <ul>
    {foreach $file.usage.objects as $row}
        <li>{if $row.url_alias|ne( '' )}<a href={$row.url_alias|ezurl}>{$row.name|wash}</a>{else}{$row.name|wash}{/if}{if $row.current|not} <span class="a4-meta">{'(an older version or a draft)'|i18n( 'extension/exp_matrix' )}</span>{/if}</li>
    {/foreach}
    {if $file.usage.hidden}<li class="a4-meta">{'%count more that you may not read'|i18n( 'extension/exp_matrix',, hash( '%count', $file.usage.hidden ) )}</li>{/if}
    </ul>
    {/if}
    </div>
</section>

{if $may_manage}
{if $file.write_reason|ne( '' )}
<div class="a4-notice is-info"><p>{$file.write_reason|wash}</p></div>
{else}
<form class="a4-card" method="post" action={concat( 'expmatrix/file/', $file.id )|ezurl}>
    <div class="a4-card-head"><h2 class="a4-h2">{'Rename'|i18n( 'extension/exp_matrix' )}</h2></div>
    <div class="a4-card-body">
    <div class="a4-field">
        <label for="expmatrix-new-name">{'New path'|i18n( 'extension/exp_matrix' )}</label>
        <input type="text" id="expmatrix-new-name" name="NewName" value="{$new_name|wash}" maxlength="1024" required="required" aria-describedby="expmatrix-new-name-help" />
        <span class="a4-help" id="expmatrix-new-name-help">{'The file is copied and checked first. The old one is deleted only when nothing uses it any more and this extension put it there.'|i18n( 'extension/exp_matrix' )}</span>
    </div>
    {if and( $file.usage.count, $file.usage.may_edit )}
    <div class="a4-field"><label class="a4-check"><input type="checkbox" name="Repoint" value="1" checked="checked" /> <span>{'Change the path in the content that uses the file, in every version'|i18n( 'extension/exp_matrix' )}</span></label></div>
    {elseif $file.usage.count}
    <p class="a4-meta">{'You may not edit all content that uses this file, so it goes on using the old path.'|i18n( 'extension/exp_matrix' )}</p>
    {/if}
    </div>
    <div class="a4-card-foot"><button type="submit" class="a4-btn" name="RenameButton" value="1">{'Rename'|i18n( 'extension/exp_matrix' )}</button></div>
</form>

{if $file.delete_reason|ne( '' )}
<div class="a4-notice is-info"><p>{$file.delete_reason|wash}</p></div>
{else}
<form class="a4-card" method="post" action={concat( 'expmatrix/file/', $file.id )|ezurl}>
    <div class="a4-card-head"><h2 class="a4-h2">{'Delete'|i18n( 'extension/exp_matrix' )}</h2></div>
    <div class="a4-card-body">
    <p>{'A deleted file cannot be brought back here.'|i18n( 'extension/exp_matrix' )}</p>
    {if $file.usage.count}
    <div class="a4-field"><label class="a4-check"><input type="checkbox" name="DeleteUsed" value="1" required="required" /> <span>{'Delete it although content uses it (%count)'|i18n( 'extension/exp_matrix',, hash( '%count', $file.usage.count ) )}</span></label></div>
    {/if}
    </div>
    <div class="a4-card-foot"><button type="submit" class="a4-btn a4-btn-outline-danger" name="DeleteButton" value="1">{'Delete the file'|i18n( 'extension/exp_matrix' )}</button></div>
</form>
{/if}
{/if}
{/if}
{/if}

</div></div></div>
</div>
