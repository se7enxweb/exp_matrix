# Changes

[Deutsch](de/changelog.md)

## 1.0.1 (2026-12-29)

- Fixed: renaming, moving or copying a very large file may take the storage service 5 minutes. After one minute it was reported as failed,
  although the service finished it.
- Fixed: `exp:matrix:check` never waits for an answer when there is no terminal. It says so and names `--yes`.
- Added: `exp:matrix:check` also asks whether the end of an upload in parts leaves an existing file alone.
- Fixed: a large upload in parts looks again whether its name is free right before the parts are put together. With a service that ignores
  the condition against overwriting, a file that somebody stored under this name while the upload was running was overwritten. With Amazon S3
  the service itself refuses that, by its documentation.
- Added: [which services work](compatibility.md): what was tested, what the documentation of the providers says, and the settings for each. SeaweedFS,
  RustFS, Versity S3 Gateway, Garage and CloudServer were tested.
- Added: PHP 7.4. The extension needs PHP 7.4 to 8.6 now.
- Added: where the extension is installed and not set up, its commands say so in one sentence and do nothing.
- Fixed: file and folder names keep their letters, `Größe.pdf` as well as names in other scripts. Files that are stored already keep
  the name they have.
- Fixed: in the edit form, a folder that is typed counts for uploads at once, also without *Go there*.
- Fixed: after a new sign-in in another tab, renaming, deleting and new folders in the edit form work without loading the page again.
- Fixed: the page of a file that has the name of a picture and is none shows no broken picture.
- Fixed: in the edit form, the keyboard focus goes back to the button of a row when scrolling closes its menu; sizes are as exact as in
  the file manager.
- Added: the file manager says that a file was uploaded or deleted, or a folder made.
- Added: a file over 5 GB that another program put into the bucket cannot be renamed, moved or copied; the message says why.
- Updated: units of time in German; the list of files fits narrow pages.
- Correction: the notes of 1.0.0 say that files over 5 GB can be uploaded. That was wrong. Uploads end at 5 GB, in parts as well.

## 1.0.0 (2026-12-29)

First version under the name Exponential Matrix, made from ezs3upload 0.4.7.

- Added: file manager in the administration, with rights of its own.
- Added: many files at once in the file manager, with a queue, a progress bar and new tries after a lost connection.
- Added: the file manager in the edit form: choose, upload, rename, copy, move, delete.
- Added: large files go in parts.
- Added: uploads keep their name; `UniqueFolder=enabled` gives each a random folder of its own.
- Added: write lock; signed download links that ask for the right to read the content; safe defaults for new sites.
- Added: `Endpoint` and `PathStyle` for S3 compatible services; `exp:matrix:migrate`; `exp:matrix:check`; German; tests, which GitHub runs for every change.
- Updated: PHP 8.0 to 8.6; signature version 4; sizes above 2 GB; renaming never loses a file.
- Removed: the key of the bucket in the edit form, the file manager that ran on that key in the browser, the Flash upload, the old AWS library.
