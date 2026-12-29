{* expmatrix/files: the Exponential Matrix File Manager. Shared admin components only (components.css), no script *}
<div class="context-block a4-page">

<div class="box-header"><div class="box-ml">
<h1 class="context-title">{'Exponential Matrix File Manager'|i18n( 'extension/exp_matrix' )}</h1>
</div></div>

<div class="box-bc"><div class="box-ml"><div class="box-content">

{if $warning|ne( '' )}<div class="a4-notice is-warn" role="alert"><p>{$warning|wash}</p></div>{/if}
{foreach $errors as $error}<div class="a4-notice is-bad" role="alert"><p>{$error|wash}</p></div>{/foreach}

{if $message.what|eq( 'deleted' )}<div class="a4-notice is-ok" role="status"><p>{'%name is deleted.'|i18n( 'extension/exp_matrix',, hash( '%name', $message.name ) )|wash}</p></div>{/if}
{if $message.what|eq( 'folder' )}<div class="a4-notice is-ok" role="status"><p>{'The folder %name is made.'|i18n( 'extension/exp_matrix',, hash( '%name', $message.name ) )|wash}</p></div>{/if}

{include uri='design:expmatrix/crumbs.tpl' crumbs=$crumbs last=''}

<form method="post" action={$here|ezurl}>
<div class="a4-filterbar">
    <div class="a4-field">
        <label for="expmatrix-search">{'Search in this folder and below'|i18n( 'extension/exp_matrix' )}</label>
        <input type="search" id="expmatrix-search" name="SearchText" value="{$search|wash}" maxlength="100" />
    </div>
    <div class="a4-actions">
        <button type="submit" class="a4-btn" name="FindFilesButton" value="1">{'Search'|i18n( 'extension/exp_matrix' )}</button>
        {if $search|ne( '' )}<a class="a4-btn a4-btn-ghost" href={$here|ezurl}>{'Clear the search'|i18n( 'extension/exp_matrix' )}</a>{/if}
    </div>
</div>
</form>

{if $list}
{if $may_upload}
<section class="a4-section" aria-labelledby="expmatrix-new-title" data-expmatrix-add>
<div class="a4-section-head"><h2 class="a4-h2" id="expmatrix-new-title">{'Add to this folder'|i18n( 'extension/exp_matrix' )}</h2></div>
{if $upload_reason|ne( '' )}
<div class="a4-notice is-info"><p>{$upload_reason|wash}</p></div>
{else}
{include uri='design:expmatrix/uploads.tpl' id='expmatrix-up' folder=$folder max_size=$queue_size part_size=$part_size class_attribute=0 of=''}
<div class="a4-cards">
    <form class="a4-card" method="post" action={$here|ezurl} enctype="multipart/form-data" data-expmatrix-plain>
        <div class="a4-card-body">
        <div class="a4-field">
            <label for="expmatrix-upload">{'Upload a file'|i18n( 'extension/exp_matrix' )}</label>
            <input type="file" id="expmatrix-upload" name="UploadFile" aria-describedby="expmatrix-upload-help" required="required" />
            <span class="a4-help" id="expmatrix-upload-help">{'At most %size. A file of the same name is never overwritten. A new file is private unless the bucket makes it public.'|i18n( 'extension/exp_matrix',, hash( '%size', $max_size|si( byte ) ) )}</span>
        </div>
        </div>
        <div class="a4-card-foot"><button type="submit" class="a4-btn a4-btn-primary" name="UploadButton" value="1">{'Upload'|i18n( 'extension/exp_matrix' )}</button></div>
    </form>
    <form class="a4-card" method="post" action={$here|ezurl}>
        <div class="a4-card-body">
        <div class="a4-field">
            <label for="expmatrix-folder">{'New folder'|i18n( 'extension/exp_matrix' )}</label>
            <input type="text" id="expmatrix-folder" name="FolderName" maxlength="100" required="required" />
        </div>
        </div>
        <div class="a4-card-foot"><button type="submit" class="a4-btn" name="NewFolderButton" value="1">{'Make the folder'|i18n( 'extension/exp_matrix' )}</button></div>
    </form>
</div>
{/if}
</section>
{/if}

<section class="a4-section" id="expmatrix-list" aria-labelledby="expmatrix-list-title">
<div class="a4-section-head">
    <h2 class="a4-h2" id="expmatrix-list-title">{if $search|ne( '' )}{'Found files'|i18n( 'extension/exp_matrix' )}{else}{'Folders and files'|i18n( 'extension/exp_matrix' )}{/if}</h2>
    {if $search|ne( '' )}<span class="a4-meta">{'%found found, %looked files looked at'|i18n( 'extension/exp_matrix',, hash( '%found', $list.files|count, '%looked', $list.looked ) )}</span>{/if}
</div>
{if or( $list.folders|count, $list.files|count )}
<div class="a4-table-wrap">
<table class="a4-table">
<caption class="a4-sr-only">{'Folders and files'|i18n( 'extension/exp_matrix' )}</caption>
<thead><tr>
    <th scope="col">{'Name'|i18n( 'extension/exp_matrix' )}</th>
    <th scope="col" class="a4-num">{'Size'|i18n( 'extension/exp_matrix' )}</th>
    <th scope="col">{'Type'|i18n( 'extension/exp_matrix' )}</th>
    <th scope="col">{'Changed'|i18n( 'extension/exp_matrix' )}</th>
    <th scope="col">{'Access'|i18n( 'extension/exp_matrix' )}</th>
</tr></thead>
<tbody>
{foreach $list.folders as $row}
<tr>
    <td class="a4-expmatrix-cell"><a href={concat( 'expmatrix/files/(folder)/', $row.id )|ezurl} dir="auto"><strong>{$row.name|wash}/</strong></a></td>
    <td class="a4-num"></td>
    <td>{'Folder'|i18n( 'extension/exp_matrix' )}</td>
    <td></td>
    <td></td>
</tr>
{/foreach}
{foreach $list.files as $row}
<tr>
    <td class="a4-expmatrix-cell"><a href={concat( 'expmatrix/file/', $row.id )|ezurl} dir="auto">{$row.name|wash}</a></td>
    <td class="a4-num a4-nowrap">{$row.size|si( byte )}</td>
    <td>{$row.type|wash}</td>
    <td class="a4-nowrap">{$row.modified|l10n( shortdatetime )}</td>
    <td>{include uri='design:expmatrix/public.tpl' state=$row.public}</td>
</tr>
{/foreach}
</tbody>
</table>
</div>
{else}
<p class="a4-empty">{if $search|ne( '' )}{'No file here has these words in its path.'|i18n( 'extension/exp_matrix' )}{else}{'This folder is empty.'|i18n( 'extension/exp_matrix' )}{/if}</p>
{/if}
{if or( $first_page|not, $next_url|ne( '' ) )}
<div class="a4-actions">
    {if $first_page|not}<a class="a4-btn" href={$first_url|ezurl}>{'First page'|i18n( 'extension/exp_matrix' )}</a>{/if}
    {if $next_url|ne( '' )}<a class="a4-btn" href={$next_url|ezurl}>{if $search|ne( '' )}{'Search on'|i18n( 'extension/exp_matrix' )}{else}{'Next page'|i18n( 'extension/exp_matrix' )}{/if}</a>{/if}
</div>
{/if}
</section>

{/if}

</div></div></div>
</div>
