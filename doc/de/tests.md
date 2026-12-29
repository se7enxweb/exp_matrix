# Tests

[English](../tests.md)

Alle Tests außer `services.sh` verwenden `tests/fakes3.php`, einen kleinen Ersatz für S3 auf demselben Rechner, und alle erfundene Schlüssel. Keiner erreicht
einen echten Bucket.

| Test | Braucht | Zeigt |
|---|---|---|
| `php extension/exp_matrix/tests/locktest.php` | PHP | Schreibsperre, beide Einstellungsdateien, Client; seine Signatur ist gleich der des Kernels |
| `php extension/exp_matrix/tests/pathtest.php` | eine Installation, keine Änderung der Datenbank | Datentyp, Ereignis, Befehle und Cronjob halten sich an die Sperre |
| `php extension/exp_matrix/tests/accesstest.php` | eine **Wegwerf-Installation** mit Webserver | wer was darf, über HTTP; legt Benutzer, Rollen und Inhalte an. Der Dateikopf erklärt den Aufruf |
| `php extension/exp_matrix/tests/paneltest.php` | dieselbe Installation | die Serverfunktionen hinter der Hochladeliste: Richtlinien, Formular-Token, Pfade, vergebene Namen, neuer Versuch |
| `php extension/exp_matrix/tests/partstest.php` | dieselbe Installation; das PHP des Webservers mit `upload_max_filesize` und `post_max_size` über 9 MB, etwa 64M | große Dateien in Teilen: Rechte, der Nachweis, falsche Größen, vergebener Name, verlorene Antworten, Aufräumen |
| `php extension/exp_matrix/tests/filetest.php` | dieselbe Installation, ein zweiter Siteaccess mit öffentlichen Links | welche Datei ein Pfad ausgeben darf; Umbenennen, Löschen, Import, Uploads, `exp:matrix:check` |
| `php extension/exp_matrix/tests/inactivetest.php` | die Wegwerf-Website von `runall.sh`, als ihr letzter Test | die Erweiterung ist installiert und nicht aktiv: keine Einstellung, Klasse, Seite, kein Befehl und kein Cronjob von ihr wirkt |
| `bash extension/exp_matrix/tests/services.sh` | PHP; ein Programm für Container; für MinIO dessen Programm | der Client gegen echte Dienste auf diesem Rechner, nacheinander in festen Versionen, mit leerem Bucket und erfundenen Schlüsseln: Listen, Namen, Teile, Kopien, Links, Formulare, gleichzeitiges Schreiben, die Bedingungen. Was ein Dienst bekanntermaßen nicht kann, steht im Skript. GitHub führt es aus, wenn sich der Client oder dieser Test ändert, oder von Hand. Die Ergebnisse stehen in [Welche Dienste funktionieren](compatibility.md) |
| `bash extension/exp_matrix/tests/runall.sh sqlite pagetest` | was runall braucht, und Playwright für Python mit Chromium | die Seiten im Browser: hell und dunkel, 1440 und 960 px, Englisch und Deutsch, Tastatur, der eingetippte Ordner, eine neue Anmeldung; behält Bilder |
| `php extension/exp_matrix/tests/migratetest.php` | eine **Wegwerf-Installation** | Umstieg von ezs3upload, Abbruch mittendrin und der Weg zurück |
| `php extension/exp_matrix/tests/sqltest.php` | eine Installation, keine Datenbank | die Anweisungen versteht jede Datenbank |

## Alle auf einmal

```bash
bash extension/exp_matrix/tests/runall.sh sqlite
```

Im Wurzelverzeichnis eines Exponential ausführen, das Sie eigens dafür entpackt haben, mit seinen Paketen (`composer update --no-dev`) und
**ohne Website**. Das Skript schreibt Einstellungen mit erfundenen Schlüsseln, legt eine Datenbank an, startet den Webserver von PHP und den
Ersatz für S3 auf 127.0.0.1 und führt jede Testdatei aus. Eine Installation mit einer Website lehnt es ab. `mysqli` und `postgresql` brauchen
eine leere Datenbank eines Servers auf demselben Rechner; der Kopf des Skripts nennt die Variablen. `EXPMATRIX_PHP` wählt das PHP.

`bash tests/quick.sh` braucht nur PHP: die Syntax jeder Datei und locktest.

Beide enden mit einem Fehler, wenn PHP etwas in der Erweiterung als veraltet meldet.

## Was wann läuft

GitHub führt dies bei jedem Pull Request und jeder Änderung von `main` aus, mit dem aktuellen `main` von Exponential:

| PHP | Datenbank | Tests |
|---|---|---|
| 7.4 bis 8.6, jede Version | keine | Syntax und locktest |
| 7.4 | SQLite | alle |
| 8.5 und 8.6 | SQLite, MySQL 8.4, MariaDB 11.4, PostgreSQL 16 | alle |

Der Seitentest läuft, wenn sich eine Seite, ihr Skript oder ihre Gestaltung ändert, unter PHP 8.6 mit SQLite.

Von Hand für 1.0.0: pathtest, accesstest, paneltest, filetest und partstest mit Exponential Velocity als Webserver, unter PHP 8.5
und 8.6. MongoDB: nur die Bedingungen der Anweisungen, durch die Übersetzung ihres Treibers. Oracle: nur der Text der Anweisungen.
Beide liefen nicht mit einem Server.
