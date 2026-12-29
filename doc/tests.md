# Tests

[Deutsch](de/tests.md)

All tests but `services.sh` use `tests/fakes3.php`, a small stand-in for S3 on the same machine, and all use invented keys. None of them reaches a real bucket.

| Test | Needs | Shows |
|---|---|---|
| `php extension/exp_matrix/tests/locktest.php` | PHP | the write lock, both settings files, the client; its signature equals the kernel's |
| `php extension/exp_matrix/tests/pathtest.php` | an installation, no database changes | datatype, event, commands and cron keep to the lock |
| `php extension/exp_matrix/tests/accesstest.php` | a **throwaway** installation with a web server | who may do what, over HTTP; it makes users, roles and content. The head of the file says how |
| `php extension/exp_matrix/tests/paneltest.php` | the same installation | the server functions behind the upload queue: policies, form token, paths, taken names, trying again |
| `php extension/exp_matrix/tests/partstest.php` | the same installation; the web server's PHP with `upload_max_filesize` and `post_max_size` above 9 MB, such as 64M | large files in parts: rights, the ticket, wrong sizes, a taken name, lost answers, cleaning up |
| `php extension/exp_matrix/tests/filetest.php` | the same installation, a second siteaccess with public links | which file a path may give out; rename, delete, import, uploads, `exp:matrix:check` |
| `php extension/exp_matrix/tests/inactivetest.php` | the throwaway site of `runall.sh`, as its last test | the extension is installed and not active: no setting, class, page, command or cron part of it acts |
| `bash extension/exp_matrix/tests/services.sh` | PHP; a program for containers; for MinIO its program | the client against real services on this machine, one after the other in fixed versions, with an empty bucket and invented keys: lists, names, parts, copies, links, forms, writes at the same moment, the conditions. What a service is known not to do is named in the script. GitHub runs it when the client or this test changes, or by hand. The results are in [Which services work](compatibility.md) |
| `bash extension/exp_matrix/tests/runall.sh sqlite pagetest` | what runall needs, and Playwright for Python with Chromium | the pages in a browser: light and dark, 1440 and 960 px, English and German, keyboard, the folder that is typed, a new sign-in; keeps pictures |
| `php extension/exp_matrix/tests/migratetest.php` | a **throwaway** installation | moving over from ezs3upload, failing half way, and back |
| `php extension/exp_matrix/tests/sqltest.php` | an installation, no database | the statements are ones every engine understands |

## All of them at once

```bash
bash extension/exp_matrix/tests/runall.sh sqlite
```

Run it in the root of an Exponential that you unpacked for this, with its packages (`composer update --no-dev`) and **without a site**. The
script writes settings with invented keys, makes a database, starts the web server of PHP and the stand-in on 127.0.0.1, and runs every
test file. It refuses an installation that has a site. `mysqli` and `postgresql` need an empty database of a server on the same
machine; the head of the script names the variables. `EXPMATRIX_PHP` chooses the PHP.

`bash tests/quick.sh` needs only PHP: the syntax of every file, and locktest.

Both end with an error when PHP calls something in the extension deprecated.

## What runs when

GitHub runs this for every pull request and every change of `main`, with the current `main` of Exponential:

| PHP | Database | Tests |
|---|---|---|
| 7.4 to 8.6, each version | none | syntax and locktest |
| 7.4 | SQLite | all |
| 8.5 and 8.6 | SQLite, MySQL 8.4, MariaDB 11.4, PostgreSQL 16 | all |

The page test runs when a page, its script or its style changes, on PHP 8.6 with SQLite.

By hand for 1.0.0: pathtest, accesstest, paneltest, filetest and partstest with Exponential Velocity as the web server, on PHP 8.5
and 8.6. MongoDB: only the conditions of the statements, through the translation of its driver. Oracle: only the text of the statements.
Neither was run with a server.
