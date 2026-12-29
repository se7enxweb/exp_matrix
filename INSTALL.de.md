# Exponential Matrix installieren

[English](INSTALL.md)

## 1. Der Bucket

- **Block Public Access** eingeschaltet lassen. Die Website signiert für jeden Download einen Link, keine Datei muss
  öffentlich sein. Werden Links zu öffentlichen Dateien dieses Buckets anderswo verwendet, prüfen Sie diese zuerst: Sie
  enden mit der Sperre.
- **Versionierung** einschalten, wenn sich gelöschte Dateien wiederherstellen lassen sollen.
- Einen **eigenen Schlüssel für diese Website** anlegen, mit diesen Rechten und keinen weiteren. `example-bucket` und
  `uploads/` ersetzen:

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

Der Schlüssel kann nur diesen Bucket auflisten und lesen und nur unterhalb eines Ordners schreiben. Er kann keine Rechte
ändern, keine Versionen löschen und keinen anderen Bucket erreichen. Die Liste entspricht dem, was die Erweiterung sendet;
probieren Sie sie mit Ihrem Bucket aus, bevor die Website online geht.

Die letzten beiden Rechte sind für große Dateien, die in Teilen gehen. Teile eines Uploads, den niemand beendet hat, kosten
Speicherplatz und stehen in keiner Dateiliste. Der Cronjob `php runcronjobs.php expmatrix-parts` gibt die dieser Erweiterung nach
7 Tagen auf. Wir empfehlen zusätzlich eine Lebenszyklusregel des Buckets (*Unvollständige mehrteilige Uploads löschen*); legen Sie
sie selbst an, die Erweiterung tut das nie.

## 2. Die Erweiterung

Sie braucht Exponential 6.0.15 und PHP 7.4 bis 8.6.

Haben die Standardpakete von Exponential 6.0.15 sie mitgebracht, liegt sie schon in `extension/exp_matrix`, und nur das Aktivieren fehlt:
unter der `composer`-Zeile weitermachen. Bis dahin tut sie nichts.

```bash
composer require se7enxweb/exp_matrix
```

oder den Ordner nach `extension/exp_matrix` kopieren. Dann unter *Setup > Erweiterungen* aktivieren und ausführen:

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

PHP-FPM neu laden. Hält der Webserver PHP im Speicher, ihn neu starten, sonst wirken neue und geänderte Klassen nicht; mit
Velocity: `./console exp:velocity restart`. Das gilt auch für jedes spätere Update der Erweiterung. **Danach** die Caches der Templates noch einmal leeren:

```bash
for id in design_base template-override template content; do php bin/php/ezcache.php --clear-id=$id; done
```

Eine Seite, die zwischen dem ersten Leeren und dem Neuladen aufgerufen wird, speichert die alte Liste der Templates wieder.
Die Website zeigt dann an der Stelle der Datei **gar nichts**, ohne Fehlermeldung. Bei mehreren Webservern all das auf jedem.
`./console exp:matrix:check` (Schritt 6) meldet eine solche Liste.

## 3. Die Einstellungen

`settings/override/expmatrix.ini.append.php` anlegen, Eigentümer ist der Benutzer des Webservers, Modus 640. Die Datei
enthält den Schlüssel, also nie einchecken.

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

`FileSizeLimit` legt die größte Datei beim Hochladen in KB fest; mehr als 5 GB gehen nie. Ohne diesen Wert gilt 1 GB, oder, wenn die Zugangsdaten noch
aus `s3.ini` kommen, nur die Grenze von PHP (`upload_max_filesize`, `post_max_size`). Exponential hat keine eigene Grenze
für Dateien. Deshalb einen Wert setzen, der zur Website passt, zum Beispiel `FileSizeLimit=204800` für 200 MB.
`OnePieceLimit` begrenzt eine Datei, die in einer einzigen Anfrage kommt, etwa im einfachen Dateifeld; größere gehen dann in der
Dateiverwaltung in Teilen.

Für eine Website, die nur liest, `WriteAccess` weglassen. Die Datei, die den Bucket nennt, muss `WriteAccess` selbst
enthalten, sonst bleibt das Schreiben aus. Alle Einstellungen: [doc/de/settings.md](doc/de/settings.md).

## 4. Klasse und Rollen

Einer Inhaltsklasse ein Attribut vom Typ *Matrix-Datei (S3-kompatibler Speicher)* hinzufügen. Besucher brauchen kein neues
Recht: `expmatrix/download` prüft, ob sie den Inhalt lesen dürfen. Für die Redaktion:

| Richtlinie | Erlaubt |
|---|---|
| `expmatrix/read` | **jede** Datei des Buckets sehen und herunterladen und jede in Inhalten verlinken |
| `expmatrix/upload` | in der Dateiverwaltung hochladen und Ordner anlegen (mit `read`) |
| `expmatrix/manage` | in der Dateiverwaltung umbenennen und löschen (mit `read`) |
| `ezjscore/call` | nur für Uploads vom Browser direkt in den Bucket (`BrowserUpload`); eine Richtlinie mit Funktionsliste muss `expmatrix` enthalten |

## 5. Umbenennen, falls gewünscht

Entweder das Workflow-Ereignis *Exponential Matrix: Dateien im Bucket umbenennen* am Trigger content / publish / after,
oder der Cronjob: `php runcronjobs.php expmatrix`. Siehe [doc/de/rename.md](doc/de/rename.md).

## 6. Test

1. *Setup > Exponential Matrix* listet den Bucket auf.
2. Eine kleine Datei in den Ordner aus `WritePrefix` hochladen, öffnen und wieder löschen.
3. Bei einem anderen Dienst als Amazon S3: `./console exp:matrix:check`, bevor dort jemand schreibt. [Welche Dienste funktionieren](doc/de/compatibility.md) erklärt die Zeilen.
4. Eine Datei im Inhalt hochladen, veröffentlichen und den Link als Besucher öffnen. Danach mit einem Inhalt probieren, den
   der Besucher nicht lesen darf.

## Den Schlüssel wechseln

Zweiten Schlüssel anlegen, auf jedem Server eintragen, testen, den alten deaktivieren und einige Tage später löschen. Sofort
tun, wenn ein Schlüssel anderen bekannt sein könnte. Anzeichen: Der Schlüssel steht in einer Seite, einem Log, einem Backup
oder einem Repository; oder IAM ("zuletzt verwendet") und CloudTrail zeigen Anfragen, die nicht von Ihren Servern kommen.
Beim
Umstieg von ezs3upload legen Sie einen neuen Schlüssel für die Website an und deaktivieren den alten.

## Umstieg von ezs3upload

[doc/de/moving.md](doc/de/moving.md)

## Entfernen

Die Erweiterung aus `ActiveExtensions` nehmen, Caches löschen, Ordner und Einstellungsdatei löschen. Die Dateien im Bucket
und die Pfade in den Inhalten bleiben. Attribute des Datentyps zeigen nichts, solange die Erweiterung aus ist.
