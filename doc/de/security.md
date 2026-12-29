# Sicherheit

[English](../security.md)

## Die Schreibsperre

Jede Anfrage durchläuft direkt vor dem Senden eine Prüfung, mit fertiger Adresse und fertigen Kopfzeilen.

- `WriteAccess=disabled` (Vorgabe, auch bei fehlendem oder unbekanntem Wert): nur Lesen.
- `WriteAccess=prefix`: neue Dateien nur unterhalb von `WritePrefix`. `..`, doppelte und kodierte Schrägstriche und
  Zeilenumbrüche werden abgelehnt.
- In jeder Einstellung: Keine Datei wird überschrieben (der Dienst selbst lehnt es ab, `If-None-Match`); Löschen braucht die
  Markierung, die diese Erweiterung ihren eigenen Dateien gibt; Rechte, Richtlinien, CORS- und Lebenszyklus-Regeln werden nie
  geändert; Ordner werden nie gelöscht.

Der Pfad einer hochgeladenen Datei lässt sich erraten: Ordner des Inhalts und Dateiname. Mit `DownloadLinks=signed` öffnet das nichts,
denn der Bucket ist privat, und die Website fragt nach dem Leserecht für den Inhalt. Mit `DownloadLinks=public` bekommt jeder die Datei,
der ihren Pfad errät. Wo das stört: signierte Links verwenden, oder `UniqueFolder=enabled` für neue Uploads. Wer im Inhalt einen Pfad
einträgt, erfährt, ob es eine Datei dieses Namens gibt, nicht was darin steht.

Zwei Lücken kann die Erweiterung nicht schließen:

- Für Uploads vom Browser hat S3 kein "nicht überschreiben". Der Schlüssel eines solchen Uploads ist neu und zufällig. Seine
  Signatur gilt 5 Minuten lang auch ein zweites Mal. Deshalb wird die Datei bei jedem Speichern und beim Veröffentlichen verglichen
  (ETag); eine ausgetauschte wird nicht veröffentlicht oder nicht ausgegeben. Antwortet der Bucket nicht, hält das
  Veröffentlichen mit einer Meldung an, es noch einmal zu versuchen. In der Zeit, die nach dem Veröffentlichen von den
  5 Minuten bleibt, kann die Person, die die Datei hochgeladen hat, sie noch austauschen: gegen eine gleichen Typs, die nicht
  größer ist.
- "Nicht überschreiben" und "nur diese Version löschen" sind Bedingungen, die der Dienst beachten muss. Amazon S3 tut es. Die
  Erweiterung sieht auch selbst vorher nach; bei einem Dienst, der sie übergeht, sind also nur zwei gleichzeitige Schreibvorgänge
  gefährdet. Ab 1.0.1 gilt das auch für große Dateien in Teilen: Sie sieht unmittelbar vor dem Zusammensetzen noch einmal nach. 1.0.0 sah
  nur am Anfang nach; bei einem solchen Dienst konnte daher eine Datei überschrieben werden, die während eines großen Uploads dazukam.
  `./console exp:matrix:check` sagt, zu welcher Art Ihrer gehört; [welche Dienste funktionieren](compatibility.md) nennt die uns bekannten.

## Wege hinein

Die letzte Spalte nennt die Zeilen von `tests/accesstest.php` und `tests/filetest.php`, die es belegen: mit einem Besucher, einem Mitglied, einem
Redakteur, einem Benutzer, der nur den Bucket lesen darf, und einem Administrator.

| Weg | Wer darf | Was geprüft wird | Tests |
|---|---|---|---|
| Download-Link `expmatrix/download` | jeder | Leserecht für Inhalt und Version, richtiger Datentyp. Signierte Links: Der Pfad ist nicht markiert (siehe unten). Öffentliche Links: Nichts wird signiert, der Besucher kommt zur einfachen Adresse | download, drafts of others, public links |
| Bearbeitungsformular | Redakteure des Objekts | Rechte des Kernels, Formular-Token, Endung, Größe, Pfad, Uploads pro Stunde; der Server bildet den Schlüssel | edit form |
| Browser-Upload `expmatrix::form` | Eigentümer des offenen Entwurfs | POST, Formular-Token, Bearbeitungsrecht jetzt, Endung, Größe, Uploads pro Stunde; Signatur für einen neuen Schlüssel, einen Typ, eine Höchstgröße, 5 Minuten. Beim Speichern und Veröffentlichen: angekommen, eigene Markierung, gleiche Größe und gleicher Typ, nicht ausgetauscht | browser upload, saving, number of uploads |
| Dateiverwaltung: Seiten, Öffnen, Vorschau | `expmatrix/read` | Richtlinie; Namen werden maskiert; Vorschau nur für Bilder nach ihren ersten Bytes, mit `nosniff` und einer Richtlinie, die nichts ausführt | file manager, names, previews |
| Hochladeliste und Dateifunktionen (`expmatrix/panel`) | `expmatrix/read`, Änderungen auch `upload` oder `manage` | Richtlinie, POST, Formular-Token, Schreibsperre, Endung, Größe, überschreibt nie | `tests/paneltest.php` |
| Dateiverwaltung: Hochladen, Ordner | `expmatrix/upload` | Richtlinie, POST, Formular-Token, Schreibsperre, Endung, Größe | file manager |
| Dateiverwaltung: Umbenennen, Löschen | `expmatrix/manage` | dasselbe, und: gelöscht werden nur Dateien, die diese Erweiterung abgelegt hat; Inhalte, die eine Datei verwenden, werden vorher gezeigt | file manager |
| Workflow-Ereignis, Cronjob | wer veröffentlicht; der Server | Schreibsperre; kopiert auf einen freien Pfad, prüft die Kopie; Endung; tut nichts, wenn der alte Pfad markiert ist; übernimmt keine fremde Datei | rename event, a second rename |
| Importe und APIs über das Web, Befehle für einen eingeschränkten Benutzer | deren Benutzer | der Pfad wird wie im Formular geprüft, auch in einem Anwendungsserver, der als Befehl läuft (Exponential Velocity); ein Paket behält Markierungen | import, fromString, package |
| Befehle | Shell-Benutzer des Servers | tun nichts beim Aufruf über das Web | commands and tests |
| Template-Operatoren | Template-Autoren | `expmatrix_signed_url` mit einem Attribut ist `expmatrix_link`; mit einem Pfad signiert es nur unterhalb von `SignedUrlFolders[]` (Vorgabe: leer), für jeden, der die Seite sieht | expmatrix_signed_url |
| Alte Namen von ezs3upload | wie oben | derselbe Code; die beiden Signier-Operatoren liefern eine leere Zeichenkette | old and new active |

## Gut zu wissen

- **Kein Cache behält eine Antwort.** Der Download-Link und der Dateimanager senden mit jeder Antwort
  `Cache-Control: private, no-store`, auch mit einer Ablehnung. Sonst könnte ein Cache vor der Website noch lange "nicht
  gefunden" antworten, nachdem der Inhalt wieder sichtbar ist.
- **Eine signierte Adresse funktioniert für jeden, der sie hat**, bis sie abläuft (`SignedLinkSeconds`).
- **`expmatrix/read` öffnet den ganzen Bucket.** Nur an Personen geben, denen Sie auch den Bucket geben würden.
- **Markierte Pfade.** Ein Redakteur ohne `expmatrix/read` kann einen Pfad ohne Datei eintragen, als neuen Namen der eigenen Datei,
  und bei öffentlichen Links den Pfad jeder Datei. Ein solcher Pfad wird markiert. Signierte Links geben ihn nicht aus, und ein
  Umbenennen lässt seine Datei in Ruhe. Die Markierung verschwindet, wenn das Umbenennen die eigene Datei dorthin bringt, wenn ein
  anderer Pfad eingetragen wird oder wenn ein Benutzer mit `expmatrix/read` das Kästchen im Formular ankreuzt. Speichern allein
  entfernt sie nicht.
- Befehlen auf dem Server wird vertraut, solange niemand angemeldet ist oder ein Administrator: Ein Pfad, den sie speichern, wird nicht
  markiert. Ein Programm, das für einen eingeschränkten Benutzer läuft, etwa ein MCP-Server über stdin und stdout, wird wie das Web geprüft.
- Ein Redakteur kann herausfinden, ob es einen Pfad gibt, denn eine vorhandene Datei wird abgelehnt und eine fehlende nicht.
- Bei `DownloadLinks=public` entscheidet allein der Bucket, wer eine Datei bekommt. Beim Wechsel auf `signed` bleiben markierte Pfade
  geschlossen. Pfade aus der Zeit von ezs3upload haben keine Markierung: Sehen Sie sie vorher durch, denn ab dann bekommen die Leser
  der Inhalte diese Dateien.
- **Umbenennen kopiert die Rechte (ACL) eines Objekts nicht.** Die neue Datei hat die Rechte, die der Bucket neuen Dateien gibt.
  Waren einzelne Dateien per ACL öffentlich, ist eine umbenannte privat, bis Sie das im Bucket ändern.
- Kann die Datenbank nicht sagen, ob Inhalte eine Datei verwenden, gilt die Datei als verwendet und wird nicht gelöscht.
- Bilder, PDF, Ton und Video öffnen sich im Browser, von der Adresse des Buckets und nie von der Ihrer Website. Alles andere
  wird heruntergeladen.
- Seiten nennen bei Fehlern weder Adresse noch Schlüssel des Buckets; der Grund steht in `error.log`.
- Override-Templates für ezs3upload können dessen altes Upload-Skript enthalten, das die Schreibsperre nicht kennt.
  Entfernen Sie sie.
- Die Rechte des Schlüssels sind die zweite Sperre: [INSTALL.de.md](../../INSTALL.de.md).
