# Änderungen

[English](../changelog.md)

## 1.0.1 (noch nicht veröffentlicht)

- Behoben: Umbenennen, Verschieben oder Kopieren einer sehr großen Datei darf beim Speicherdienst 5 Minuten dauern. Nach einer Minute
  wurde es als gescheitert gemeldet, obwohl der Dienst es zu Ende brachte.
- Behoben: `exp:matrix:check` wartet ohne Terminal nie auf eine Antwort. Es sagt das und nennt `--yes`.
- Neu: `exp:matrix:check` fragt auch, ob das Ende eines Uploads in Teilen eine vorhandene Datei in Ruhe lässt.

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
