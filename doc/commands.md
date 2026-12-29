# Commands and cron

[Deutsch](de/commands.md)

Run them as `./console <command>` in the root of the installation; `--help` explains each.

| Command | Options | |
|---|---|---|
| `exp:matrix:upload` | `--file= [--subdirectory=] [--nodeid=] [--removetempfile]` | uploads a local file |
| `exp:matrix:upload-url` | `--url= [--subdirectory=] [--nodeid=] [--removetempfile]` | downloads a file of another site and uploads it |
| `exp:matrix:upload-list` | `--list=files.txt [--subdirectory=] [--removetempfile]` | the same for a list, into existing content |
| `exp:matrix:upload-list-new` | `--list=files.txt [--subdirectory=] [--removetempfile]` | the same, with new content for each file |
| `exp:matrix:rename` | `[--parent-node=] [--hours=] [--min=]` | renames the files of recently changed content |
| `exp:matrix:rename-file` | `--old-path= --new-path=` | copies one file to a new path |
| `exp:matrix:sizes` | `[--store]` | fills in missing sizes |
| `exp:matrix:check` | `[--yes]` | asks the service whether it honours the conditions against overwriting |
| `exp:matrix:migrate` | `[--apply] [--back]` | moves content of ezs3upload to the new names |

Cron part: `php runcronjobs.php expmatrix`. It looks at content of the last `MinsAgo` minutes. The old name `rename_aws_s3_files` works
too.

`exp:matrix:check` tries four things the service must refuse: an upload, a copy, and the end of an upload in parts onto a file that
exists, and a delete that names another version. It makes two empty files in a new folder below `WritePrefix` and deletes them again; it asks before. Without a
terminal, such as in `ssh host './console exp:matrix:check'`, in cron or behind a pipe, it cannot ask: it says so, does nothing and ends with
an error. `--yes` goes on without the question. In a bucket with versioning the old versions of the two files stay. It ends with an error when a condition is ignored, and names every file it could not delete.

The write lock counts for commands as well.
