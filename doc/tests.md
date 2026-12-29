# Tests

[Deutsch](de/tests.md)

All tests use `tests/fakes3.php`, a small stand-in for S3 on the same machine, and invented keys. None of them reaches a real bucket.

| Test | Needs | Shows |
|---|---|---|
| `php extension/exp_matrix/tests/locktest.php` | PHP | the write lock, both settings files, the client; its signature equals the kernel's |
| `php extension/exp_matrix/tests/pathtest.php` | an installation, no database changes | datatype, event, commands and cron keep to the lock |
| `php extension/exp_matrix/tests/accesstest.php` | a **throwaway** installation with a web server | who may do what, over HTTP; it makes users, roles and content. The head of the file says how |
| `php extension/exp_matrix/tests/paneltest.php` | the same installation | the server functions behind the upload queue: policies, form token, paths, taken names, trying again |
| `php extension/exp_matrix/tests/partstest.php` | the same installation, PHP takes forms of 9 MB | large files in parts: rights, the ticket, wrong sizes, a taken name, lost answers, cleaning up |
| `php extension/exp_matrix/tests/filetest.php` | the same installation, a second siteaccess with public links | which file a path may give out; rename, delete, import, uploads, `exp:matrix:check` |
| `php extension/exp_matrix/tests/migratetest.php` | a **throwaway** installation | moving over from ezs3upload, failing half way, and back |
| `php extension/exp_matrix/tests/sqltest.php` | an installation, no database | the statements are ones every engine understands |

Run for 1.0.0: everything with SQLite on PHP 8.0, 8.2 and 8.5; the three tests for throwaway installations also with MariaDB 11.4 and
PostgreSQL 16; accesstest and filetest also with Exponential Velocity as the web server. MongoDB: only the conditions of the
statements, through the translation of its driver. Oracle: only the text of the statements. Neither was run with a server.
