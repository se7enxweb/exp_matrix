{* The upload queue of the file manager and of the edit form: id, max_size and part_size (bytes; 0: no parts), class_attribute (id or 0), folder, of (the name of the field, '' for none:
   an edit form may have several queues, and a screen reader has to tell them apart).
   No field here has a name and there is no form, so it may stand inside of the edit form. Hidden without JavaScript.
   The script asks expmatrix/panel; no key and no signature is ever in this page. *}
{def $named=cond( $of|ne( '' ), concat( ': ', $of ), '' )}
<div class="a4-stack a4-expmatrix-uploads" hidden role="group" aria-label="{'Upload files'|i18n( 'extension/exp_matrix' )|wash}{$named|wash}" data-expmatrix-uploads data-url={'expmatrix/panel'|ezurl} data-folder="{$folder|wash}" data-max-size="{$max_size}" data-part-size="{$part_size}" data-class-attribute="{$class_attribute}" data-at-once="{ezini( 'MatrixSettings', 'UploadsAtOnce', 'expmatrix.ini' )}"
    data-text-waiting="{'waiting'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-looking="{'looking at the name'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-uploading="{'uploading, %percent %'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-storing="{'part %part of %parts is being stored, %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-checking="{'checking in the bucket, %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-done="{'done'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-failed="{'failed: %reason'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-cancelled="{'cancelled'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-taken="{'the name is taken'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-retry="{'%reason, trying again in %seconds s (%try of %tries)'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-lost="{'connection lost'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-busy="{'the server is busy (%status)'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-stalled="{'nothing moved for %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-refused="{'The site did not carry this out.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-toolarge="{'The file is too large. The largest size is %size.'|i18n( 'extension/exp_matrix',, hash( '%size', $max_size|si( byte ) ) )|wash}"
    data-text-figures="{'%percent % - %sent of %total - %done of %files files'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-speed="{'%speed per second'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-left="{'about %time left'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-timeseconds="{'%seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-timeminutes="{'%minutes min %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-timehours="{'%hours h %minutes min'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nownames="{'Uploading %names'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowstoring="{'Parts are sent and being stored in the bucket, %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowchecking="{'Everything is sent. The files are being checked in the bucket, %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowretry="{'%reason. Trying again in %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowstalled="{'Nothing moved for %seconds s. After %limit s the file is sent again.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowpaused="{'Paused. Files waiting: %n'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowready="{'Files ready to upload: %n'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowlooking="{'Looking whether the names are free, %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-nowsession="{'You are signed out, or the page is too old. Sign in again in another tab: the uploads go on by themselves. Nothing is lost. Waiting for %seconds s'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-summary="{'Finished: %done of %files files are in the bucket.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-summarybad="{'%failed failed, %cancelled cancelled.'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-conflict="{'These names are taken in this folder (%n): %names'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-cancelone="{'Cancel %name'|i18n( 'extension/exp_matrix' )|wash}"
    data-text-retryone="{'Try %name again'|i18n( 'extension/exp_matrix' )|wash}">
    <div class="a4-expmatrix-drop" data-up="drop">
        <span class="a4-icon is-large a4-bi-upload" aria-hidden="true"></span>
        <label for="{$id}_files">{'Drop files or a folder here, or choose files:'|i18n( 'extension/exp_matrix' )}</label>
        <input type="file" multiple id="{$id}_files" data-up="files" data-exp-direct-upload="off" aria-describedby="{$id}_help" />
        <span class="a4-help" id="{$id}_help">{'At most %size for one file. An existing file is never replaced.'|i18n( 'extension/exp_matrix',, hash( '%size', $max_size|si( byte ) ) )} {'Files of folders inside a dropped folder all go into the folder shown.'|i18n( 'extension/exp_matrix' )}</span>
    </div>
    <div class="a4-notice is-warn" data-up="conflict" role="alert" hidden>
        <p data-up="conflicttext"></p>
        <div class="a4-actions">
            <button type="button" class="a4-btn a4-btn-primary" data-up-do="keepboth">{'Upload them all under a new name'|i18n( 'extension/exp_matrix' )}</button>
            <button type="button" class="a4-btn" data-up-do="leaveout">{'Leave them all out'|i18n( 'extension/exp_matrix' )}</button>
        </div>
    </div>
    <div class="a4-card is-soft" data-up="status" hidden>
        <p class="a4-expmatrix-now"><strong data-up="now"></strong></p>
        <div class="a4-meter a4-expmatrix-bar" data-up="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="{'All files'|i18n( 'extension/exp_matrix' )|wash}{$named|wash}"><span></span></div>
        <p class="a4-meta" data-up="figures"></p>
        <div class="a4-actions">
            <button type="button" class="a4-btn a4-btn-primary" data-up-do="start">{'Start the upload'|i18n( 'extension/exp_matrix' )}</button>
            <button type="button" class="a4-btn" data-up-do="pause">{'Pause'|i18n( 'extension/exp_matrix' )}</button>
            <button type="button" class="a4-btn a4-btn-primary" data-up-do="continue">{'Continue'|i18n( 'extension/exp_matrix' )}</button>
            <button type="button" class="a4-btn" data-up-do="retry">{'Try the failed ones again'|i18n( 'extension/exp_matrix' )}</button>
            <button type="button" class="a4-btn a4-btn-outline-danger" data-up-do="cancel">{'Cancel all'|i18n( 'extension/exp_matrix' )}</button>
            <button type="button" class="a4-btn" data-up-do="clear">{'Clear the list'|i18n( 'extension/exp_matrix' )}</button>
        </div>
    </div>
    <ul class="a4-expmatrix-queue" data-up="queue" aria-label="{'Files to upload'|i18n( 'extension/exp_matrix' )|wash}{$named|wash}"></ul>
    <p class="a4-sr-only" role="status" data-up="spoken"></p>
</div>
{ezscript_require( 'expmatrix_uploads.js' )}
{undef $named}
