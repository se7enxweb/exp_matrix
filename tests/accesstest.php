<?php
/**
 * Who may do what, asked over HTTP with real users: an anonymous visitor, a member, an editor without rights on the
 * object, an editor with rights, a reader of the bucket, an administrator.
 *
 * ONLY for a throwaway installation: it makes a class, a section, users, roles and content. Run in its root:
 *   php extension/exp_matrix/tests/accesstest.php --throwaway --url=http://127.0.0.1:8080/index.php/<siteaccess>
 *       --fake=<directory of the stand-in for S3> --allow-root-user
 * expmatrix.ini: the stand-in as Endpoint, WriteAccess=prefix, WritePrefix=uploads/, BrowserUpload=enabled, UploadsPerHour=4,
 * no DownloadLinks. The siteaccess is open to visitors.
 */
require_once dirname( __DIR__ ) . '/classes/expmatrixcommandline.php';
if ( !expMatrixCommandLine::is() )
    return;
require __DIR__ . '/accesssite.php';

// ---- download links
foreach ( $browsers as $name => $browser )
{
    $a = $browser->ask( $path( $openObject ) );
    $ok( "download, $name: open content gives a signed address", $signed( $a ) && strpos( $a['headers'], 'no-store' ) !== false, $a['status'] . $a['headers'] );
    $a = $browser->ask( $path( $closedObject ) );
    $ok( "download, $name: closed content " . ( $name === 'administrator' ? 'gives it' : 'gives nothing' ), $signed( $a ) === ( $name === 'administrator' ) && ( $name === 'administrator' || strpos( $a['headers'] . $a['body'], "closed.pdf" ) === false ), $a['status'] );
}
$map = $openObject->dataMap();
foreach ( array( 'another datatype' => $path( $openObject, 'title' ), 'a version that is not there' => 'expmatrix/download/' . $map['file']->attribute( 'id' ) . '/99', 'no version' => 'expmatrix/download/' . $map['file']->attribute( 'id' ),
                 'an attribute that is not there' => 'expmatrix/download/99999999/1', 'words' => "expmatrix/download/1'or'1/1" ) as $what => $url )
{
    $a = $anonymous->ask( $url );
    $ok( "download, $what: nothing", !$signed( $a ) && $a['status'] >= 400, $a['status'] );
}
parse_str( (string)parse_url( $browsers['member']->ask( $path( $openObject ) )['location'], PHP_URL_QUERY ), $query );
$ok( 'download: a PDF is shown, for 300 seconds', $query['X-Amz-Expires'] === '300' && $query['response-content-type'] === 'application/pdf' && strpos( $query['response-content-disposition'], 'inline;' ) === 0, json_encode( $query ) );

// asked without a cookie: with one the kernel sends no-store by itself
$noStore = function ( $a ) { return preg_match_all( '/^cache-control:(.*)$/m', $a['headers'], $m ) === 1 && trim( $m[1][0] ) === 'private, no-store'; };
foreach ( array( 'the signed address' => array( $path( $openObject ), 302 ), 'the refusal of closed content' => array( $path( $closedObject ), 0 ),
                 'the refusal of a version that is not there' => array( 'expmatrix/download/' . $map['file']->attribute( 'id' ) . '/99', 404 ),
                 'the refusal of an attribute that is not there' => array( 'expmatrix/download/99999999/1', 404 ), 'the refusal of another datatype' => array( $path( $openObject, 'title' ), 0 ) ) as $what => $case )
{
    $a = ( new expMatrixTestBrowser() )->ask( $case[0] );
    $ok( "no cache keeps, download: $what", $noStore( $a ) && ( $case[1] ? $a['status'] === $case[1] : $a['status'] >= 400 ), $a['status'] . $a['headers'] );
}

// ---- drafts of others
eZUser::setCurrentlyLoggedInUser( $editor, $editor->attribute( 'contentobject_id' ) );
$secretDraft = $make( 'Draft', "uploads/$run/open.pdf", 1 );
list( $version, $map ) = $draft( $secretDraft, $other );
$map['file']->setAttribute( 'data_text', "uploads/$run/other.pdf" );
$map['file']->store();
$draftPath = 'expmatrix/download/' . $map['file']->attribute( 'id' ) . '/' . $map['file']->attribute( 'version' );
foreach ( array( 'visitor', 'member' ) as $name )
    $ok( "download, $name: the draft of somebody else gives nothing", !$signed( $browsers[$name]->ask( $draftPath ) ) );

// ---- the edit form
list( $version, $map ) = $draft( $openObject, $editor );
$id = $map['file']->attribute( 'id' );
$number = $map['file']->attribute( 'version' );
$save = function ( $browser, $key, $button = 'StoreButton', $token = true ) use ( $openObject, $map, $number, $id ) {
    return $browser->ask( 'content/edit/' . $openObject->attribute( 'id' ) . "/$number/eng-US", array( 'ContentObjectAttribute_id' => array( $map['title']->attribute( 'id' ), $id ),
        'ContentObjectAttribute_ezstring_data_text_' . $map['title']->attribute( 'id' ) => 'Open', "ContentObjectAttribute_expmatrix_path_$id" => $key, $button => '1' ), $token );
};
$stored = function () use ( $id, $number ) { return eZContentObjectAttribute::fetch( $id, $number, false ); };
$a = $save( $browsers['editor'], "uploads/$run/closed.pdf" );
$ok( 'edit form, editor: the path of a file of other content is refused', $stored()['data_text'] === "uploads/$run/open.pdf" && strpos( $a['body'], 'You may not link to this file' ) !== false, $a['status'] . strip_tags( $a['body'] ) );
foreach ( array( '../secret', '/etc/passwd', 'a//b', "uploads/a\nb" ) as $key )
{
    $save( $browsers['editor'], $key );
    $ok( 'edit form, editor: ' . json_encode( $key ) . ' is refused', $stored()['data_text'] === "uploads/$run/open.pdf", $stored()['data_text'] );
}
$save( $browsers['editor'], "uploads/$run/no-token.pdf", 'StoreButton', false );
$ok( 'edit form: without the form token nothing is stored', $stored()['data_text'] === "uploads/$run/open.pdf" );
$save( $browsers['member'], "uploads/$run/member.pdf" );
$ok( 'edit form, member: nothing is stored', $stored()['data_text'] === "uploads/$run/open.pdf" );

// ---- uploads from the browser
$form = "ezjscore/call/expmatrix::form::$id::$number?ContentType=json";
$ask = function ( $browser, $post = array( 'name' => 'my file.pdf', 'size' => 8 ), $token = true, $url = '' ) use ( $form ) {
    $a = $browser->ask( $url !== '' ? $url : $form, $post, $token );
    $json = json_decode( $a['body'], true );
    return is_array( $json ) && isset( $json['content'] ) && is_array( $json['content'] ) ? $json['content'] : array( 'raw' => $a['status'] . $a['body'] );
};
foreach ( array( 'visitor' => $anonymous, 'member' => $browsers['member'], 'administrator, who did not make the draft' => $browsers['administrator'] ) as $name => $browser )
{
    $a = $ask( $browser );
    $ok( "browser upload, $name: no signature", !isset( $a['fields'] ), json_encode( $a ) );
}
$a = $ask( $browsers['editor'], null );
$ok( 'browser upload: GET gives no signature', !isset( $a['fields'] ), json_encode( $a ) );
$a = $ask( $browsers['editor'], array( 'name' => 'a.pdf', 'size' => 8 ), false );
$ok( 'browser upload: without the form token no signature', !isset( $a['fields'] ), json_encode( $a ) );
foreach ( array( 'php' => array( 'name' => 'a.php', 'size' => 8 ), 'php.jpg' => array( 'name' => 'a.php.jpg', 'size' => 8 ), 'svg' => array( 'name' => 'a.svg', 'size' => 8 ), 'an ending that is not on the list' => array( 'name' => 'a.xyz', 'size' => 8 ),
                 'too large' => array( 'name' => 'a.pdf', 'size' => 1048576 * 1024 + 1 ), 'no size' => array( 'name' => 'a.pdf' ) ) as $what => $post )
{
    $a = $ask( $browsers['editor'], $post );
    $ok( "browser upload, $what: no signature", !isset( $a['fields'] ) && isset( $a['error'] ), json_encode( $a ) );
}
list( $closedVersion, $closedMap ) = $draft( $closedObject, $editor );
$a = $ask( $browsers['editor'], array( 'name' => 'a.pdf', 'size' => 8 ), true, 'ezjscore/call/expmatrix::form::' . $closedMap['file']->attribute( 'id' ) . '::' . $closedMap['file']->attribute( 'version' ) . '?ContentType=json' );
$ok( 'browser upload, editor: own draft of content that may not be edited (any more): no signature', !isset( $a['fields'] ) && isset( $a['error'] ), json_encode( $a ) );
$a = $ask( $browsers['editor'], array( 'name' => '../../closed.pdf', 'size' => 8, 'key' => 'Media/x.pdf' ) );
$key = isset( $a['fields']['key'] ) ? $a['fields']['key'] : '';
$policy = json_decode( base64_decode( isset( $a['fields']['policy'] ) ? $a['fields']['policy'] : '' ), true );
$ok( 'browser upload, editor: the server makes the key', (bool)preg_match( '#^uploads/([^/]+/)*[0-9a-f]{12}/closed\.pdf\z#', $key ), json_encode( $a ) );
$ok( '... the signature is for this key, size and type only', in_array( array( 'eq', '$key', $key ), $policy['conditions'], true ) && in_array( array( 'content-length-range', 1, 8 ), $policy['conditions'], true )
     && in_array( array( 'eq', '$content-type', 'application/pdf' ), $policy['conditions'], true ) && strpos( json_encode( $policy ), 'starts-with' ) === false && strtotime( $policy['expiration'] ) - time() <= 900 );
$mark = array( expMatrixLock::MARK_HEADER => $a['fields'][expMatrixLock::MARK_HEADER], 'content-type' => 'application/pdf' );
$save( $browsers['editor'], $key );
$ok( 'saving before the file has arrived is refused', $stored()['data_text'] === "uploads/$run/open.pdf" );
$seed( $key, 'other size!', $mark );
$save( $browsers['editor'], $key );
$ok( 'saving with another size is refused', $stored()['data_text'] === "uploads/$run/open.pdf" );
$seed( $key, '%PDF 123', array( 'content-type' => 'text/html' ) + $mark );
$save( $browsers['editor'], $key );
$ok( 'saving with another type is refused', $stored()['data_text'] === "uploads/$run/open.pdf" );
$seed( $key, '%PDF 123', $mark );
$save( $browsers['editor'], $key );
$ok( 'saving the finished upload works', $stored()['data_text'] === $key && (int)$stored()['data_float'] === 8, json_encode( $stored() ) );
for ( $i = 0; $i < 6; $i++ )
    $a = $ask( $browsers['editor'], array( 'name' => 'a.pdf', 'size' => 8 ) );
$ok( 'browser upload: too many in an hour are refused', !isset( $a['fields'] ) && isset( $a['error'] ), json_encode( $a ) );

// ---- a path without a file
$future = "uploads/$run/salaries.pdf";
$save( $browsers['editor'], $future, 'PublishButton' );
$now = eZContentObject::fetch( $openObject->attribute( 'id' ) );
$ok( 'a path without a file can be published, for a rename', trim( $now->dataMap()['file']->attribute( 'data_text' ) ) === $future, $now->dataMap()['file']->attribute( 'data_text' ) );
$seed( $future, '%PDF secret' );
foreach ( $browsers as $name => $browser )
    $ok( "download, $name: the file somebody puts there later is not given out", !$signed( $browser->ask( $path( $now ) ) ) );
eZUser::setCurrentlyLoggedInUser( $editor, $editor->attribute( 'contentobject_id' ) );
expMatrixRename::run( $now );
$now = eZContentObject::fetch( $openObject->attribute( 'id' ), true );
$ok( 'the rename event does not take that file over', !$signed( $browsers['editor']->ask( $path( $now ) ) ) || trim( $now->dataMap()['file']->attribute( 'data_text' ) ) !== $future );
$ok( 'an import by the editor cannot point to a file of others', expMatrixFiles::store( $now->dataMap()['file'], "uploads/$run/closed.pdf" ) === false );

// ---- the file manager
$enc = array( 'expMatrixManager', 'encode' );
$pages = array( 'files' => 'expmatrix/files', 'file' => 'expmatrix/file/' . $enc( "uploads/$run/closed.pdf" ), 'open' => 'expmatrix/open/' . $enc( "uploads/$run/closed.pdf" ), 'preview' => 'expmatrix/preview/' . $enc( "uploads/$run/sea.png" ) );
$seed( "uploads/$run/sea.png", "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 100 ) );
foreach ( array( 'visitor', 'member', 'editor' ) as $name )
    foreach ( $pages as $what => $url )
    {
        $a = $browsers[$name]->ask( $url );
        $ok( "file manager, $name: $what gives nothing", !$signed( $a ) && strpos( $a['body'], 'closed.pdf' ) === false && strpos( $a['body'], 'expmatrix-search' ) === false && strpos( $a['headers'], 'image/' ) === false, $a['status'] );
    }
$ok( 'file manager, reader: a page of the bucket', strpos( $browsers['reader']->ask( $pages['files'] )['body'], 'expmatrix-search' ) !== false );
$ok( 'file manager, reader: opens a file', $signed( $browsers['reader']->ask( $pages['open'] ) ) );
foreach ( $pages as $what => $url )
{
    $a = ( new expMatrixTestBrowser() )->ask( $url );
    $ok( "no cache keeps, file manager: the refusal of $what without the policy", $noStore( $a ) && $a['status'] >= 400, $a['status'] . $a['headers'] );
}
$none = $enc( "uploads/$run/none.png" );
foreach ( array( 'the list' => array( 'expmatrix/files', 200 ), 'the list, a wrong address' => array( 'expmatrix/files/(folder)/!!!', 404 ), 'a file' => array( $pages['file'], 200 ),
                 'a file that is not there' => array( "expmatrix/file/$none", 404 ), 'open' => array( $pages['open'], 302 ), 'open, a wrong address' => array( 'expmatrix/open/!!!', 404 ),
                 'a preview' => array( $pages['preview'], 200 ), 'a preview that is none' => array( "expmatrix/preview/$none", 404 ),
                 'the way to a search' => array( 'expmatrix/files', 302, array( 'FindFilesButton' => '1', 'SearchText' => 'sea' ) ) ) as $what => $case )
{
    $a = $browsers['reader']->ask( $case[0], isset( $case[2] ) ? $case[2] : null );
    $ok( "no cache keeps, file manager: $what", $noStore( $a ) && $a['status'] === $case[1], $a['status'] . $a['headers'] );
}
file_put_contents( $options['fake'] . '/upload.txt', 'hello' );
$before = $writes();
$changes = array( 'upload' => array( 'expmatrix/files/(folder)/' . $enc( 'uploads/' ), array( 'UploadButton' => '1', 'UploadFile' => new CURLFile( $options['fake'] . '/upload.txt', 'text/plain', "$run.txt" ) ) ),
                  'new folder' => array( 'expmatrix/files/(folder)/' . $enc( 'uploads/' ), array( 'NewFolderButton' => '1', 'FolderName' => "folder$run" ) ),
                  'rename' => array( $pages['file'], array( 'RenameButton' => '1', 'NewName' => "uploads/$run/moved.pdf" ) ),
                  'delete' => array( $pages['file'], array( 'DeleteButton' => '1', 'DeleteUsed' => '1' ) ) );
foreach ( array( 'visitor', 'member', 'editor', 'reader' ) as $name )
    foreach ( $changes as $what => $change )
    {
        $browsers[$name]->ask( $change[0], $change[1] );
        $ok( "file manager, $name: $what changes nothing", $writes() === $before );
    }
foreach ( $changes as $what => $change )
{
    $browsers['administrator']->ask( $change[0], $change[1], false );
    $ok( "file manager, administrator without the form token: $what changes nothing", $writes() === $before );
    $browsers['administrator']->ask( $change[0] . '?' . http_build_query( array_filter( $change[1], 'is_string' ) ) );
    $ok( "file manager, administrator by GET: $what changes nothing", $writes() === $before );
}
foreach ( array( 'Media/x.txt', '../x.txt', 'uploads/../Media/x.txt', "uploads/$run/x.php", "uploads/$run/other.pdf" ) as $target )
{
    $browsers['administrator']->ask( $pages['file'], array( 'RenameButton' => '1', 'NewName' => $target ) );
    $ok( "file manager, administrator: rename to $target changes nothing", $writes() === $before );
}
$browsers['administrator']->ask( $pages['file'], array( 'DeleteButton' => '1', 'DeleteUsed' => '1' ) );
$ok( 'file manager, administrator: a file this extension did not put there stays', $writes() === $before && $inBucket( "uploads/$run/closed.pdf" ) );
$a = $browsers['administrator']->ask( $changes['upload'][0], $changes['upload'][1] );
$ok( 'no cache keeps, file manager: the way to an uploaded file', $noStore( $a ) && $a['status'] === 302, $a['status'] . $a['headers'] );
$ok( 'file manager, administrator: upload works', $writes() === $before + 1 && $inBucket( "uploads/$run.txt" ), $a['status'] . strip_tags( $a['body'] ) );

// ---- names from the bucket, addresses made by hand
$evil = "uploads/$run/\"><img src=x onerror=alert(1)>.jpg";
$seed( $evil, "\xFF\xD8\xFF" . str_repeat( 'x', 50 ) );
foreach ( array( 'list' => 'expmatrix/files/(folder)/' . $enc( "uploads/$run/" ), 'file' => 'expmatrix/file/' . $enc( $evil ), 'search' => 'expmatrix/files/(folder)/' . $enc( "uploads/$run/" ) . '/(search)/' . $enc( '"><img src=x onerror=alert(1)>' ),
                 'folder' => 'expmatrix/files/(folder)/' . $enc( '"><img src=x onerror=alert(1)>/' ) ) as $what => $url )
{
    $a = $browsers['administrator']->ask( $url );
    $ok( "a name with markup is text, $what", $a['status'] === 200 && strpos( $a['body'], '<img src=x' ) === false && strpos( $a['body'], '&lt;img src=x' ) !== false, $a['status'] );
}
$seed( 'Media/outside.txt', 'x' );
$a = $browsers['reader']->ask( 'expmatrix/files/(folder)/' . $enc( "uploads/$run/" ) . '/(next)/' . $enc( base64_encode( 'A' ) ) );
$ok( 'a page mark made by hand does not leave the folder', $a['status'] === 200 && strpos( $a['body'], 'outside.txt' ) === false && strpos( $a['body'], 'open.pdf' ) !== false, $a['status'] );
foreach ( array( '(folder)/!!!', '(folder)/' . $enc( "a\0/" ), '(folder)/' . $enc( 'no-slash' ), '(next)/***' ) as $url )
    $ok( "an address that is none: $url", $browsers['reader']->ask( "expmatrix/files/$url" )['status'] === 404 );

// ---- previews
$a = $browsers['reader']->ask( $pages['preview'] );
foreach ( array( 'content-type: image/png', 'x-content-type-options: nosniff', 'content-disposition: inline; filename="preview.png"', "content-security-policy: default-src 'none'; sandbox", 'private' ) as $header )
    $ok( "preview has $header", $a['status'] === 200 && strpos( $a['headers'], $header ) !== false, $a['headers'] );
$ok( 'preview has one policy only', preg_match_all( '/^content-security-policy:/m', $a['headers'] ) === 1 && strlen( $a['body'] ) === 108, $a['headers'] );
foreach ( array( 'html named png' => '<script>alert(1)</script>', 'svg named png' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'larger than the limit' => "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 5242880 ), 'empty' => '' ) as $what => $body )
{
    $seed( "uploads/$run/fake.png", $body );
    $a = $browsers['reader']->ask( 'expmatrix/preview/' . $enc( "uploads/$run/fake.png" ) );
    $ok( "no preview: $what", $a['status'] === 404 && strpos( $a['body'], 'alert(1)' ) === false && strpos( $a['headers'], 'image/' ) === false, $a['status'] . $a['headers'] );
}

$seed( "uploads/$run/late.png", str_repeat( 'x', 20 ) . "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 100 ) );
$a = $browsers['reader']->ask( 'expmatrix/preview/' . $enc( "uploads/$run/late.png" ) );
$ok( 'preview: nothing of a file is sent before its first bytes are a picture', $a['status'] === 404 && strpos( $a['headers'], 'filename="preview' ) === false && strpos( $a['body'], 'xxxxxxxxxxxxxxxxxxxx' ) === false, $a['headers'] );

// ---- what S3 is told to answer: the type by the ending, a name that cannot leave the header
$seed( "uploads/$run/page.jpg", '<script>alert(1)</script>', array( 'content-type' => 'text/html' ) );
parse_str( (string)parse_url( $browsers['reader']->ask( 'expmatrix/open/' . $enc( "uploads/$run/page.jpg" ) )['location'], PHP_URL_QUERY ), $query );
$ok( 'a page stored under the name of a picture is sent as a picture', $query['response-content-type'] === 'image/jpeg', json_encode( $query ) );
$ok( '... and has no preview', $browsers['reader']->ask( 'expmatrix/preview/' . $enc( "uploads/$run/page.jpg" ) )['status'] === 404 );
$name = "Grüße \"x\"; filename=evil.html\r\nSet-Cookie: a=b\\ 日本.html";
$a = $browsers['reader']->ask( 'expmatrix/open/' . $enc( "uploads/$run/$name" ) );
parse_str( (string)parse_url( $a['location'], PHP_URL_QUERY ), $query );
$disposition = isset( $query['response-content-disposition'] ) ? $query['response-content-disposition'] : '';
$ok( 'a name with quotes, line breaks and other letters stays inside the header', (bool)preg_match( '/^attachment; filename="[A-Za-z0-9._ -]+"; filename\*=UTF-8\'\'[A-Za-z0-9._~%-]+\z/', $disposition ), $disposition );
$ok( '... and is complete in filename*', rawurldecode( substr( (string)strrchr( $disposition, "'" ), 1 ) ) === $name && strpos( $a['headers'], "\nset-cookie: a=b" ) === false, $disposition );
$ok( '... and is no page', $query['response-content-type'] === 'application/octet-stream' );

// ---- the files of the extension called over the web
$probe = stream_socket_server( 'tcp://127.0.0.1:0' );
$port = (int)substr( strrchr( stream_socket_get_name( $probe, false ), ':' ), 1 );
fclose( $probe );
$server = proc_open( array( PHP_BINARY, '-S', "127.0.0.1:$port", '-t', getcwd() ), array( array( 'file', '/dev/null', 'r' ), array( 'file', '/dev/null', 'a' ), array( 'file', '/dev/null', 'a' ) ), $pipes );
usleep( 700000 );
$before = $writes();
$loud = array();
foreach ( array_merge( glob( dirname( __DIR__ ) . '/bin/php/*.php' ), glob( __DIR__ . '/*.php' ) ) as $file )
{
    $name = substr( $file, strlen( dirname( __DIR__ ) ) + 1 );
    $answer = trim( str_replace( '#!/usr/bin/env php', '', (string)@file_get_contents( "http://127.0.0.1:$port/extension/exp_matrix/$name" ) ) );
    if ( $answer !== '' )
        $loud[] = $name;
}
proc_terminate( $server );
$ok( 'commands and tests do nothing over the web', !$loud && $writes() === $before, implode( ', ', $loud ) );
// ... and in the web server of the site itself, which may be one that runs as a command: no answer, or a page of the site
$loud = array();
$root = preg_replace( '#^(https?://[^/]+).*#', '$1', $options['url'] );
foreach ( array_merge( glob( dirname( __DIR__ ) . '/bin/php/*.php' ), array( dirname( __DIR__ ) . '/cronjobs/expmatrixrename.php' ) ) as $file )
{
    $name = substr( $file, strlen( dirname( __DIR__ ) ) + 1 );
    $a = ( new expMatrixTestBrowser( '', $root ) )->ask( "extension/exp_matrix/$name" );
    if ( $a['status'] < 400 && trim( str_replace( '#!/usr/bin/env php', '', $a['body'] ) ) !== '' && stripos( $a['body'], '<html' ) === false )
        $loud[] = $name . ' ' . $a['status'] . ' ' . substr( trim( $a['body'] ), 0, 80 );
}
$ok( 'commands do nothing in the web server of the site', !$loud && $writes() === $before, implode( ', ', $loud ) );

// ---- the old extension active as well: the template of this one has to win
$old = eZExtension::baseDirectory() . '/ezs3upload';
$made = !is_dir( $old ) && mkdir( $old );
$ini = eZINI::instance();
$active = $ini->variable( 'ExtensionSettings', 'ActiveExtensions' );
$ini->setVariable( 'ExtensionSettings', 'ActiveExtensions', array_merge( $active, array( 'ezs3upload' ) ) );
eZExtension::clearActiveExtensionsMemoryCache();
$type = eZDataType::create( 'ezs3upload' );
$ok( 'old and new extension active: a warning, and never the old templates', expMatrixMigration::conflict() !== '' && $type->editTemplate( null ) === 'expmatrix' && $type->viewTemplate( null ) === 'expmatrix' );
$ini->setVariable( 'ExtensionSettings', 'ActiveExtensions', $active );
eZExtension::clearActiveExtensionsMemoryCache();
if ( $made )
    rmdir( $old );
$ok( 'only the new one: no warning, override templates of the old name count', expMatrixMigration::conflict() === '' && $type->editTemplate( null ) === 'ezs3upload' );

$finish();
