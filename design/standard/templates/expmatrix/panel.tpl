{* The file manager in the edit form: attribute, info ($attribute|expmatrix_edit_info), path_field (id of the path's field), id.
   No field here has a name, so the edit form never sends one, and there is no form in the form. Without JavaScript the panel stays
   hidden and the fields below it do the work. The script asks expmatrix/panel; no key and no signature is ever in this page. *}
{def $panel=$info.panel}
<section class="a4-page a4-expmatrix" hidden aria-labelledby="{$id}_title" data-expmatrix-panel data-path-field="{$path_field}" data-class-attribute="{$attribute.contentclassattribute_id}"
    data-url={'expmatrix/panel'|ezurl} data-open={'expmatrix/open'|ezurl} data-start="{$panel.start|wash}" data-link="{$panel.link|wash}" data-link-of="{$attribute.data_text|wash}" data-may-manage="{cond( $panel.may_manage, 1, 0 )}" data-replaces-field="{cond( and( $panel.may_upload, $info.browser_upload|not ), 1, 0 )}"
    data-text-loading="{'Loading ...'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-refused="{'The site did not carry this out. Are you still signed in?'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-bucket="{'Bucket'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-empty="{'This folder is empty.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nothing="{'No file here has these words in its path.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-found="{'%found found, %looked files looked at'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-more="{'More about %name'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-open="{'Open the folder'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-use="{'Use this file'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-download="{'Download'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-copypath="{'Copy the path'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-copylink="{if $panel.signed}{'Copy the link for editors'|i18n( 'extension/exp_matrix' )|wash}{else}{'Copy the link'|i18n( 'extension/exp_matrix' )|wash}{/if}"
    data-text-linkcopied="{if $panel.signed}{'The link for editors is copied. The link for visitors is on the page of the content.'|i18n( 'extension/exp_matrix' )|wash}{else}{'The link is copied.'|i18n( 'extension/exp_matrix' )|wash}{/if}"
    data-text-nolink="{'This file has no link for editors yet: choose the file, store the draft, and copy the link then. The link for visitors is on the page of the content.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-rename="{'Rename'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-copy="{'Copy'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-move="{'Move'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-delete="{'Delete'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-newfolder="{'New folder'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-make="{'Make the folder'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-chosen="{'%name is chosen. Save or publish to keep it.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-copied="{'The path is copied.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-made="{'The folder is made.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-done="{'%done of %all files done.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-oldstays="{'The old file is still there: other content uses it, or this extension did not put it there.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-emptystays="{'An empty folder stays in the bucket. It cannot be deleted here.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-toomany="{'The folder has more than 1000 files. That is too many for this page.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-inside="{'A folder cannot go into itself.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-askfile="{'Delete %name for good?'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-askfolder="{'Delete %n files in %name for good? Files that content uses stay.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-usedby="{'Content uses this file: %names'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-hiddencontent="{'content you may not see'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-unknown="{'The content could not be asked.'|i18n( 'extension/exp_matrix' )|wash}">
    <div class="a4-card is-flush a4-expmatrix-list">
        <div class="a4-card-head">
            <h3 class="a4-card-title" id="{$id}_title">{'File manager'|i18n( 'extension/exp_matrix' )}<span class="a4-sr-only">: {$attribute.contentclass_attribute_name|wash}</span></h3>
            <div class="a4-card-actions">
                <button type="button" class="a4-icon-btn" data-do="back" disabled title="{'Back'|i18n( 'extension/exp_matrix' )|wash}" aria-label="{'Back'|i18n( 'extension/exp_matrix' )|wash}"><span class="a4-icon a4-bi-arrow-left" aria-hidden="true"></span></button>
                <button type="button" class="a4-icon-btn" data-do="home" title="{'Start folder'|i18n( 'extension/exp_matrix' )|wash}" aria-label="{'Start folder'|i18n( 'extension/exp_matrix' )|wash}"><span class="a4-icon a4-bi-bookmark" aria-hidden="true"></span></button>
                <button type="button" class="a4-icon-btn" data-do="refresh" title="{'Refresh'|i18n( 'extension/exp_matrix' )|wash}" aria-label="{'Refresh'|i18n( 'extension/exp_matrix' )|wash}"><span class="a4-icon a4-bi-arrow-clockwise" aria-hidden="true"></span></button>
                {if $panel.may_upload}<button type="button" class="a4-icon-btn" data-do="newfolder" title="{'New folder'|i18n( 'extension/exp_matrix' )|wash}" aria-label="{'New folder'|i18n( 'extension/exp_matrix' )|wash}"><span class="a4-icon a4-bi-plus-lg" aria-hidden="true"></span></button>{/if}
            </div>
        </div>
        <div class="a4-card-body">
            <nav aria-label="{'Folder'|i18n( 'extension/exp_matrix' )|wash}"><ol class="a4-crumbs" data-part="crumbs"></ol></nav>
            <div class="a4-expmatrix-search">
                <label class="a4-sr-only" for="{$id}_search">{'Search in this folder and below'|i18n( 'extension/exp_matrix' )}</label>
                <input type="search" class="a4-input" id="{$id}_search" data-part="search" maxlength="100" placeholder="{'Search in this folder and below'|i18n( 'extension/exp_matrix' )|wash}" />
                <button type="button" class="a4-btn a4-btn-small" data-do="search">{'Search'|i18n( 'extension/exp_matrix' )}</button>
            </div>
            <p class="a4-meta" data-part="found" hidden></p>
            <ul class="a4-expmatrix-rows" data-part="rows" aria-label="{'Folders and files'|i18n( 'extension/exp_matrix' )|wash}"></ul>
            <button type="button" class="a4-btn a4-btn-small" data-do="next" hidden>{'Show more'|i18n( 'extension/exp_matrix' )}</button>
        </div>
    </div>
    <div class="a4-stack a4-expmatrix-main">
        <div class="a4-field">
            <label for="{$id}_folder">{'Folder shown, and folder for uploads'|i18n( 'extension/exp_matrix' )}</label>
            <div class="a4-expmatrix-search">
                <input type="text" class="a4-input" id="{$id}_folder" data-part="folder" maxlength="1000" spellcheck="false" autocomplete="off" />
                <button type="button" class="a4-btn a4-btn-small" data-do="go">{'Go there'|i18n( 'extension/exp_matrix' )}</button>
            </div>
        </div>
        <div class="a4-card is-soft" data-part="selected" hidden>
            <p class="a4-expmatrix-name"><span class="a4-meta">{'Selected:'|i18n( 'extension/exp_matrix' )}</span> <strong data-part="name" dir="auto"></strong></p>
            <div class="a4-actions" data-part="actions"></div>
        </div>
        {if $panel.may_upload}
        <div data-part="uploads">
            {include uri='design:expmatrix/uploads.tpl' id=concat( $id, '_up' ) folder=$panel.start max_size=$panel.max_size part_size=$panel.part_size class_attribute=$attribute.contentclassattribute_id of=$attribute.contentclass_attribute_name}
        </div>
        <div class="a4-notice is-info" data-part="reason" hidden><p></p></div>
        {elseif $panel.reason|ne( '' )}
        <div class="a4-notice is-info"><p>{$panel.reason|wash}</p></div>
        {/if}
        <div class="a4-notice" data-part="message" role="status" hidden></div>
    </div>
    <dialog class="a4-expmatrix-dialog" aria-labelledby="{$id}_dialog">
        <h3 class="a4-h3" id="{$id}_dialog" data-part="title"></h3>
        <div class="a4-stack">
            <p data-part="text" hidden></p>
            <div class="a4-field" hidden><label for="{$id}_target">{'Folder'|i18n( 'extension/exp_matrix' )}</label><input type="text" id="{$id}_target" data-part="target" maxlength="1000" spellcheck="false" autocomplete="off" /></div>
            <div class="a4-field" hidden><label for="{$id}_newname">{'Name'|i18n( 'extension/exp_matrix' )}</label><input type="text" id="{$id}_newname" data-part="newname" maxlength="200" spellcheck="false" autocomplete="off" /></div>
            <label class="a4-check" hidden><input type="checkbox" data-part="repoint" /> {'Change the path in the content that uses the file'|i18n( 'extension/exp_matrix' )}</label>
            <label class="a4-check" hidden><input type="checkbox" data-part="used" /> {'Delete it all the same'|i18n( 'extension/exp_matrix' )}</label>
            <p class="a4-field-error" data-part="problem" role="alert" hidden></p>
            <div class="a4-actions">
                <button type="button" class="a4-btn a4-btn-primary" data-do="confirm"></button>
                <button type="button" class="a4-btn" data-do="cancel">{'Cancel'|i18n( 'extension/exp_matrix' )}</button>
            </div>
        </div>
    </dialog>
    <div class="a4-expmatrix-menu" role="menu" data-part="menu" hidden></div>
</section>
{ezscript_require( 'expmatrix_panel.js' )}
{undef $panel}
