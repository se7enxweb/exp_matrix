# Changes

[Deutsch](de/changelog.md)

## 1.0.1 (not released yet)

- Fixed: renaming, moving or copying a very large file may take the storage service 5 minutes. After one minute it was reported as failed,
  although the service finished it.
- Fixed: `exp:matrix:check` never waits for an answer when there is no terminal. It says so and names `--yes`.
- Added: `exp:matrix:check` also asks whether the end of an upload in parts leaves an existing file alone.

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
