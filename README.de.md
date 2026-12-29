# Exponential Matrix

**Exponential Matrix Dateiverwaltung. Datentyp für Dateien in S3-kompatiblem Speicher und Verwaltung des Buckets für Exponential.**

[English](README.md) · [Installation](INSTALL.de.md) · [Sicherheit](doc/de/security.md) · [Alle Dokumente](#dokumente)

Große Dateien liegen in einem Bucket, die Inhalte enthalten ihre Pfade, und die Website entscheidet, wer sie bekommt.

- **Datentyp**: Datei im Bearbeitungsformular hochladen, eine aus dem Bucket wählen oder ihren Pfad eintragen.
- **Links nach Ihren Rollen**: Wer den Inhalt nicht lesen darf, bekommt keinen Link zur Datei.
- **Dateiverwaltung** in der Administration: Ordner, Suche, Größen, öffentlich oder privat, Vorschau, Hochladen,
  Umbenennen, Löschen. Sie zeigt, welche Inhalte eine Datei verwenden.
- **Schreibsperre**: Es wird nichts geschrieben, bis Sie es erlauben, und dann nur unterhalb des genannten Ordners. Eine
  vorhandene Datei wird nicht überschrieben, und löschen lassen sich nur Dateien, die diese Erweiterung abgelegt hat.
- **Große Dateien gehen in Teilen**, bis 5 GB je Datei, viele auf einmal, mit Warteschlange, Fortschrittsbalken und neuen Versuchen nach einer
  unterbrochenen Verbindung.
- **Umbenennen** durch Ändern des Pfads im Inhalt, mit Workflow-Ereignis oder Cronjob.
- Kein Schlüssel des Buckets steht je in einer Seite.

## Voraussetzungen

Exponential 6.0.15, PHP 7.4 bis 8.6 mit curl, json, mbstring und SimpleXML, für die Dateiverwaltung die Erweiterung
ezformtoken. Ein Bucket bei Amazon S3 oder ein anderer Dienst mit S3-Protokoll, eingetragen als `Endpoint`: SeaweedFS, RustFS und
Versity S3 Gateway haben alle unsere Tests bestanden; andere gehen mit Einschränkungen, manche gar nicht.
[Welche Dienste funktionieren](doc/de/compatibility.md) sagt es für jeden, `./console exp:matrix:check` für Ihren.

## Installation

```bash
composer require se7enxweb/exp_matrix
```

Das Paket steht auf [Packagist](https://packagist.org/packages/se7enxweb/exp_matrix). Die weiteren Schritte stehen in [INSTALL.de.md](INSTALL.de.md).

## Schnellstart

![Die Dateiverwaltung im Bearbeitungsformular](doc/images/file-manager-edit-form.png)

1. Erweiterung installieren und aktivieren: [INSTALL.de.md](INSTALL.de.md).
2. Schlüssel, Bucket und Region in `settings/override/expmatrix.ini.append.php` eintragen.
3. Einer Inhaltsklasse ein Attribut vom Typ *Matrix-Datei (S3-kompatibler Speicher)* hinzufügen.
4. *Setup > Exponential Matrix* öffnen.

## Dokumente

| | |
|---|---|
| [INSTALL.de.md](INSTALL.de.md) | Schritt für Schritt, Rechte des Schlüssels, Entfernen |
| [doc/de/settings.md](doc/de/settings.md) | alle Einstellungen |
| [doc/de/compatibility.md](doc/de/compatibility.md) | welche Dienste funktionieren, und was man für jeden einträgt |
| [doc/de/security.md](doc/de/security.md) | Schreibsperre, wer was darf, und der Test dazu |
| [doc/de/file-manager.md](doc/de/file-manager.md) | die Seite in der Administration |
| [doc/de/datatype.md](doc/de/datatype.md) | Datentyp, Templates, Links |
| [doc/de/rename.md](doc/de/rename.md) | Dateien aus dem Inhalt heraus umbenennen |
| [doc/de/commands.md](doc/de/commands.md) | Befehle und Cronjob |
| [doc/de/moving.md](doc/de/moving.md) | Umstieg von ezs3upload |
| [doc/de/tests.md](doc/de/tests.md) | die Tests und wie man sie ausführt |
| [doc/de/problems.md](doc/de/problems.md) | Probleme und Antworten |
| [doc/de/changelog.md](doc/de/changelog.md) | Änderungen |

## Lizenz und Herkunft

GNU General Public License v2.0 oder neuer, siehe [LICENSE](LICENSE). Exponential Matrix ist aus der Erweiterung
ezs3upload von Brookins Consulting und Think Creative entstanden.
