{* Whether everyone can have a file: state is yes, no or unknown *}
{if $state|eq( 'yes' )}<span class="a4-tag is-warn">{'Public'|i18n( 'extension/exp_matrix' )}</span>{elseif $state|eq( 'no' )}<span class="a4-tag is-ok">{'Private'|i18n( 'extension/exp_matrix' )}</span>{else}<span class="a4-tag">{'Not known'|i18n( 'extension/exp_matrix' )}</span>{/if}
