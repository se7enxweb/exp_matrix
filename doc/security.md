# Security

[Deutsch](de/security.md)

## The write lock

Every request passes one check right before it is sent, on the finished address and headers.

- `WriteAccess=disabled` (default, also for a missing or unknown value): only reading.
- `WriteAccess=prefix`: new files below `WritePrefix` only. `..`, double slashes, encoded slashes and line breaks are refused.
- In every mode: no file is overwritten (the service itself refuses it, `If-None-Match`); a delete needs the mark this extension put on
  its own files; rights, policies, CORS and lifecycle rules are never changed; folders are never deleted.

The path of an uploaded file can be guessed: folder of the content and name of the file. With `DownloadLinks=signed` that opens nothing,
because the bucket is private and the site asks for the right to read the content. With `DownloadLinks=public` everybody who guesses a
path gets the file. If that matters, use signed links, or `UniqueFolder=enabled` for new uploads. An editor who enters a path learns
whether a file of this name exists, not what is in it.

Two gaps are not the extension's to close:

- S3 has no "do not overwrite" for uploads from the browser. The key of such an upload is new and random. Its signature can be used
  again for 5 minutes. The file is therefore compared (ETag) at each saving and at publishing; one that was exchanged is not
  published, or not given out. When the bucket does not answer, publishing stops with a message to try again. In what is left of the 5 minutes after publishing, the person who uploaded the file can still
  exchange it for one of the same type that is not larger.
- "Do not overwrite" and "delete only the version I mean" are conditions the service must honour. Amazon S3 does. The extension
  also looks before it writes, so only two writes at the same moment are at risk with a service that ignores them. From 1.0.1 on that
  holds for large files in parts too: it looks again right before the parts are put together. In 1.0.0 it looked only at the beginning, so
  with such a service a file that came while a large upload was running could be overwritten.
  `./console exp:matrix:check` tells you which kind yours is; [which services work](compatibility.md) lists those we know.

## Ways in

The last column names the lines of `tests/accesstest.php` and `tests/filetest.php` that prove it, with a visitor, a member, an editor, a user who may
only read the bucket, and an administrator.

| Way in | Who may | What is checked | Tests |
|---|---|---|---|
| Download link `expmatrix/download` | everyone | right to read the content and this version, right datatype. Signed links: the path is not marked (below). Public links: nothing is signed, the visitor is sent to the plain address | download, drafts of others, public links |
| Edit form | editors of the object | kernel rights, form token, ending, size, path, uploads per hour; the server makes the key | edit form |
| Browser upload `expmatrix::form` | owner of the open draft | POST, form token, edit right now, ending, size, uploads per hour; the signature is for one new key, one type, one largest size, 5 minutes. On saving and publishing: arrived, our mark, same size and type, not exchanged | browser upload, saving, number of uploads |
| File manager: pages, open, preview | `expmatrix/read` | policy; names are escaped; previews only for pictures by their first bytes, with `nosniff` and a policy that runs nothing | file manager, names, previews |
| Upload queue and file functions (`expmatrix/panel`) | `expmatrix/read`, changes also `upload` or `manage` | policy, POST, form token, write lock, ending, size, never overwrites | `tests/paneltest.php` |
| File manager: upload, folder | `expmatrix/upload` | policy, POST, form token, write lock, ending, size | file manager |
| File manager: rename, delete | `expmatrix/manage` | the same, and: only files this extension put there are deleted; content that uses a file is shown first | file manager |
| Workflow event, cron part | whoever publishes; the server | write lock; copies to a free path, checks the copy; ending; does nothing when the old path is marked; does not take over a file of somebody else | rename event, a second rename |
| Imports and APIs over the web, commands that run for a limited user | their users | the path is checked as in the edit form, also in an application server that runs as a command (Exponential Velocity); a package keeps marks | import, fromString, package |
| Commands | shell users of the server | do nothing when called over the web | commands and tests |
| Template operators | authors of templates | `expmatrix_signed_url` with an attribute is `expmatrix_link`; with a path it signs only below `SignedUrlFolders[]` (empty by default), for everybody who sees the page | expmatrix_signed_url |
| Old names of ezs3upload | as above | the same code; the two signing operators give an empty string | old and new active |

## Good to know

- **No cache keeps an answer.** The download link and the file manager send `Cache-Control: private, no-store` with everything,
  refusals too. Otherwise a cache in front of the site could answer "not found" long after the content was shown.
- **A signed address works for everybody who has it** until it ends (`SignedLinkSeconds`).
- **`expmatrix/read` opens the whole bucket.** Give it to people you would give the bucket to.
- **Marked paths.** An editor without `expmatrix/read` can enter a path without a file, as the new name of the own file, and with
  public links the path of any file. Such a path is marked. Signed links do not give out a marked path, and a rename leaves its
  file alone. The mark goes when the rename puts the own file there, when another path is entered, or when a user with
  `expmatrix/read` ticks the box in the edit form. Saving alone does not take it away.
- Commands on the server are trusted while nobody is signed in, or an administrator: a path they store is not marked. A program that
  runs for a limited user, such as an MCP server on stdin and stdout, is asked like the web.
- An editor can find out whether a path exists, because an existing file is refused and a missing one is not.
- With `DownloadLinks=public` the bucket alone decides who gets a file. When you change to `signed`, marked paths stay closed. Paths
  from the time of ezs3upload have no marks: look through them first, because readers of the content get those files from then on.
- **A rename does not copy the rights (ACL) of an object.** The new file has the rights the bucket gives to new files. If single
  files were made public with an ACL, a renamed one is private until you change that in the bucket.
- When the database cannot say whether content uses a file, the file counts as used and is not deleted.
- Pictures, PDF, sound and video open in the browser, from the address of the bucket and never from your site's. Everything
  else is a download.
- Pages name neither the bucket's address nor its keys when something fails; `error.log` has the reason.
- Override templates made for ezs3upload can hold its old upload script, which does not know the write lock. Remove them.
- The rights of the key are the second lock: [INSTALL.md](../INSTALL.md).
