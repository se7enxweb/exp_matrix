# Which services work

[Deutsch](de/compatibility.md)

Exponential Matrix speaks the S3 protocol. Amazon S3 is what it is made for. Other services work as far as they do the same, and "S3
compatible" on a product page does not say how far that goes.

**Run `./console exp:matrix:check` before you allow writing**, with every service and after every larger update of your own server. It
takes a minute. It needs `WriteAccess` and `WritePrefix`, makes two empty files in a new folder below `WritePrefix`, and deletes them
again. So try it on a site or a bucket nobody uses yet. Four lines count:

| Line | What it asks | "NOT refused" means |
|---|---|---|
| upload onto an existing file | does the service refuse an upload when the name is taken | two uploads of one name at the same moment: the later one replaces the other |
| copy onto an existing file | the same for rename, move and copy | the same, for rename, move and copy |
| parts put together onto one | the same for large files, which go in parts | the same, for large files |
| delete with a wrong If-Match | does it delete only the version that was looked at | a file that was exchanged a moment ago is deleted in its new version |

"refused by the service, as it should be" four times: everything is as it is with Amazon S3. When the very first upload fails, the
command ends with the answer of the service; nothing can be uploaded there then.

## When a service ignores a condition

The extension does not stop you from writing there. It looks itself whether a name is free before it writes, but between that look and
the writing there is a moment. What this means:

1. **One person after the other: nothing is overwritten.** The look before finds the file.
2. **Two write the same name at the same moment: the later one replaces the earlier one**, and both may be told that their file is stored.
   This counts for uploads, for rename, move and copy, and for large files in parts. For those the extension looks again right before
   the parts are put together, **from version 1.0.1 on**. In 1.0.0 it looked only when the upload began: a file that came while a large
   upload was running could be overwritten.
3. **Delete: a file that somebody exchanges between the look and the delete is gone.**

So with such a service let only one person at a time write, and that counts for programs besides the site as well. Versioning of the
bucket, where there is some, keeps what was replaced. A service that refuses the condition with an error is safe: nothing is stored.

## Services

How to read the table:

- **Tested**: we ran it, on the date and with the version given; your own servers with version 1.0.1 of the extension and PHP 8.6. **Documentation**: read in the
  provider's own documentation on 2026-12-29 and *not* run by us. **Not confirmed**: not even that.
- The conditions: **yes** refused as it should be · **IGNORED** the file is overwritten when two write at the same moment ·
  **error** the service refuses the request, so this function does not work · **?** or *open*: the documentation we read does not say it, or not clearly. That is not a no: the check tells you.
- Settings to copy are [below](#settings-to-copy).

### Your own server

| Service | Level | Upload | Copy | Parts | Delete | |
|---|---|---|---|---|---|---|
| [SeaweedFS](https://github.com/seaweedfs/seaweedfs/wiki/S3-Conditional-Operations) 4.59 | Tested 2026-12-29 | yes | yes | yes | yes | everything we test works |
| [RustFS](https://github.com/rustfs/rustfs) 1.1.0 | Tested 2026-12-29 | yes | yes | yes | yes | everything we test works |
| [Versity S3 Gateway](https://github.com/versity/versitygw) 1.12.0, files in a folder (posix) | Tested 2026-12-29 | yes | yes | yes | yes | everything we test works |
| [Garage](https://garagehq.deuxfleurs.fr/documentation/reference-manual/known-issues/) 2.6.0 | Tested 2026-12-29 | **IGNORED** | **IGNORED** | **IGNORED** | **IGNORED** | **Only when one person at a time writes.** At risk: a file that somebody else stores, renames or copies under the same name at the same moment is lost, and a file exchanged at the moment of a delete is deleted. Garage says that conditions are "structurally impossible" there, so do not wait for it. All else we test works |
| [CloudServer (Zenko)](https://github.com/scality/cloudserver) 9.7.2 | Tested 2026-12-29 | **IGNORED** | **error** | **IGNORED** | **IGNORED** | **Only when one person at a time writes**, with the same risk as Garage for uploads and delete. **Rename, move and copy do not work at all**: it refuses every copy that carries the condition, also when the name is free. No `BrowserUpload` |
| [MinIO](https://github.com/minio/minio), last release 2025-10-15 | Source read, and run by our test on GitHub | yes | **IGNORED** | yes | **IGNORED** | **Rename, move, copy and delete only when one person at a time does them**: two at the same moment can replace each other's file. MinIO is no longer maintained: take another server for something new |
| [Ceph Object Gateway](https://docs.ceph.com/en/latest/radosgw/s3/) | Source read, not run | yes | **IGNORED** | from 20.2.1 on | yes | read in the source of 19.2.7, 20.2.1 and 21.2.2. Before 20.2.1 the end of parts ignores the condition too. Several providers below use Ceph, in versions they do not name |
| [NetApp StorageGRID](https://docs.netapp.com/us-en/storagegrid/release-notes/whats-new.html) 12.1 | Documentation | **IGNORED** or **error** | **IGNORED** or **error** | **IGNORED** or **error** | **IGNORED** or **error** | the headers are "accepted but non-functional", or answered with 501, depending on its configuration. With 501 nothing can be uploaded: read only |
| Dell ECS, ObjectScale | not confirmed | ? | ? | ? | ? | we found no public page that says it. Run the check |
| [Synology DSM Enterprise](https://kb.synology.com/en-us/GS/tutorial/Which_Amazon_S3_APIs_does_DSM_Enterprise_GS_support), S3 server | Documentation | yes | "not supported" | ? | ? | reading with `If-Match` is not supported: probably no preview of pictures. We found no S3 server in the ordinary DSM |
| [QNAP QuObjects](https://www.qnap.com/en/how-to/tutorial/article/quobjects-amazon-s3-openstack-swift-compatible-apis) | Documentation | ? | ? | ? | ? | its list names ListObjects, not ListObjectsV2, which the file manager needs |

LocalStack imitates Amazon for the tests of programmers and [wants an account now](https://docs.localstack.cloud/aws/getting-started/auth-token/). We did not run it, and it is no place for files.

### Providers

| Service | Level | Upload | Copy | Parts | Delete | |
|---|---|---|---|---|---|---|
| [Amazon S3](https://docs.aws.amazon.com/AmazonS3/latest/userguide/conditional-writes.html) | Tested 2026-12-29 with 1.0.0 | yes | yes | yes, by the documentation | yes | a real bucket: the check, and a file of 300 MB in parts through the file manager. The end of parts onto a taken name was not asked there yet |
| Amazon S3 [GovCloud](https://docs.aws.amazon.com/govcloud-us/latest/UserGuide/govcloud-s3.html), [China](https://docs.amazonaws.cn/en_us/aws/latest/userguide/s3.html) | Documentation | ? | ? | ? | ? | the same product with other addresses. China: `Endpoint` is needed, and public and signed links need an ICP license |
| Amazon S3 [directory buckets](https://docs.aws.amazon.com/AmazonS3/latest/userguide/s3-express-differences.html) (Express One Zone) | **Does not work** | | | | | they want a session for each access, which the extension does not make |
| Amazon S3 archive classes | read [the rules](https://docs.aws.amazon.com/AmazonS3/latest/API/API_GetObject.html) first | | | | | files are listed, but download, preview and rename fail until the file is restored |
| [Cloudflare R2](https://developers.cloudflare.com/r2/api/s3/api/) | Documentation | yes | ? | yes | ? | for a copy it names [a header of its own](https://developers.cloudflare.com/r2/api/s3/extensions/), which the extension does not send. [No `BrowserUpload`](https://developers.cloudflare.com/r2/api/s3/presigned-urls/), no `DownloadLinks=public` |
| [Tigris](https://www.tigrisdata.com/docs/objects/conditionals/) | Documentation | yes | yes | ? | yes | no `DownloadLinks=public`: [public files have another address](https://www.tigrisdata.com/docs/buckets/public-bucket/) |
| [OVHcloud](https://docs.ovhcloud.com/en/guides/storage-and-backup/object-storage/s3-conditional-writes) | Documentation | yes | ? | yes | open | a delete takes `If-Match` with a "bare ETag value"; the extension sends it in quotation marks, as Amazon wants it. If a delete fails, that is why |
| [IDrive e2](https://www.idrive.com/s3-storage-e2/s3-compatible-api) | Documentation | yes | ? | ? | ? | |
| [Exoscale](https://community.exoscale.com/product/storage/object-storage/how-to/conditionalrequests/) | Documentation | yes | ? | ? | ? | |
| [IBM Cloud Object Storage](https://cloud.ibm.com/docs/apis/cos/cos-compatibility) | Documentation | open | ? | ? | ? | the header is listed with an ETag, not with `*`, which the extension sends |
| [Backblaze B2](https://www.backblaze.com/docs/cloud-storage-s3-compatible-api) | Documentation | ? | ? | ? | ? | no `BrowserUpload`. The name of a signed download is not among the listed parameters: a file may be saved under its name in the bucket |
| [Wasabi](https://docs.wasabi.com/docs/rest-api-introduction) | Documentation | ? | ? | ? | ? | no `BrowserUpload` |
| [DigitalOcean Spaces](https://docs.digitalocean.com/reference/api/spaces/) | Documentation | ? | ? | ? | ? | |
| [Hetzner Object Storage](https://docs.hetzner.com/storage/object-storage/supported-actions/) | Documentation | ? | ? | ? | ? | runs on Ceph, and in every version of Ceph we read a copy ignores the condition. With versioning of the bucket: conditions for upload and delete "not supported" |
| [IONOS](https://docs.ionos.com/cloud/backup-and-storage/ionos-object-storage/endpoints) | Documentation | ? | ? | ? | ? | |
| [Infomaniak](https://docs.infomaniak.cloud/s3aas/quickstart/) | Documentation | ? | ? | ? | ? | |
| [Akamai (Linode)](https://techdocs.akamai.com/cloud-computing/docs/access-buckets-and-files-through-urls) | Documentation | ? | ? | ? | ? | |
| [Vultr](https://docs.vultr.com/products/storage/object-storage/s3-compatibility-matrix) | Documentation | ? | ? | ? | ? | |
| [Contabo](https://docs.contabo.com/docs/storage/object-storage/) | Documentation | ? | ? | ? | ? | runs on Ceph, and in every version of Ceph we read a copy ignores the condition |
| [Storj](https://storj.dev/dcs/api/s3/s3-compatibility) | Documentation | ? | ? | ? | ? | no CORS rules for a bucket, no public files at this address |
| Scaleway | not confirmed | ? | ? | ? | ? | its documentation could not be opened by us. Search results say: upload and parts yes, and a copy with the condition is refused, so rename, move and copy would not work |
| [Oracle Cloud](https://docs.oracle.com/en-us/iaas/Content/Object/Tasks/s3compatibleapi_topic-Amazon_S3_Compatibility_API_Support.htm) | Documentation | ? | ? | ? | ? | its list names ListObjects, not ListObjectsV2, which the file manager needs. No `BrowserUpload` |
| [Google Cloud Storage](https://docs.cloud.google.com/storage/docs/request-preconditions) | Documentation: **small files only** | ? | ? | **error** | ? | it refuses conditions at the end of parts (400), so large files cannot be stored. Its own way to protect a name is another header, which the extension does not send; [`If-None-Match` is described for reading only](https://docs.cloud.google.com/storage/docs/xml-api/reference-headers) |
| [Alibaba Cloud OSS](https://www.alibabacloud.com/help/en/oss/developer-reference/compatibility-with-amazon-s3) | Documentation | ? | ? | ? | ? | only `PathStyle=disabled`. It asks for [requests whose content is not signed](https://www.alibabacloud.com/help/en/oss/developer-reference/use-aws-sdks-to-access-oss); the extension signs it. Whether that is taken is open |
| [Tencent COS](https://www.tencentcloud.com/document/product/436/34688) | Documentation | ? | ? | ? | ? | only `PathStyle=disabled` for buckets made since 2024. "Does not guarantee full compatibility with S3" |
| [Supabase Storage](https://supabase.com/docs/guides/storage/s3/authentication) | **Does not work** | | | | | its address has a path (`/storage/v1/s3`), and `Endpoint` takes none |
| [Azure Blob Storage](https://learn.microsoft.com/en-us/azure/storage/blobs/storage-blobs-introduction) | **Does not work** | | | | | it has an interface of its own, not S3. People put a gateway in front of it that translates; then the gateway is the service to check |

Is yours missing, or did you run the check on one that says "Documentation"? Tell us the four lines, the version and the date in an
[issue](https://github.com/se7enxweb/exp_matrix/issues), without the name of your bucket.

## What the extension needs from a service

| Ability | Needed for | When it is missing |
|---|---|---|
| Signature Version 4 in the header, with the checksum of the content | everything | nothing works |
| an address without a path: `https://host[:port]` | everything | cannot be entered as `Endpoint` |
| bucket in the path (`PathStyle=enabled`) or before the host (`disabled`) | everything; one of the two is enough | |
| ListObjectsV2 with `prefix`, `delimiter` and pages | file manager, search, uploads from the edit form (free name), folders | the file manager shows an error; uploads through the edit form fail |
| HEAD | before every upload, copy and delete, and after it for the size; page of a file | nothing is written: without an answer a name never counts as free |
| PUT, DELETE | upload, folders, delete | that function fails with a message |
| signed GET addresses, with `response-content-disposition` and `response-content-type` | downloads, links with `DownloadLinks=signed` | no downloads; without the two parameters the file may get another name or open in the browser |
| GET with `If-Match` | preview of pictures | no preview |
| copy inside the bucket, with `x-amz-metadata-directive: REPLACE` | rename, move, copy | these three fail; the old file stays |
| own metadata (`x-amz-meta-`) | the mark on files the extension put there | it does not know its own files and deletes none; uploads from the browser are not accepted |
| parts: begin, send, ListParts, end, give up | files above about 8 MB in the file manager, going on after a lost connection | these uploads fail |
| `If-None-Match: *` on PUT, copy and the end of parts | not overwriting, also at the same moment | see [above](#when-a-service-ignores-a-condition) |
| `If-Match` on DELETE | deleting only the version that was looked at | see [above](#when-a-service-ignores-a-condition) |
| ETag as Amazon makes it for parts | knowing after a lost answer that a finished upload is its own | the queue says that the name is taken, although the file is there and complete |
| upload from a form (POST with a policy) and CORS | only `BrowserUpload=enabled` | leave `BrowserUpload=disabled`: files go through the server |
| HEAD without a key, answered with 200 or with 401/403 | the column *Access* | *Access* is not known |
| public files at the address of the `Endpoint` | only `DownloadLinks=public` | leave `DownloadLinks=signed` |

The extension never changes rights, policies, CORS or lifecycle rules, and sends no ACL.

## Settings to copy

In `settings/override/expmatrix.ini.append.php`, see [INSTALL.md](../INSTALL.md) for the whole file. All names are invented. Begin
without `WriteAccess`, look at the list, then allow writing in one folder and run the check:

```ini
[MatrixSettings]
Key=EXAMPLEKEY
SecretKey=example-secret
Bucket=example-files
Endpoint=https://s3.example.com
Region=us-east-1
PathStyle=enabled
WriteAccess=prefix
WritePrefix=uploads/
DownloadLinks=signed
```

`Region` has small letters, digits and hyphens. It must be the one the service expects, else every request is refused with a message about
the signature. The regions are examples; take the one of your bucket. † : we did not find this value in the provider's documentation; compare it
with what your account shows.

| Service | Endpoint | Region | PathStyle |
|---|---|---|---|
| Amazon S3, GovCloud too | leave it out | `us-east-1`, `us-gov-west-1` | leave it out |
| Amazon S3 China | `https://s3.cn-north-1.amazonaws.com.cn` | `cn-north-1` | `enabled` or `disabled` |
| Cloudflare R2 | `https://ACCOUNTID.r2.cloudflarestorage.com` | `auto` | `enabled` |
| Tigris | `https://t3.storage.dev` | `auto` | `disabled` |
| OVHcloud | `https://s3.gra.io.cloud.ovh.net` | `gra` | `enabled` |
| IDrive e2 | the address your account shows | the region in that address | `enabled` |
| Exoscale | `https://sos-ch-dk-2.exo.io` | `ch-dk-2` | `enabled` |
| IBM Cloud Object Storage | `https://s3.eu-de.cloud-object-storage.appdomain.cloud` | `eu-de` | `enabled` |
| Backblaze B2 | `https://s3.us-east-005.backblazeb2.com` | `us-east-005` | `enabled`. The master key does not work: make an application key |
| Wasabi | `https://s3.eu-central-1.wasabisys.com` | `eu-central-1` | `enabled` |
| DigitalOcean Spaces | `https://nyc3.digitaloceanspaces.com` | `nyc3` | `disabled` |
| Hetzner | `https://fsn1.your-objectstorage.com` | `fsn1` | `disabled` |
| IONOS | `https://s3.eu-central-3.ionoscloud.com` | `eu-central-3` | `enabled` |
| Infomaniak | `https://s3.gva2.infomaniak.cloud` | `gva2` | `enabled` |
| Akamai (Linode) | `https://us-lax-4.linodeobjects.com` | `us-lax-4` | `disabled` |
| Vultr | `https://ams1.vultrobjects.com` | `ams1` † | `enabled` |
| Contabo | `https://eu2.contabostorage.com` | `default` † | `enabled` |
| Storj | `https://gateway.storjshare.io` | `us-east-1` † | `enabled` |
| Oracle Cloud | `https://NAMESPACE.compat.objectstorage.eu-frankfurt-1.oci.customer-oci.com` | `eu-frankfurt-1` | `enabled`. Use a *Customer Secret Key* |
| Google Cloud Storage | `https://storage.googleapis.com` | `auto` † | `enabled`. Use an *HMAC key* |
| Alibaba Cloud OSS | `https://s3.oss-cn-hangzhou.aliyuncs.com` | `cn-hangzhou` | `disabled` |
| Tencent COS | `https://cos.ap-guangzhou.myqcloud.com` | `ap-guangzhou` | `disabled`. The bucket name ends with the number of the account |
| SeaweedFS, RustFS, MinIO, CloudServer | address of your server | `us-east-1` | `enabled` |
| Versity S3 Gateway | address of your server | the one it was started with, `us-east-1` if none | `enabled` |
| Garage | address of your server | `s3_region` in its `garage.toml` | `enabled` |
| Ceph Object Gateway | address of your server | what its administrator set (zone group) | `enabled` |

Use `https`. Plain `http` is for a server on the same machine or in a network of your own: the key is not sent, but files and signed
links can be read on the way.

With `PathStyle=disabled` a bucket name with dots does not fit the certificate of most services: choose a name without dots.

## How we test

`tests/services.sh` starts each server on the same machine, in a fixed version, with an empty bucket and keys made for the run, and asks the
extension's client 52 things: lists, names in several scripts, parts, copies, signed links, forms, eight writes at the same moment, and the four
conditions. What a server cannot do is written there by name; when it can one day, the run fails, so that this page gets corrected.
See [tests.md](tests.md).
