# Dateiverwaltung

[English](../file-manager.md)

*Setup > Exponential Matrix*, für Benutzer mit `expmatrix/read`. Alle Anfragen laufen über den Server.

- **Ordner und Dateien** seitenweise. S3 blättert nur vorwärts, deshalb gibt es *Erste Seite* und *Nächste Seite*.
- **Suche** in den Pfaden des Ordners und darunter, ohne Unterschied zwischen Groß- und Kleinschreibung. Sie sieht bis zu 5000
  Dateien auf einmal an; *Weitersuchen* macht dort weiter.
- **Zugriff** sagt, ob jeder die Datei ohne Link der Website bekommt.
  Dateien mit einem Teil `.` oder `..` im Pfad stehen als nicht bekannt in der Liste und lassen sich nicht öffnen.
- **Die Seite einer Datei** zeigt Größe, Typ, Datum, bei Bildern eine Vorschau, und die Inhalte, die sie verwenden, auch in
  älteren Versionen.
- **Hochladen und neuer Ordner**: Buchstaben und Ziffern jeder Schrift, Punkt, Binde- und Unterstrich bleiben im Namen; Leerzeichen
  und andere Zeichen werden zum Unterstrich. Aus `Größe 1.pdf` wird `Größe_1.pdf`. Ein langer Name wird auf 120 Buchstaben (200
  Bytes) gekürzt und behält seine Endung. macOS schreibt einen Umlaut als zwei Zeichen; mit der PHP-Erweiterung intl wird er wie
  überall sonst als eines gespeichert. Uploads laufen über PHP, dessen Grenzen zählen (`upload_max_filesize`, `post_max_size`).
- **Viele Dateien**: Beliebig viele Dateien oder einen Ordner auswählen oder ablegen; Dateien aus Unterordnern kommen mit, und alle
  landen im angezeigten Ordner. Einige laufen gleichzeitig (`UploadsAtOnce`), die anderen warten. Eine oder alle lassen sich anhalten,
  fortsetzen, abbrechen oder noch einmal versuchen. Der Balken zählt gesendete Bytes und Dateien, die im Bucket gefunden wurden, und
  zeigt 100 % erst, wenn jede Datei dort gefunden wurde. Nach vergebenen Namen wird einmal für alle gefragt. Nach einer unterbrochenen
  Verbindung oder bei ausgelastetem Server wird eine Datei von selbst noch einmal gesendet, bis zu siebenmal mit wachsenden Pausen.
  Nach einer neuen Anmeldung in einem anderen Tab geht die Liste weiter.
- **Große Dateien** gehen in Teilen von 8 MB oder mehr, eine unterbrochene Verbindung kostet also nur einen Teil. Teile, die S3
  hat, werden nicht noch einmal gesendet, und die Datei erscheint erst, wenn alle da sind und ihre Größen zusammen stimmen. PHP
  muss dafür Formulare von etwas mehr als 5 MB annehmen; bei kleineren Grenzen wird eine Datei am Stück gesendet, wofür
  `OnePieceLimit` eine niedrigere Grenze setzen kann. Uploads, die 7 Tage lang niemand beendet hat, gibt der Cronjob
  `expmatrix-parts` auf, und zwar nur solche, die diese Erweiterung begonnen hat.
- **Buckets mit KMS-Verschlüsselung**: Der ETag von S3 sagt dort nichts über den Inhalt. Das zählt nur, wenn eine Datei angekommen
  ist, aber die letzte Antwort verloren ging: Die Liste kann nicht wissen, dass es ihre eigene Datei ist, und meldet den Namen als
  vergeben. Die Datei im Bucket ist vollständig, und nichts wird überschrieben. *Alle auslassen* wählen; ein neuer Name würde sie
  ein zweites Mal speichern.
- **Umbenennen**: Die Datei wird kopiert, die Kopie geprüft, und auf Wunsch werden die Inhalte geändert, wenn Sie alle bearbeiten
  dürfen. Die alte Datei wird nur gelöscht, wenn nichts sie mehr verwendet und diese Erweiterung sie abgelegt hat.
  Rechte (ACL) der alten Datei werden nicht kopiert.
  S3 kopiert höchstens 5 GB auf einmal, und auch Uploads enden hier dort. Eine größere Datei, die ein anderes Programm in den Bucket
  gelegt hat, lässt sich ansehen und herunterladen, aber nicht umbenennen, verschieben oder kopieren.
- **Löschen**: nur Dateien, die diese Erweiterung abgelegt hat. Rückgängig nur über die Versionierung des Buckets.

## Im Bearbeitungsformular

![Der Dateimanager im Bearbeitungsformular: links Ordner und Dateien, rechts die gewählte Datei und die Uploads](../images/file-manager-edit-form.png)

Wer `expmatrix/read` hat, findet den Dateimanager auch im Bearbeitungsformular des Datentyps, geöffnet über dem Pfad. Er beginnt im
Ordner der gewählten Datei, sonst im Ordner für neue Uploads. Ein eingetippter Ordner gilt für Uploads sofort, auch bevor die Liste ihn
zeigt. Eine Datei anklicken und *Diese Datei verwenden*, oder doppelt
klicken: Das füllt *Pfad im Bucket*. Eine einzelne hochgeladene Datei ist sofort gewählt. Im Inhalt ändert sich nichts, bevor Sie
speichern oder veröffentlichen.

Jede Zeile hat ein Menü (drei Punkte oder rechte Maustaste): öffnen, verwenden, herunterladen, Pfad kopieren, Link kopieren,
umbenennen, kopieren, verschieben, löschen. Der Link läuft nie ab. Mit `DownloadLinks=public` ist er die Adresse im Bucket.
Mit signierten Links heißt der Eintrag *Link für Redakteure kopieren*: Er ist die Adresse der Website für die bearbeitete
Version, und die Website prüft jedes Mal das Leserecht für diese Version; deshalb hat nur die Datei einen, mit der der
Entwurf gespeichert wurde, und nach einer neueren Version gilt deren Link. Er führt auf die Website, auf der er kopiert
wurde: In der Administration kopiert, verlangt er dort eine Anmeldung. Für Besucher den Link von der Seite des Inhalts
nehmen.

Hochladen, Kopieren, Umbenennen und Verschieben überschreiben nie und lehnen einen Namen ab, den ein Inhalt noch hat, obwohl
die Datei fehlt; die alte Datei verschwindet erst nach der Prüfung der Kopie. Ordner werden Datei für Datei kopiert,
verschoben und gelöscht, bis zu 1000 Dateien; ein leerer Ordner bleibt, weil die Schreibsperre keine Ordner löscht. Ohne die
Richtlinie und ohne JavaScript bleiben das einfache Dateifeld und der Pfad.

Was die Schreibsperre nicht erlaubt, wird nicht angeboten; die Seite nennt den Grund. Änderungen stehen im Audit-Log
(`exp_matrix`).
