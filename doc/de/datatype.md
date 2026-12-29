# Datentyp, Templates und Links

[English](../datatype.md)

Der Datentyp heißt `expmatrix`. Ein Attribut enthält den Pfad einer Datei (`data_text`) und ihre Größe in Byte (`data_float`;
`data_int` endet bei 2 GB). Das Klassenattribut hat einen Vorgabepfad und eine Höchstgröße.

Eine hochgeladene Datei bekommt den Pfad `WritePrefix` + Adresse des Elternknotens + Dateiname, zum Beispiel
`uploads/news/bericht.pdf`. Ist der Name vergeben, auch durch eine ältere Version desselben Inhalts, wird daraus `bericht-1.pdf`, dann
`bericht-2.pdf`. Keine Datei wird überschrieben, und die ältere Version behält ihre eigene. Ein Name, den ein Inhalt noch enthält, gilt
auch dann als vergeben, wenn seine Datei fehlt.

`UniqueFolder=enabled` setzt einen zufälligen Ordner vor den Namen: `uploads/news/be355069061d/bericht.pdf`. Uploads vom Browser direkt
in den Bucket (`BrowserUpload`) haben ihn immer. Vorhandene Dateien bleiben, wo sie sind.

```
{attribute_view_gui attribute=$node.data_map.file}

<a href="{$node.data_map.file|expmatrix_link|wash}">Download</a>
```

## Signierte Links und öffentliche Dateien

`DownloadLinks=signed` (Vorgabe) verlinkt auf `expmatrix/download`. Dort wird geprüft, ob der Besucher den Inhalt lesen darf, und er
wird zu einer Adresse des Buckets weitergeleitet, die `SignedLinkSeconds` lang gilt. Die Dateien bleiben privat. Diese Links dürfen
in gecachten Seiten stehen.

`DownloadLinks=public` verlinkt auf die Adresse der Datei im Bucket. Das geht nur bei Dateien, die der Bucket jedem gibt. Neue
Dateien sind privat, wenn der Bucket nichts anderes sagt; die Erweiterung macht nie eine Datei öffentlich.

## Uploads vom Browser

`BrowserUpload=enabled` sendet die Datei an PHP vorbei direkt in den Bucket, für Dateien über den Grenzen von PHP. Der Bucket
braucht eine CORS-Regel, die POST von der Adresse der Website erlaubt.

## Templates

`content/datatype/view/expmatrix.tpl`, `content/datatype/edit/expmatrix.tpl` und die beiden für die Klasse. Operatoren:
`expmatrix_link` (Attribut zu Adresse), `expmatrix_edit_info` (für das Bearbeitungs-Template), `expmatrix_signed_url`
(Attribut: wie `expmatrix_link`; Pfad: signierte Adresse, nur unterhalb eines Ordners aus `SignedUrlFolders[]`). Eine signierte Adresse läuft
ab, deshalb hält der Operator die Seite aus dem Inhalts-Cache heraus. Nicht in einem `cache-block` verwenden
und nicht im Pagelayout: Ein Seiten-Cache kann dort länger leben als die Adresse.
