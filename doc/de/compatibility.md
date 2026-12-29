# Welche Dienste funktionieren

[English](../compatibility.md)

Exponential Matrix spricht das S3-Protokoll. Gemacht ist es für Amazon S3. Andere Dienste funktionieren, soweit sie dasselbe tun, und
"S3-kompatibel" auf einer Produktseite sagt nicht, wie weit das geht.

**Führen Sie `./console exp:matrix:check` aus, bevor Sie das Schreiben erlauben**, bei jedem Dienst und nach jedem größeren Update eines
eigenen Servers. Es dauert eine Minute. Es braucht `WriteAccess` und `WritePrefix`, legt zwei leere Dateien in einem neuen Ordner unterhalb
von `WritePrefix` an und löscht sie wieder. Probieren Sie es also mit einer Website oder einem Bucket, die noch niemand benutzt. Vier
Zeilen zählen; der Befehl gibt sie auf Englisch aus:

| Zeile | Was sie fragt | "NOT refused" bedeutet |
|---|---|---|
| upload onto an existing file | lehnt der Dienst einen Upload ab, wenn der Name vergeben ist | zwei Uploads eines Namens im selben Augenblick: Der spätere ersetzt den anderen |
| copy onto an existing file | dasselbe für Umbenennen, Verschieben und Kopieren | dasselbe, für Umbenennen, Verschieben und Kopieren |
| parts put together onto one | dasselbe für große Dateien, die in Teilen gehen | dasselbe, für große Dateien |
| delete with a wrong If-Match | löscht er nur die Version, die man angesehen hat | eine eben ausgetauschte Datei wird in ihrer neuen Version gelöscht |

Viermal "refused by the service, as it should be": Alles ist wie bei Amazon S3. Scheitert schon der allererste Upload, endet der Befehl
mit der Antwort des Dienstes; dort lässt sich dann nichts hochladen.

## Wenn ein Dienst eine Bedingung übergeht

Die Erweiterung hindert Sie nicht daran, dort zu schreiben. Sie sieht vor dem Schreiben selbst nach, ob ein Name frei ist, aber zwischen
diesem Nachsehen und dem Schreiben liegt ein Augenblick. Das bedeutet:

1. **Einer nach dem anderen: Nichts wird überschrieben.** Das Nachsehen findet die Datei.
2. **Zwei schreiben im selben Augenblick denselben Namen: Der spätere ersetzt den früheren**, und beide bekommen womöglich gesagt, ihre Datei
   sei gespeichert. Das gilt für Uploads, für Umbenennen, Verschieben und Kopieren und für große Dateien in Teilen. Bei diesen sieht die
   Erweiterung **ab Version 1.0.1** unmittelbar vor dem Zusammensetzen noch einmal nach. 1.0.0 sah nur nach, wenn der Upload begann: Eine
   Datei, die während eines großen Uploads dazukam, konnte überschrieben werden.
3. **Löschen: Eine Datei, die jemand zwischen Nachsehen und Löschen austauscht, ist weg.**

Lassen Sie bei einem solchen Dienst also immer nur eine Person schreiben, und das gilt auch für Programme neben der Website. Eine
Versionierung des Buckets, wo es sie gibt, bewahrt, was ersetzt wurde. Ein Dienst, der die Bedingung mit einem Fehler ablehnt, ist
sicher: Es wird nichts gespeichert.

## Dienste

So liest man die Tabelle:

- **Getestet**: Wir haben es ausgeführt, am genannten Tag und mit der genannten Version; eigene Server mit Version 1.0.1 der Erweiterung und PHP 8.6.
  **Dokumentation**: am 29.12.2026 in der Dokumentation des Anbieters gelesen und von uns *nicht* ausgeführt. **Nicht bestätigt**: nicht einmal das.
- Die Bedingungen: **ja** abgelehnt, wie es sein soll · **ÜBERGANGEN** die Datei wird überschrieben, wenn zwei im selben Augenblick schreiben ·
  **Fehler** der Dienst lehnt die Anfrage ab, diese Funktion geht also nicht · **?** oder *offen*: Die gelesene Dokumentation sagt es nicht oder nicht deutlich. Das ist kein Nein: Der Prüfbefehl sagt es Ihnen.
- Einstellungen zum Kopieren stehen [unten](#einstellungen-zum-kopieren).

### Eigener Server

| Dienst | Stand | Upload | Kopie | Teile | Löschen | |
|---|---|---|---|---|---|---|
| [SeaweedFS](https://github.com/seaweedfs/seaweedfs/wiki/S3-Conditional-Operations) 4.59 | Getestet am 29.12.2026 | ja | ja | ja | ja | alles, was wir testen, geht |
| [RustFS](https://github.com/rustfs/rustfs) 1.1.0 | Getestet am 29.12.2026 | ja | ja | ja | ja | alles, was wir testen, geht |
| [Versity S3 Gateway](https://github.com/versity/versitygw) 1.12.0, Dateien in einem Ordner (posix) | Getestet am 29.12.2026 | ja | ja | ja | ja | alles, was wir testen, geht |
| [Garage](https://garagehq.deuxfleurs.fr/documentation/reference-manual/known-issues/) 2.6.0 | Getestet am 29.12.2026 | **ÜBERGANGEN** | **ÜBERGANGEN** | **ÜBERGANGEN** | **ÜBERGANGEN** | **Nur, wenn immer nur eine Person schreibt.** In Gefahr: Eine Datei, die jemand anders im selben Augenblick unter demselben Namen ablegt, umbenennt oder kopiert, ist verloren, und eine Datei, die im Augenblick des Löschens ausgetauscht wird, wird gelöscht. Garage nennt Bedingungen dort "structurally impossible" (vom Aufbau her unmöglich); darauf zu warten lohnt also nicht. Alles andere, was wir testen, geht |
| [CloudServer (Zenko)](https://github.com/scality/cloudserver) 9.7.2 | Getestet am 29.12.2026 | **ÜBERGANGEN** | **Fehler** | **ÜBERGANGEN** | **ÜBERGANGEN** | **Nur, wenn immer nur eine Person schreibt**, mit derselben Gefahr wie bei Garage für Uploads und Löschen. **Umbenennen, Verschieben und Kopieren gehen gar nicht**: Es lehnt jede Kopie mit der Bedingung ab, auch wenn der Name frei ist. Kein `BrowserUpload` |
| [MinIO](https://github.com/minio/minio), letzte Version vom 15.10.2025 | Quelltext gelesen; unser Test führt es auf GitHub aus | ja | **ÜBERGANGEN** | ja | **ÜBERGANGEN** | **Umbenennen, Verschieben, Kopieren und Löschen nur, wenn das immer nur eine Person tut**: Zwei im selben Augenblick können die Datei des anderen ersetzen. MinIO wird nicht mehr gepflegt: für Neues einen anderen Server nehmen |
| [Ceph Object Gateway](https://docs.ceph.com/en/latest/radosgw/s3/) | Quelltext gelesen, nicht ausgeführt | ja | **ÜBERGANGEN** | ab 20.2.1 | ja | gelesen im Quelltext von 19.2.7, 20.2.1 und 21.2.2. Vor 20.2.1 übergeht auch das Ende der Teile die Bedingung. Mehrere Anbieter unten verwenden Ceph, in Versionen, die sie nicht nennen |
| [NetApp StorageGRID](https://docs.netapp.com/us-en/storagegrid/release-notes/whats-new.html) 12.1 | Dokumentation | **ÜBERGANGEN** oder **Fehler** | **ÜBERGANGEN** oder **Fehler** | **ÜBERGANGEN** oder **Fehler** | **ÜBERGANGEN** oder **Fehler** | die Bedingungen werden "accepted but non-functional" (angenommen, ohne Wirkung) oder mit 501 beantwortet, je nach Einrichtung. Bei 501 lässt sich nichts hochladen: nur lesen |
| Dell ECS, ObjectScale | nicht bestätigt | ? | ? | ? | ? | wir fanden keine öffentliche Seite, die es sagt. Prüfbefehl ausführen |
| [Synology DSM Enterprise](https://kb.synology.com/en-us/GS/tutorial/Which_Amazon_S3_APIs_does_DSM_Enterprise_GS_support), S3-Server | Dokumentation | ja | "not supported" (nicht unterstützt) | ? | ? | Lesen mit `If-Match` wird nicht unterstützt: vermutlich keine Bildvorschau. Im gewöhnlichen DSM fanden wir keinen S3-Server |
| [QNAP QuObjects](https://www.qnap.com/en/how-to/tutorial/article/quobjects-amazon-s3-openstack-swift-compatible-apis) | Dokumentation | ? | ? | ? | ? | seine Liste nennt ListObjects, nicht ListObjectsV2, das die Dateiverwaltung braucht |

LocalStack ahmt Amazon für die Tests von Programmierern nach und [verlangt inzwischen ein Konto](https://docs.localstack.cloud/aws/getting-started/auth-token/). Wir haben es nicht ausgeführt, und es ist kein Ort für Dateien.

### Anbieter

| Dienst | Stand | Upload | Kopie | Teile | Löschen | |
|---|---|---|---|---|---|---|
| [Amazon S3](https://docs.aws.amazon.com/AmazonS3/latest/userguide/conditional-writes.html) | Getestet am 29.12.2026 mit 1.0.0 | ja | ja | ja, laut Dokumentation | ja | ein echter Bucket: der Prüfbefehl, und eine Datei von 300 MB in Teilen über die Dateiverwaltung. Das Ende von Teilen auf einen vergebenen Namen wurde dort noch nicht geprüft |
| Amazon S3 [GovCloud](https://docs.aws.amazon.com/govcloud-us/latest/UserGuide/govcloud-s3.html), [China](https://docs.amazonaws.cn/en_us/aws/latest/userguide/s3.html) | Dokumentation | ? | ? | ? | ? | dasselbe Produkt unter anderen Adressen. China: `Endpoint` ist nötig, und öffentliche und signierte Links brauchen eine ICP-Lizenz |
| Amazon S3 [directory buckets](https://docs.aws.amazon.com/AmazonS3/latest/userguide/s3-express-differences.html) (Express One Zone) | **Geht nicht** | | | | | sie verlangen für den Zugriff eine Sitzung, die die Erweiterung nicht aufbaut |
| Amazon S3, Archivklassen | erst [die Regeln](https://docs.aws.amazon.com/AmazonS3/latest/API/API_GetObject.html) lesen | | | | | Dateien stehen in der Liste, aber Herunterladen, Vorschau und Umbenennen scheitern, bis die Datei wiederhergestellt ist |
| [Cloudflare R2](https://developers.cloudflare.com/r2/api/s3/api/) | Dokumentation | ja | ? | ja | ? | für eine Kopie nennt es [einen eigenen Header](https://developers.cloudflare.com/r2/api/s3/extensions/), den die Erweiterung nicht sendet. [Kein `BrowserUpload`](https://developers.cloudflare.com/r2/api/s3/presigned-urls/), kein `DownloadLinks=public` |
| [Tigris](https://www.tigrisdata.com/docs/objects/conditionals/) | Dokumentation | ja | ja | ? | ja | kein `DownloadLinks=public`: [öffentliche Dateien haben eine andere Adresse](https://www.tigrisdata.com/docs/buckets/public-bucket/) |
| [OVHcloud](https://docs.ovhcloud.com/en/guides/storage-and-backup/object-storage/s3-conditional-writes) | Dokumentation | ja | ? | ja | offen | Löschen nimmt `If-Match` mit einem "bare ETag value" (ohne Anführungszeichen); die Erweiterung sendet ihn in Anführungszeichen, wie Amazon ihn will. Scheitert das Löschen, liegt es daran |
| [IDrive e2](https://www.idrive.com/s3-storage-e2/s3-compatible-api) | Dokumentation | ja | ? | ? | ? | |
| [Exoscale](https://community.exoscale.com/product/storage/object-storage/how-to/conditionalrequests/) | Dokumentation | ja | ? | ? | ? | |
| [IBM Cloud Object Storage](https://cloud.ibm.com/docs/apis/cos/cos-compatibility) | Dokumentation | offen | ? | ? | ? | der Header steht dort mit einem ETag, nicht mit `*`, das die Erweiterung sendet |
| [Backblaze B2](https://www.backblaze.com/docs/cloud-storage-s3-compatible-api) | Dokumentation | ? | ? | ? | ? | kein `BrowserUpload`. Der Name eines signierten Downloads ist nicht unter den genannten Parametern: Eine Datei wird vielleicht unter ihrem Namen im Bucket gespeichert |
| [Wasabi](https://docs.wasabi.com/docs/rest-api-introduction) | Dokumentation | ? | ? | ? | ? | kein `BrowserUpload` |
| [DigitalOcean Spaces](https://docs.digitalocean.com/reference/api/spaces/) | Dokumentation | ? | ? | ? | ? | |
| [Hetzner Object Storage](https://docs.hetzner.com/storage/object-storage/supported-actions/) | Dokumentation | ? | ? | ? | ? | läuft auf Ceph, und in jeder Version von Ceph, die wir gelesen haben, übergeht eine Kopie die Bedingung. Mit Versionierung des Buckets: Bedingungen für Upload und Löschen "not supported" |
| [IONOS](https://docs.ionos.com/cloud/backup-and-storage/ionos-object-storage/endpoints) | Dokumentation | ? | ? | ? | ? | |
| [Infomaniak](https://docs.infomaniak.cloud/s3aas/quickstart/) | Dokumentation | ? | ? | ? | ? | |
| [Akamai (Linode)](https://techdocs.akamai.com/cloud-computing/docs/access-buckets-and-files-through-urls) | Dokumentation | ? | ? | ? | ? | |
| [Vultr](https://docs.vultr.com/products/storage/object-storage/s3-compatibility-matrix) | Dokumentation | ? | ? | ? | ? | |
| [Contabo](https://docs.contabo.com/docs/storage/object-storage/) | Dokumentation | ? | ? | ? | ? | läuft auf Ceph, und in jeder Version von Ceph, die wir gelesen haben, übergeht eine Kopie die Bedingung |
| [Storj](https://storj.dev/dcs/api/s3/s3-compatibility) | Dokumentation | ? | ? | ? | ? | keine CORS-Regeln für einen Bucket, keine öffentlichen Dateien unter dieser Adresse |
| Scaleway | nicht bestätigt | ? | ? | ? | ? | seine Dokumentation ließ sich von uns nicht öffnen. Suchergebnisse sagen: Upload und Teile ja, eine Kopie mit der Bedingung wird abgelehnt; Umbenennen, Verschieben und Kopieren gingen dann nicht |
| [Oracle Cloud](https://docs.oracle.com/en-us/iaas/Content/Object/Tasks/s3compatibleapi_topic-Amazon_S3_Compatibility_API_Support.htm) | Dokumentation | ? | ? | ? | ? | seine Liste nennt ListObjects, nicht ListObjectsV2, das die Dateiverwaltung braucht. Kein `BrowserUpload` |
| [Google Cloud Storage](https://docs.cloud.google.com/storage/docs/request-preconditions) | Dokumentation: **nur kleine Dateien** | ? | ? | **Fehler** | ? | es lehnt Bedingungen am Ende der Teile ab (400), große Dateien lassen sich also nicht ablegen. Einen Namen schützt es auf eigene Art mit einem anderen Header, den die Erweiterung nicht sendet; [`If-None-Match` ist nur für das Lesen beschrieben](https://docs.cloud.google.com/storage/docs/xml-api/reference-headers) |
| [Alibaba Cloud OSS](https://www.alibabacloud.com/help/en/oss/developer-reference/compatibility-with-amazon-s3) | Dokumentation | ? | ? | ? | ? | nur `PathStyle=disabled`. Es verlangt [Anfragen, deren Inhalt nicht signiert ist](https://www.alibabacloud.com/help/en/oss/developer-reference/use-aws-sdks-to-access-oss); die Erweiterung signiert ihn. Ob das angenommen wird, ist offen |
| [Tencent COS](https://www.tencentcloud.com/document/product/436/34688) | Dokumentation | ? | ? | ? | ? | nur `PathStyle=disabled` für Buckets, die seit 2024 angelegt wurden. "Does not guarantee full compatibility with S3" (sichert keine volle Verträglichkeit zu) |
| [Supabase Storage](https://supabase.com/docs/guides/storage/s3/authentication) | **Geht nicht** | | | | | seine Adresse hat einen Pfad (`/storage/v1/s3`), und `Endpoint` nimmt keinen |
| [Azure Blob Storage](https://learn.microsoft.com/en-us/azure/storage/blobs/storage-blobs-introduction) | **Geht nicht** | | | | | es hat eine eigene Schnittstelle, nicht S3. Man setzt ein Gateway davor, das übersetzt; zu prüfen ist dann das Gateway |

Fehlt Ihrer, oder haben Sie den Prüfbefehl bei einem ausgeführt, bei dem "Dokumentation" steht? Nennen Sie uns die vier Zeilen, die Version
und das Datum in einem [Issue](https://github.com/se7enxweb/exp_matrix/issues), ohne den Namen Ihres Buckets.

## Was die Erweiterung von einem Dienst braucht

| Fähigkeit | Gebraucht für | Wenn sie fehlt |
|---|---|---|
| Signatur Version 4 im Header, mit der Prüfsumme des Inhalts | alles | nichts geht |
| eine Adresse ohne Pfad: `https://host[:port]` | alles | lässt sich nicht als `Endpoint` eintragen |
| Bucket im Pfad (`PathStyle=enabled`) oder vor dem Host (`disabled`) | alles; eines von beiden genügt | |
| ListObjectsV2 mit `prefix`, `delimiter` und Seiten | Dateiverwaltung, Suche, Uploads im Bearbeitungsformular (freier Name), Ordner | die Dateiverwaltung zeigt einen Fehler; Uploads im Bearbeitungsformular scheitern |
| HEAD | vor jedem Upload, Kopieren und Löschen und danach für die Größe; Seite einer Datei | es wird nichts geschrieben: Ohne Antwort gilt ein Name nie als frei |
| PUT, DELETE | Upload, Ordner, Löschen | diese Funktion scheitert mit einer Meldung |
| signierte GET-Adressen, mit `response-content-disposition` und `response-content-type` | Downloads, Links mit `DownloadLinks=signed` | keine Downloads; ohne die beiden Parameter heißt die Datei vielleicht anders oder öffnet sich im Browser |
| GET mit `If-Match` | Bildvorschau | keine Vorschau |
| Kopie im Bucket, mit `x-amz-metadata-directive: REPLACE` | Umbenennen, Verschieben, Kopieren | diese drei scheitern; die alte Datei bleibt |
| eigene Metadaten (`x-amz-meta-`) | das Kennzeichen an Dateien, die die Erweiterung abgelegt hat | sie erkennt ihre eigenen Dateien nicht und löscht keine; Uploads vom Browser werden nicht angenommen |
| Teile: beginnen, senden, ListParts, beenden, aufgeben | Dateien über etwa 8 MB in der Dateiverwaltung, Weitermachen nach einer unterbrochenen Verbindung | diese Uploads scheitern |
| `If-None-Match: *` bei PUT, Kopie und am Ende der Teile | nichts überschreiben, auch nicht im selben Augenblick | siehe [oben](#wenn-ein-dienst-eine-bedingung-übergeht) |
| `If-Match` bei DELETE | nur die Version löschen, die man angesehen hat | siehe [oben](#wenn-ein-dienst-eine-bedingung-übergeht) |
| ETag, wie Amazon ihn für Teile bildet | nach einer verlorenen Antwort wissen, dass ein fertiger Upload der eigene ist | die Warteschlange sagt, der Name sei vergeben, obwohl die Datei vollständig da ist |
| Upload aus einem Formular (POST mit Policy) und CORS | nur `BrowserUpload=enabled` | `BrowserUpload=disabled` lassen: Dateien gehen über den Server |
| HEAD ohne Schlüssel, beantwortet mit 200 oder mit 401/403 | die Spalte *Zugriff* | der Zugriff ist nicht bekannt |
| öffentliche Dateien unter der Adresse des `Endpoint` | nur `DownloadLinks=public` | `DownloadLinks=signed` lassen |

Die Erweiterung ändert nie Rechte, Richtlinien, CORS- oder Lebenszyklusregeln und sendet keine ACL.

## Einstellungen zum Kopieren

In `settings/override/expmatrix.ini.append.php`; die ganze Datei steht in [INSTALL.de.md](../../INSTALL.de.md). Alle Namen sind erfunden.
Beginnen Sie ohne `WriteAccess`, sehen Sie sich die Liste an, erlauben Sie dann das Schreiben in einem Ordner, und führen Sie den Prüfbefehl aus:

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

`Region` besteht aus kleinen Buchstaben, Ziffern und Bindestrichen. Es muss die sein, die der Dienst erwartet, sonst wird jede Anfrage mit einer
Meldung zur Signatur abgelehnt. Die Regionen sind Beispiele; nehmen Sie die Ihres Buckets. † : Diesen Wert fanden wir nicht in der
Dokumentation des Anbieters; vergleichen Sie ihn mit dem, was Ihr Konto anzeigt.

| Dienst | Endpoint | Region | PathStyle |
|---|---|---|---|
| Amazon S3, auch GovCloud | weglassen | `us-east-1`, `us-gov-west-1` | weglassen |
| Amazon S3 China | `https://s3.cn-north-1.amazonaws.com.cn` | `cn-north-1` | `enabled` oder `disabled` |
| Cloudflare R2 | `https://ACCOUNTID.r2.cloudflarestorage.com` | `auto` | `enabled` |
| Tigris | `https://t3.storage.dev` | `auto` | `disabled` |
| OVHcloud | `https://s3.gra.io.cloud.ovh.net` | `gra` | `enabled` |
| IDrive e2 | die Adresse, die Ihr Konto anzeigt | die Region in dieser Adresse | `enabled` |
| Exoscale | `https://sos-ch-dk-2.exo.io` | `ch-dk-2` | `enabled` |
| IBM Cloud Object Storage | `https://s3.eu-de.cloud-object-storage.appdomain.cloud` | `eu-de` | `enabled` |
| Backblaze B2 | `https://s3.us-east-005.backblazeb2.com` | `us-east-005` | `enabled`. Der Master Key geht nicht: einen Application Key anlegen |
| Wasabi | `https://s3.eu-central-1.wasabisys.com` | `eu-central-1` | `enabled` |
| DigitalOcean Spaces | `https://nyc3.digitaloceanspaces.com` | `nyc3` | `disabled` |
| Hetzner | `https://fsn1.your-objectstorage.com` | `fsn1` | `disabled` |
| IONOS | `https://s3.eu-central-3.ionoscloud.com` | `eu-central-3` | `enabled` |
| Infomaniak | `https://s3.gva2.infomaniak.cloud` | `gva2` | `enabled` |
| Akamai (Linode) | `https://us-lax-4.linodeobjects.com` | `us-lax-4` | `disabled` |
| Vultr | `https://ams1.vultrobjects.com` | `ams1` † | `enabled` |
| Contabo | `https://eu2.contabostorage.com` | `default` † | `enabled` |
| Storj | `https://gateway.storjshare.io` | `us-east-1` † | `enabled` |
| Oracle Cloud | `https://NAMESPACE.compat.objectstorage.eu-frankfurt-1.oci.customer-oci.com` | `eu-frankfurt-1` | `enabled`. Einen *Customer Secret Key* verwenden |
| Google Cloud Storage | `https://storage.googleapis.com` | `auto` † | `enabled`. Einen *HMAC-Schlüssel* verwenden |
| Alibaba Cloud OSS | `https://s3.oss-cn-hangzhou.aliyuncs.com` | `cn-hangzhou` | `disabled` |
| Tencent COS | `https://cos.ap-guangzhou.myqcloud.com` | `ap-guangzhou` | `disabled`. Der Name des Buckets endet mit der Nummer des Kontos |
| SeaweedFS, RustFS, MinIO, CloudServer | Adresse Ihres Servers | `us-east-1` | `enabled` |
| Versity S3 Gateway | Adresse Ihres Servers | die, mit der es gestartet wurde, sonst `us-east-1` | `enabled` |
| Garage | Adresse Ihres Servers | `s3_region` in seiner `garage.toml` | `enabled` |
| Ceph Object Gateway | Adresse Ihres Servers | was sein Administrator eingestellt hat (Zone Group) | `enabled` |

Verwenden Sie `https`. Einfaches `http` ist für einen Server auf demselben Rechner oder in einem eigenen Netz: Der Schlüssel wird nicht
gesendet, aber Dateien und signierte Links lassen sich unterwegs mitlesen.

Mit `PathStyle=disabled` passt ein Bucket-Name mit Punkten bei den meisten Diensten nicht zum Zertifikat: einen Namen ohne Punkte wählen.

## Wie wir testen

`tests/services.sh` startet jeden Server auf demselben Rechner, in einer festen Version, mit leerem Bucket und Schlüsseln, die für den Lauf
gemacht werden, und fragt den Client der Erweiterung 52 Dinge: Listen, Namen in mehreren Schriften, Teile, Kopien, signierte Links, Formulare, acht
Schreibvorgänge im selben Augenblick und die vier Bedingungen. Was ein Server nicht kann, steht dort beim Namen; kann er es eines Tages,
schlägt der Lauf fehl, damit diese Seite berichtigt wird. Siehe [tests.md](tests.md).
