# Tests

[English](../tests.md)

Alle Tests verwenden `tests/fakes3.php`, einen kleinen Ersatz für S3 auf demselben Rechner, und erfundene Schlüssel. Keiner erreicht
einen echten Bucket.

| Test | Braucht | Zeigt |
|---|---|---|
| `php extension/exp_matrix/tests/locktest.php` | PHP | Schreibsperre, beide Einstellungsdateien, Client; seine Signatur ist gleich der des Kernels |
| `php extension/exp_matrix/tests/pathtest.php` | eine Installation, keine Änderung der Datenbank | Datentyp, Ereignis, Befehle und Cronjob halten sich an die Sperre |
| `php extension/exp_matrix/tests/accesstest.php` | eine **Wegwerf-Installation** mit Webserver | wer was darf, über HTTP; legt Benutzer, Rollen und Inhalte an. Der Dateikopf erklärt den Aufruf |
| `php extension/exp_matrix/tests/paneltest.php` | dieselbe Installation | die Serverfunktionen hinter der Hochladeliste: Richtlinien, Formular-Token, Pfade, vergebene Namen, neuer Versuch |
| `php extension/exp_matrix/tests/partstest.php` | dieselbe Installation, PHP nimmt Formulare von 9 MB | große Dateien in Teilen: Rechte, der Nachweis, falsche Größen, vergebener Name, verlorene Antworten, Aufräumen |
| `php extension/exp_matrix/tests/filetest.php` | dieselbe Installation, ein zweiter Siteaccess mit öffentlichen Links | welche Datei ein Pfad ausgeben darf; Umbenennen, Löschen, Import, Uploads, `exp:matrix:check` |
| `php extension/exp_matrix/tests/migratetest.php` | eine **Wegwerf-Installation** | Umstieg von ezs3upload, Abbruch mittendrin und der Weg zurück |
| `php extension/exp_matrix/tests/sqltest.php` | eine Installation, keine Datenbank | die Anweisungen versteht jede Datenbank |

Für 1.0.0 ausgeführt: alles mit SQLite unter PHP 8.0, 8.2 und 8.5; die drei Tests für Wegwerf-Installationen auch mit MariaDB 11.4 und
PostgreSQL 16; accesstest und filetest auch mit Exponential Velocity als Webserver. MongoDB: nur die Bedingungen der Anweisungen, durch
die Übersetzung ihres Treibers. Oracle: nur der Text der Anweisungen. Beide liefen nicht mit einem Server.
