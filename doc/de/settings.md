# Einstellungen

[English](../settings.md)

Alle Einstellungen stehen im Block `[MatrixSettings]` von `expmatrix.ini`. Eigene Werte gehören in `settings/override/expmatrix.ini.append.php`
oder für einen einzelnen Siteaccess in `settings/siteaccess/<name>/expmatrix.ini.append.php`. Override zählt mehr als Siteaccess.

| Einstellung | Vorgabe | Bedeutung |
|---|---|---|
| Key, SecretKey |  | Schlüssel des Buckets |
| Bucket |  | Name des Buckets |
| Region | us-west-2 | Region des Buckets |
| Endpoint |  | anderer S3-kompatibler Dienst, `https://host[:port]`; Werte für jeden stehen in [Welche Dienste funktionieren](compatibility.md#einstellungen-zum-kopieren) |
| PathStyle | enabled mit Endpoint | `enabled`: `https://host/bucket/datei`, `disabled`: `https://bucket.host/datei` |
| Timeout | 10 | Sekunden Wartezeit; ein Upload endet nach 60 Sekunden ohne Fortschritt, eine Kopie im Bucket nach 5 Minuten |
| WriteAccess | disabled | `disabled`, `prefix` oder `enabled` |
| WritePrefix |  | der Ordner, in den geschrieben werden darf, mindestens 4 Zeichen, mit Schrägstrich am Ende. Der Ordner darunter, den das Bearbeitungsformular aus der Adresse des Inhalts bildet, hat nur einfache Buchstaben, damit neue Uploads in denselben Ordner gehen wie die früheren |
| DownloadLinks | signed | `signed` oder `public`, siehe [Datentyp](datatype.md) |
| SignedLinkSeconds | 300 | Gültigkeit einer signierten Adresse, 10 bis 86400 |
| SignedUrlFolders[] |  | Ordner, deren Dateien ein Template mit `expmatrix_signed_url` signieren darf, jeder mit Schrägstrich am Ende; jeder, der die Seite sieht, bekommt diese Dateien |
| BrowserUpload | disabled | `enabled`: Das Formular sendet Dateien vom Browser direkt in den Bucket; braucht eine CORS-Regel |
| UploadsPerHour | 60 | Uploads eines Benutzers pro Stunde mit dem einfachen Dateifeld des Bearbeitungsformulars; die Dateiverwaltung verlangt stattdessen die Richtlinie `expmatrix/upload` |
| AllowedFileExtensions[] | siehe unten | erlaubte Endungen; `*` erlaubt alles, was nicht verboten ist |
| FileSizeLimit | 1048576 | größter Upload in KB (1 GB); nie mehr als 5 GB, auch in Teilen |
| OnePieceLimit | 0 | größte Datei in KB in einer Anfrage, für das einfache Dateifeld; größere gehen in der Dateiverwaltung in Teilen. 0: was PHP annimmt. Teile brauchen mindestens 5184 |
| UniqueFolder | disabled | `enabled`: ein zufälliger Ordner vor dem Namen jeder hochgeladenen Datei, im Bearbeitungsformular und in der Dateiverwaltung |
| UploadsAtOnce | 3 | Dateien, die der Browser in der Dateiverwaltung gleichzeitig hochlädt, 1 bis 6 |
| FilesPerPage | 50 | Dateien pro Seite der Dateiverwaltung, 10 bis 100 |
| PreviewSizeLimit | 5120 | größtes Bild mit Vorschau, in KB |
| AttributeIdentifier |  | Befehle und Ereignis: nur dieses Attribut; leer: alle des Datentyps |
| ClassIdentifier |  | Befehle: nur diese Klasse; `upload-list-new` braucht sie |
| RenameAttributeIdentifier | aws_s3_renamed | Kontrollkästchen, das nach dem Umbenennen gesetzt wird; nicht nötig |
| ParentNodeID, TitleAttributeIdentifier | 2, title | neue Inhalte von `upload-list-new` |
| MinsAgo | 60 | der Cronjob betrachtet Inhalte der letzten Minuten |
| DeleteAfterRename | disabled | `enabled`: siehe [Umbenennen](rename.md) |

Erlaubte Endungen, wenn `AllowedFileExtensions` leer ist: pdf txt csv rtf md doc docx xls xlsx ppt pptx odt ods odp epub jpg jpeg png gif webp avif tif tiff bmp psd ai eps mp3 m4a ogg oga wav flac mp4 m4v mov webm ogv avi mkv zip gz tgz bz2 xz 7z tar rar.
Programme eines Webservers und Dateien, die ein Browser ausführen würde (php, html, svg, js, exe und andere), werden immer
abgelehnt, auch mitten im Namen (`a.php.jpg`) und auch beim Umbenennen. `FileExtensionBlackList` aus `file.ini` zählt ebenfalls.

## Einstellungen anderer Dateien

- `ezjscore.ini`, Block `[ezjscServer_expmatrix]`: Uploads vom Browser brauchen die Richtlinie `ezjscore/call`. Ein Siteaccess oder
  `settings/override` kann `RequirePolicy=enabled` setzen (eine Ablehnung wird mit 403 beantwortet) oder `disabled` (die Richtlinie wird
  nicht verlangt; die Funktion fragt weiterhin nach dem Eigentümer eines offenen Entwurfs).
- `site.ini`, `[RoleSettings] PolicyOmitList[]=expmatrix/download` bringt die Erweiterung mit, denn die Ansicht prüft selbst, ob der
  Besucher den Inhalt lesen darf. Listen einer Erweiterung kommen nach denen eines Siteaccess hinzu, ein Siteaccess kann den Eintrag also
  nicht entfernen. Das kann nur `settings/override/site.ini.append.php`: mit einem leeren `PolicyOmitList[]` und danach jedem Eintrag, der
  bleiben soll.

## Zwei Einstellungsdateien

Eine Website mit ezs3upload hat `s3.ini` mit dem Block `[S3Settings]`. Diese Datei zählt weiter:

- Key, SecretKey, Bucket, Region, Endpoint und PathStyle kommen zusammen aus **einer** Datei: aus `expmatrix.ini`, wenn sie
  einen Bucket oder Key nennt, sonst aus `s3.ini`. Sie werden nie gemischt.
- Schreiben braucht ein `WriteAccess` in derselben Datei. Die andere Datei kann es nur strenger machen. Bei zwei Präfixen
  zählt das längere, wenn es im anderen liegt; sonst wird nichts geschrieben.
- Jede andere Einstellung kommt aus der ersten Datei, die sie enthält.
- Solange die Zugangsdaten aus `s3.ini` kommen, bleiben drei Vorgaben wie in ezs3upload: `DownloadLinks=public`, alle nicht
  verbotenen Endungen, kein `FileSizeLimit`.
