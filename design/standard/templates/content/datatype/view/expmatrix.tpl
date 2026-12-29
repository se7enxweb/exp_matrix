{* The file of the field on a page: a picture is shown, every other file is a card with its name, its kind and a button.
   A browser opens pictures, PDF, sound and films itself, so the button says "Open" there and "Download" for the rest. *}
{if $attribute.has_content}
{def $em_link = $attribute|expmatrix_link
     $em_name = $attribute.content|trim|explode( '/' )|reverse|extract_left( 1 )|implode( '' )
     $em_end = $em_name|explode( '.' )|reverse|extract_left( 1 )|implode( '' )|downcase}
<div class="expmatrix-file">
{if array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif' )|contains( $em_end )}
    <a class="expmatrix-file-picture" href="{$em_link|wash}"><img src="{$em_link|wash}" alt="{$em_name|wash}" loading="lazy" /></a>
{/if}
    <div class="expmatrix-file-line">
        <span class="expmatrix-file-kind" aria-hidden="true">{$em_end|upcase|wash}</span>
        <span class="expmatrix-file-name">{$em_name|wash}</span>
        <a class="btn btn-primary expmatrix-file-button" href="{$em_link|wash}" aria-label="{if array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'pdf', 'mp3', 'm4a', 'ogg', 'wav', 'mp4', 'webm' )|contains( $em_end )}{'Open'|i18n( 'extension/exp_matrix' )}{else}{'Download'|i18n( 'extension/exp_matrix' )}{/if}: {$em_name|wash}">{if array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'pdf', 'mp3', 'm4a', 'ogg', 'wav', 'mp4', 'webm' )|contains( $em_end )}{'Open'|i18n( 'extension/exp_matrix' )}{else}{'Download'|i18n( 'extension/exp_matrix' )}{/if}</a>
    </div>
</div>
{undef $em_link $em_name $em_end}
{/if}
