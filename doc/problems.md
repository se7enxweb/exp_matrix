# Problems and answers

[Deutsch](de/problems.md)

**"Uploading is switched off on this site."** `WriteAccess` is missing or `disabled` in the file that names the bucket, or `WritePrefix`
is empty, too short or has no slash at its end. `error.log` has the reason.

**A visitor gets "Access Denied" from the bucket.** The file is private and the link is public. Set `DownloadLinks=signed`.

**A download is "not found" although the file is there.** The path is marked: it was entered before the file existed, or while links
were public. A user with `expmatrix/read` opens the content, looks at the file, ticks the box below the path and publishes.

**"You may not link to this file."** The file exists and belongs to no version of this content. Upload it, or let somebody with
`expmatrix/read` enter the path.

**The size is not shown.** S3 did not answer when the content was saved: `./console exp:matrix:sizes --store`.

**An upload from the browser fails at once.** The bucket has no CORS rule for POST from this site. Add one, or set
`BrowserUpload=disabled`. Or the user lacks the policy `ezjscore/call`.

**"The bucket did not answer."** Nothing was published, and the draft is still there. Publish again in a moment; the file need not be
uploaded again.

**Something does not work with another service than Amazon S3.** Run `./console exp:matrix:check` and look the service up in
[Which services work](compatibility.md). A message about the signature: `Region` or `PathStyle` is not what the service expects.

**"Exponential Matrix is not set up here."** A command was run where no bucket is named, for example because the extension came with the
packages of Exponential and nobody uses it. Nothing is wrong. To use it, follow [INSTALL.md](../INSTALL.md).

**The file manager offers no changes.** It says why: write lock, or the extension ezformtoken is not active.

**The browser console shows a 404 for directupload/presign.** Exponential asks there whether direct uploads into the site's own
storage are on (`file.ini`, `PresignedUploads`). They are off, and the file goes through the server. This is normal.
