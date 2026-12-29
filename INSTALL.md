# Installing Exponential Matrix

[Deutsch](INSTALL.de.md)

## 1. The bucket

- Leave **Block Public Access** on. The site signs a link for each download, so no file has to be public. If links to
  public files of this bucket are in use elsewhere, look at those first: they end when public access is blocked.
- Turn on **versioning** if you want to be able to bring back deleted files.
- Make a **key of its own for this site**, with these rights and no others. Replace `example-bucket` and `uploads/`:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    { "Sid": "List", "Effect": "Allow", "Action": "s3:ListBucket", "Resource": "arn:aws:s3:::example-bucket" },
    { "Sid": "Read", "Effect": "Allow", "Action": "s3:GetObject", "Resource": "arn:aws:s3:::example-bucket/*" },
    { "Sid": "Write", "Effect": "Allow", "Action": ["s3:PutObject", "s3:DeleteObject", "s3:AbortMultipartUpload", "s3:ListMultipartUploadParts"], "Resource": "arn:aws:s3:::example-bucket/uploads/*" }
  ]
}
```

The key can list and read this one bucket and write below one folder. It cannot change rights, delete versions, or reach
another bucket. The list matches what the extension sends; try it with your bucket before the site goes live.

The last two rights are for large files, which go in parts. Parts of an upload that nobody finished cost storage and are in no
list of files. The cron part `php runcronjobs.php expmatrix-parts` gives up those of this extension after 7 days. We recommend a
lifecycle rule of the bucket as well (*Delete incomplete multipart uploads*); set it yourself, the extension never does.

## 2. The extension

It needs Exponential 6.0.15 and PHP 7.4 to 8.6.

When the default packages of Exponential 6.0.15 brought it along, it is in `extension/exp_matrix` already and only the activation is missing:
go on below the `composer` line. Until then it does nothing.

```bash
composer require se7enxweb/exp_matrix
```

or copy the folder to `extension/exp_matrix`. Then activate it in *Setup > Extensions* and run

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

Reload PHP-FPM. Restart the web server if it keeps PHP in memory, or new and changed classes have no effect; with Velocity:
`./console exp:velocity restart`. The same goes for every later update of the extension. **After that**, clear the caches of the templates once more:

```bash
for id in design_base template-override template content; do php bin/php/ezcache.php --clear-id=$id; done
```

A page asked for between the first clearing and the reload stores the old list of templates again. The site then shows
**nothing at all** where the file should be, without an error. With several web servers, do all of this on each of them.
`./console exp:matrix:check` (step 6) reports such a list.

## 3. The settings

Create `settings/override/expmatrix.ini.append.php`, owned by the user of the web server, mode 640. It holds the key, so
never commit it.

```ini
<?php /* #?ini charset="utf-8"?
[MatrixSettings]
Key=...
SecretKey=...
Bucket=example-bucket
Region=eu-central-1
WriteAccess=prefix
WritePrefix=uploads/
*/ ?>
```

`FileSizeLimit` sets the largest upload in KB; more than 5 GB is never possible. Without it the limit is 1 GB, or, where the access data still come from
`s3.ini`, only the one of PHP (`upload_max_filesize`, `post_max_size`). Exponential has no limit of its own for files, so
set one that suits the site, for example `FileSizeLimit=204800` for 200 MB. `OnePieceLimit` is the limit for a file
that goes in one request, such as in the plain file field; larger files then go in parts in the file manager.

Leave `WriteAccess` out for a site that only reads. The file that names the bucket must have the `WriteAccess` itself;
otherwise writing stays off. All settings: [doc/settings.md](doc/settings.md).

## 4. Class and roles

Add an attribute of the type *Matrix file (S3 compatible storage)* to a content class. Visitors need no new right:
`expmatrix/download` asks whether they may read the content. For the staff:

| Policy | Allows |
|---|---|
| `expmatrix/read` | see and download **every** file of the bucket, and link any of them in content |
| `expmatrix/upload` | upload and make folders in the file manager (with `read`) |
| `expmatrix/manage` | rename and delete in the file manager (with `read`) |
| `ezjscore/call` | only for uploads from the browser to the bucket (`BrowserUpload`); a policy with a function list needs `expmatrix` in it |

## 5. Renaming, if you want it

Either the workflow event *Exponential Matrix: rename files in the bucket* at the trigger content / publish / after, or
the cron part: `php runcronjobs.php expmatrix`. See [doc/rename.md](doc/rename.md).

## 6. Test

1. *Setup > Exponential Matrix* lists the bucket.
2. Upload a small file into the folder of `WritePrefix`, open it, and delete it again.
3. With another service than Amazon S3: `./console exp:matrix:check`, before anybody writes there. [Which services work](doc/compatibility.md) says what its lines mean.
4. Upload a file in the content, publish it, and open the link as a visitor. Then try content the visitor may not read.

## Changing the key

Make a second key, enter it on every server, test, deactivate the old key, and delete it some days later. Do this at once
when a key may be known to others. Signs of that: the key is in a page, a log, a backup or a repository; or IAM ("last
used") and CloudTrail show requests from places that are not your servers. When you
move over from ezs3upload, make a new key for the site and deactivate the old one.

## Moving over from ezs3upload

[doc/moving.md](doc/moving.md)

## Removing

Take the extension out of `ActiveExtensions`, clear the caches, and delete the folder and the settings file. The files in
the bucket and the paths in the content stay. Attributes of the datatype show nothing while the extension is off.
