# File manager

[Deutsch](de/file-manager.md)

*Setup > Exponential Matrix*, for users with `expmatrix/read`. All requests go through the server.

- **Folders and files** page by page. S3 only pages forward, so there is *First page* and *Next page*.
- **Search** looks at the paths in the folder and below, upper and lower case alike. It looks at up to 5000 files at a time;
  *Search on* goes on from there.
- **Access** says whether everybody can get the file without a link from the site.
  Files with a `.` or `..` part in their path are listed as not known and cannot be opened.
- **A file's page** shows size, type, date, a preview of pictures, and the content that uses it, also in older versions.
- **Upload and new folder**: letters and digits of every script, dot, dash and underscore stay in the name; spaces and other
  signs become an underscore. `Größe 1.pdf` becomes `Größe_1.pdf`. A long name is cut to 120 letters (200 bytes) and keeps its
  ending. macOS writes an umlaut as two characters; with the PHP extension intl it is stored like everywhere else, as one.
  Uploads go through PHP, so its limits count (`upload_max_filesize`, `post_max_size`).
- **Many files**: choose or drop any number of files, or a folder; the files of folders inside it come along and all go into the
  folder shown. A few go at the same time (`UploadsAtOnce`), the others wait. Pause, continue, cancel or try again one file or all.
  The bar counts bytes sent and files found in the bucket, and shows 100 % only when every file was found there.
  Names that are taken are asked about once for all. After a lost connection, or when the server is busy, a file is sent again by
  itself, up to seven times with growing pauses. After a new sign-in in another tab the queue goes on.
- **Large files** go in parts of 8 MB or more, so a lost connection costs one part. The parts S3 has are not sent again, and the
  file appears only when all are there and their sizes add up. PHP must take forms of a bit more than 5 MB for this; with lower
  limits a file is sent in one piece, and `OnePieceLimit` can set a lower limit for that. Uploads nobody finished within 7 days
  are given up by the cron part `expmatrix-parts`, only those that this extension began.
- **Buckets with KMS encryption**: the ETag S3 gives there says nothing about the content. This matters only when a file has
  arrived but the last answer was lost: the queue cannot know that the file is its own, and says that the name is taken. The file
  in the bucket is complete, and nothing is overwritten. Choose *Leave them all out*; a new name would store it a second time.
- **Rename**: the file is copied, the copy checked, and the content that uses it changed if you want that and may edit all of it.
  The old file is deleted only when nothing uses it any more and this extension put it there.
  Rights (ACL) of the old file are not copied.
  S3 copies 5 GB at most at once, and uploads here end there too. A larger file, put into the bucket by another program, can be
  shown and downloaded, but not renamed, moved or copied.
- **Delete**: only files this extension put there. There is no undo, except versioning of the bucket.

## In the edit form

![The file manager in the edit form: folders and files on the left, the selected file and the uploads on the right](images/file-manager-edit-form.png)

A user with `expmatrix/read` has the file manager in the edit form of the datatype too, open above the path. It starts in the folder
of the chosen file, else in the folder for new uploads. A folder you type counts at once for uploads, also before the list shows
it. Click a file and then *Use this file*, or double click it: that fills
*Path in the bucket*. A single file that is uploaded is chosen at once. Nothing changes in the content before you save or publish.

Each row has a menu (three dots, or the right mouse button): open, use, download, copy the path, copy the link, rename, copy,
move, delete. The link never ends. With `DownloadLinks=public` it is the address in the bucket. With signed links the menu
says *Copy the link for editors*: it is the address of the site for the version being edited, and the site asks for the right
to read that version each time; so only the file the draft was stored with has one, and after a newer version is published,
copy the link of that one. It leads to the site it was copied on: copied in the administration, it asks visitors to sign in
there. For visitors, take the link from the page of the content.

Upload, copy, rename and move never overwrite, and they refuse a name that content still holds although its file is gone; the
old file goes only after the copy was checked. Folders are copied, moved and deleted file by file, up to 1000 files; an empty
folder stays, because the write lock does not delete folders. Users without the policy, and browsers without JavaScript, have
the plain file field and the path.

What the write lock does not allow is not offered; the page says why. Changes are written to the audit log (`exp_matrix`).
