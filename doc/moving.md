# Moving over from ezs3upload

[Deutsch](de/moving.md)

Content, class, workflow event and `s3.ini` of ezs3upload work with Exponential Matrix as they are. You can move the names later.

1. Back up the database.
2. Put `extension/exp_matrix` in place, replace `ezs3upload` by `exp_matrix` in `ActiveExtensions`, regenerate the autoloads, clear
   the caches. If both are active, Exponential Matrix counts and warns.
3. Add `WriteAccess` (and `WritePrefix`) to `s3.ini`. Without it nothing is written any more.
4. Look for override templates of `content/datatype/edit/ezs3upload.tpl` and remove their upload scripts. The operators
   `aws_s3_policydoc64` and `aws_s3_sigpolicydoc` give an empty string now.
5. Change the key of the bucket: [INSTALL.md](../INSTALL.md).
6. When all is well: `./console exp:matrix:migrate` shows what it would change, `--apply` does it. The way back is
   `--back --apply`; it takes back only what was moved, not what you made since. If it stops half way, it says what was changed. Then replace the datatype's name in override conditions, and copy `s3.ini` `[S3Settings]` to `expmatrix.ini`
   `[MatrixSettings]`. Set `DownloadLinks` there, because its default is `signed` in the new file.

Of the policies only `exps3upload/download` is moved. Others of that module (`anypath`, or all functions) allow more. The command lists
them with their roles, and you decide whether a role gets `expmatrix/read`, `upload` or `manage`.

Different from ezs3upload: sizes are asked for when content is saved, not when it is shown (`exp:matrix:sizes --store` fills in old
ones); the lists of addresses are read from a file; `--permissions` is gone; the old browser file manager (a new one is
in its place) and the Flash upload are gone.
