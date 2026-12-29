{* The folders above a folder or file: crumbs (name, id), last (text of the current step) *}
<nav aria-label="{'Folder'|i18n( 'extension/exp_matrix' )}">
<ol class="a4-crumbs" role="list">
    <li>{if or( $crumbs|count, $last|ne( '' ) )}<a href={'expmatrix/files'|ezurl}>{'Bucket'|i18n( 'extension/exp_matrix' )}</a>{else}<span aria-current="page">{'Bucket'|i18n( 'extension/exp_matrix' )}</span>{/if}</li>
    {foreach $crumbs as $index => $crumb}
    <li>{if or( $index|inc|lt( $crumbs|count ), $last|ne( '' ) )}<a href={concat( 'expmatrix/files/(folder)/', $crumb.id )|ezurl} dir="auto">{$crumb.name|wash}</a>{else}<span aria-current="page" dir="auto">{$crumb.name|wash}</span>{/if}</li>
    {/foreach}
    {if $last|ne( '' )}<li><span aria-current="page" dir="auto">{$last|wash}</span></li>{/if}
</ol>
</nav>
