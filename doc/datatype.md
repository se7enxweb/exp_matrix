# Datatype, templates and links

[Deutsch](de/datatype.md)

The datatype is `expmatrix`. An attribute holds the path of one file (`data_text`) and its size in bytes (`data_float`; `data_int`
stops at 2 GB). The class attribute has a default path and a largest size.

An uploaded file gets the path `WritePrefix` + address of the parent + name of the file, for example `uploads/news/report.pdf`. When
the name is taken, also by an older version of the same content, the file becomes `report-1.pdf`, then `report-2.pdf`. No file is
overwritten, and the older version keeps its own. A name that content still holds counts as taken even when its file is gone.

`UniqueFolder=enabled` puts a random folder in front of the name: `uploads/news/be355069061d/report.pdf`. Uploads from the browser
straight to the bucket (`BrowserUpload`) always have it. Files from before stay where they are.

```
{attribute_view_gui attribute=$node.data_map.file}

<a href="{$node.data_map.file|expmatrix_link|wash}">Download</a>
```

## Signed links and public files

`DownloadLinks=signed` (default) links to `expmatrix/download`. It asks whether the visitor may read the content and sends them on
to an address of the bucket that is valid for `SignedLinkSeconds`. The files stay private. These links may be in cached pages.

`DownloadLinks=public` links to the file's address in the bucket. That works only for files the bucket gives to everybody. New
files are private unless the bucket says otherwise; the extension never makes a file public.

## Uploads from the browser

`BrowserUpload=enabled` sends the file past PHP straight to the bucket, for files above the limits of PHP. The bucket needs a
CORS rule that allows POST from the address of the site.

## Templates

`content/datatype/view/expmatrix.tpl`, `content/datatype/edit/expmatrix.tpl` and the two for the class. Operators:
`expmatrix_link` (attribute to address), `expmatrix_edit_info` (for the edit template), `expmatrix_signed_url` (an
attribute: the same as `expmatrix_link`; a path: a signed address, only below a folder of `SignedUrlFolders[]`). A signed address ends, so the
operator keeps the page out of the content cache. Do not use it inside a `cache-block`,
and not in the pagelayout: a page cache there can live longer than the address.
