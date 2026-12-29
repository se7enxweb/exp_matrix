# Renaming files from the content

[Deutsch](de/rename.md)

Change the path in the content and publish. The workflow event, the cron part or `exp:matrix:rename` then copies the file to the new
path and checks the copy.

- Both paths must be where `WriteAccess` allows writing. If not, publishing works, the content points to the old file again, and
  the edit form says so beforehand.
- If there is a file at the new path already, it is used, not overwritten. An editor without `expmatrix/read` can only do that with
  a file that existed when the content was saved; otherwise the content keeps the old file.
- If the old path is marked (nobody checked it, see [security](security.md)), nothing is copied and the new path stays marked.
- The new name needs an accepted ending. Rights (ACL) of the old file are not copied.
- The old file stays. With `DeleteAfterRename=enabled` it is deleted if this extension put it there and no version of any content
  points to it. The version before the rename does, so in practice it stays until old versions are gone.

Each rename is a line in `var/<site>/log/expmatrix.log`.
