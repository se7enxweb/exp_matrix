# Änderungen

[English](../changelog.md)

## 1.0.1 (2026-12-29)

- Behoben: Umbenennen, Verschieben oder Kopieren einer sehr großen Datei darf beim Speicherdienst 5 Minuten dauern. Nach einer Minute
  wurde es als gescheitert gemeldet, obwohl der Dienst es zu Ende brachte.
- Behoben: `exp:matrix:check` wartet ohne Terminal nie auf eine Antwort. Es sagt das und nennt `--yes`.
- Neu: `exp:matrix:check` fragt auch, ob das Ende eines Uploads in Teilen eine vorhandene Datei in Ruhe lässt.
- Behoben: Ein großer Upload in Teilen sieht unmittelbar vor dem Zusammensetzen noch einmal nach, ob sein Name frei ist. Bei einem Dienst, der die
  Bedingung gegen das Überschreiben übergeht, wurde eine Datei überschrieben, die jemand während des Uploads unter diesem Namen abgelegt
  hatte. Bei Amazon S3 lehnt das laut Dokumentation der Dienst selbst ab.
- Neu: [Welche Dienste funktionieren](compatibility.md): was getestet ist, was die Dokumentation der Anbieter sagt, und die Einstellungen für jeden.
  SeaweedFS, RustFS, Versity S3 Gateway, Garage und CloudServer wurden getestet.
- Neu: PHP 7.4. Die Erweiterung braucht jetzt PHP 7.4 bis 8.6.
- Neu: Wo die Erweiterung installiert und nicht eingerichtet ist, sagen ihre Befehle das in einem Satz und tun nichts.
- Behoben: Namen von Dateien und Ordnern behalten ihre Buchstaben, `Größe.pdf` ebenso wie Namen in anderen Schriften. Schon
  gespeicherte Dateien behalten den Namen, den sie haben.
- Behoben: Im Bearbeitungsformular gilt ein eingetippter Ordner sofort für das Hochladen, auch ohne *Dorthin*.
- Behoben: Nach einer neuen Anmeldung in einem anderen Tab gehen Umbenennen, Löschen und neue Ordner im Bearbeitungsformular, ohne die
  Seite neu zu laden.
- Behoben: Die Seite einer Datei, die wie ein Bild heißt und keines ist, zeigt kein kaputtes Bild mehr.
- Behoben: Im Bearbeitungsformular geht der Tastaturfokus auf den Knopf der Zeile zurück, wenn Rollen ihr Menü schließt; Größen sind so
  genau wie in der Dateiverwaltung.
- Neu: Die Dateiverwaltung sagt, dass eine Datei hochgeladen oder gelöscht oder ein Ordner angelegt ist.
- Neu: Eine Datei über 5 GB, die ein anderes Programm in den Bucket gelegt hat, lässt sich nicht umbenennen, verschieben oder kopieren;
  die Meldung sagt, warum.
- Geändert: Zeiteinheiten auf Deutsch; die Liste der Dateien passt auf schmale Seiten.
- Berichtigung: In den Hinweisen zu 1.0.0 steht, Dateien über 5 GB ließen sich hochladen. Das war falsch. Uploads enden bei 5 GB, auch
  in Teilen.

## 1.0.0 (2026-12-29)

Erste Version unter dem Namen Exponential Matrix, entstanden aus ezs3upload 0.4.7.

- Neu: Dateiverwaltung in der Administration, mit eigenen Rechten.
- Neu: viele Dateien auf einmal in der Dateiverwaltung, mit Liste, Fortschrittsbalken und neuen Versuchen nach einer unterbrochenen Verbindung.
- Neu: der Dateimanager im Bearbeitungsformular: wählen, hochladen, umbenennen, kopieren, verschieben, löschen.
- Neu: große Dateien gehen in Teilen.
- Neu: Hochgeladene Dateien behalten ihren Namen; `UniqueFolder=enabled` gibt jeder einen eigenen zufälligen Ordner.
- Neu: Schreibsperre; signierte Links, die nach dem Leserecht für den Inhalt fragen; sichere Vorgaben für neue Websites.
- Neu: `Endpoint` und `PathStyle` für S3-kompatible Dienste; `exp:matrix:migrate`; `exp:matrix:check`; Deutsch; Tests, die GitHub bei jeder Änderung ausführt.
- Geändert: PHP 8.0 bis 8.6; Signatur Version 4; Größen über 2 GB; Umbenennen verliert keine Datei.
- Entfernt: der Schlüssel des Buckets im Bearbeitungsformular, die Dateiverwaltung, die mit diesem Schlüssel im Browser lief, der Flash-Upload, die alte AWS-Bibliothek.
