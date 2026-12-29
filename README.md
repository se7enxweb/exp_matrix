# Exponential Matrix

**Exponential Matrix File Manager. The S3 compatible file storage datatype and bucket file management for Exponential.**

[Deutsch](README.de.md) · [Installation](INSTALL.md) · [Security](doc/security.md) · [All documents](#documents)

Large files live in a bucket, your content holds their paths, and the site decides who gets them.

- **Datatype**: upload a file in the edit form, choose one that is in the bucket already, or enter its path.
- **Download links that follow your roles**: a visitor who may not read the content gets no link to the file.
- **File manager** in the administration: folders, search, sizes, public or private, preview, upload, rename, delete. It
  shows which content uses a file.
- **Write lock**: nothing is written until you allow it, and then only below the folder you name. A file that exists is
  not overwritten, and only files this extension put there can be deleted.
- **Large files go in parts**, up to 5 GB each, many at once, with a queue, a progress bar and new tries after a lost connection.
- **Rename** by changing the path in the content, with a workflow event or a cron part.
- No key of the bucket is ever in a page.

## Requirements

Exponential 6.0.15, PHP 7.4 to 8.6 with curl, json, mbstring and SimpleXML, and the extension ezformtoken for the file
manager. A bucket at Amazon S3, or another service that speaks the S3 protocol, set as `Endpoint`: SeaweedFS, RustFS and Versity S3
Gateway passed all our tests; others work with limits, and some not at all. [Which services work](doc/compatibility.md) says
it for each, and `./console exp:matrix:check` for yours.

## Install

```bash
composer require se7enxweb/exp_matrix
```

The package is on [Packagist](https://packagist.org/packages/se7enxweb/exp_matrix). The next steps are in [INSTALL.md](INSTALL.md).

## Quick start

![The file manager in the edit form](doc/images/file-manager-edit-form.png)

1. Install and activate the extension: [INSTALL.md](INSTALL.md).
2. Enter key, bucket and region in `settings/override/expmatrix.ini.append.php`.
3. Add an attribute of the type *Matrix file (S3 compatible storage)* to a content class.
4. Open *Setup > Exponential Matrix*.

## Documents

| | |
|---|---|
| [INSTALL.md](INSTALL.md) | step by step, rights of the key, removal |
| [doc/settings.md](doc/settings.md) | every setting |
| [doc/compatibility.md](doc/compatibility.md) | which services work, and what to enter for each |
| [doc/security.md](doc/security.md) | write lock, who may do what, and the test that proves it |
| [doc/file-manager.md](doc/file-manager.md) | the page in the administration |
| [doc/datatype.md](doc/datatype.md) | datatype, templates, links |
| [doc/rename.md](doc/rename.md) | renaming files from the content |
| [doc/commands.md](doc/commands.md) | commands and cron |
| [doc/moving.md](doc/moving.md) | moving over from ezs3upload |
| [doc/tests.md](doc/tests.md) | the tests and how to run them |
| [doc/problems.md](doc/problems.md) | problems and answers |
| [doc/changelog.md](doc/changelog.md) | changes |

## License and origin

GNU General Public License v2.0 or later, see [LICENSE](LICENSE). Exponential Matrix grew out of the extension ezs3upload
by Brookins Consulting and Think Creative.
