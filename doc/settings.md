# Settings

[Deutsch](de/settings.md)

All settings are in the block `[MatrixSettings]` of `expmatrix.ini`. Put yours into `settings/override/expmatrix.ini.append.php`,
or into `settings/siteaccess/<name>/expmatrix.ini.append.php` for one siteaccess. Override counts more than siteaccess.

| Setting | Default | Meaning |
|---|---|---|
| Key, SecretKey |  | key of the bucket |
| Bucket |  | name of the bucket |
| Region | us-west-2 | region of the bucket |
| Endpoint |  | another S3 compatible service, `https://host[:port]`; values for each are in [Which services work](compatibility.md#settings-to-copy) |
| PathStyle | enabled with Endpoint | `enabled`: `https://host/bucket/file`, `disabled`: `https://bucket.host/file` |
| Timeout | 10 | seconds to wait for an answer; an upload ends after 60 seconds without progress, a copy inside the bucket after 5 minutes |
| WriteAccess | disabled | `disabled`, `prefix` or `enabled` |
| WritePrefix |  | the folder that may be written to, at least 4 characters, with a slash at its end. The folder below it that the edit form takes from the address of the content has plain letters only, so that new uploads go into the same folder as the earlier ones |
| DownloadLinks | signed | `signed` or `public`, see [datatype](datatype.md) |
| SignedLinkSeconds | 300 | how long a signed address is valid, 10 to 86400 |
| SignedUrlFolders[] |  | folders whose files a template may sign with `expmatrix_signed_url`, each with a slash at its end; everybody who sees the page gets these files |
| BrowserUpload | disabled | `enabled`: the edit form sends files from the browser straight to the bucket; needs a CORS rule |
| UploadsPerHour | 60 | uploads of one user in one hour with the plain file field of the edit form; the file manager asks for the policy `expmatrix/upload` instead |
| AllowedFileExtensions[] | see below | endings accepted for uploads; `*` accepts everything that is not refused |
| FileSizeLimit | 1048576 | largest upload in KB (1 GB); never more than 5 GB, also in parts |
| OnePieceLimit | 0 | largest file in KB in one request, for the plain file field; larger ones go in parts in the file manager. 0: what PHP takes. Parts need at least 5184 |
| UniqueFolder | disabled | `enabled`: a random folder in front of the name of each uploaded file, in the edit form and in the file manager |
| UploadsAtOnce | 3 | files the browser uploads at the same time in the file manager, 1 to 6 |
| FilesPerPage | 50 | files in one page of the file manager, 10 to 100 |
| PreviewSizeLimit | 5120 | largest picture the file manager shows, in KB |
| AttributeIdentifier |  | commands and event: only this attribute; empty: every one of the datatype |
| ClassIdentifier |  | commands: only this class; `upload-list-new` needs it |
| RenameAttributeIdentifier | aws_s3_renamed | a checkbox attribute that is set after a rename; not required |
| ParentNodeID, TitleAttributeIdentifier | 2, title | new content of `upload-list-new` |
| MinsAgo | 60 | the cron part looks at content of the last minutes |
| DeleteAfterRename | disabled | `enabled`: see [rename](rename.md) |

Accepted endings when `AllowedFileExtensions` is empty: pdf txt csv rtf md doc docx xls xlsx ppt pptx odt ods odp epub jpg jpeg png gif webp avif tif tiff bmp psd ai eps mp3 m4a ogg oga wav flac mp4 m4v mov webm ogv avi mkv zip gz tgz bz2 xz 7z tar rar.
Programs of a web server and files a browser would run (php, html, svg, js, exe and others) are refused in any case, also in
the middle of a name (`a.php.jpg`), and also when a file is renamed. `FileExtensionBlackList` of `file.ini` counts too.

## Settings of other files

- `ezjscore.ini`, block `[ezjscServer_expmatrix]`: uploads from the browser need the policy `ezjscore/call`. A siteaccess or
  `settings/override` can set `RequirePolicy=enabled` (a refusal is answered with 403) or `disabled` (the policy is not asked for; the
  function still asks for the owner of an open draft).
- `site.ini`, `[RoleSettings] PolicyOmitList[]=expmatrix/download` comes with the extension, because the view itself asks whether the
  visitor may read the content. Lists of an extension are added after those of a siteaccess, so a siteaccess cannot take the entry out.
  Only `settings/override/site.ini.append.php` can: with an empty `PolicyOmitList[]` and then every entry that is to stay.

## Two settings files

A site that used ezs3upload has `s3.ini` with the block `[S3Settings]`. It still counts:

- Key, SecretKey, Bucket, Region, Endpoint and PathStyle come together from **one** file: from `expmatrix.ini` if it names a
  Bucket or a Key, else from `s3.ini`. They are never mixed.
- Writing needs a `WriteAccess` in that same file. The other file can only make it stricter. With two prefixes the longer
  one counts if it lies inside the other; otherwise nothing may be written.
- Every other setting is taken from the first file that has it.
- While the access data come from `s3.ini`, three defaults stay as they were in ezs3upload: `DownloadLinks=public`, all
  endings that are not refused, no `FileSizeLimit`.
