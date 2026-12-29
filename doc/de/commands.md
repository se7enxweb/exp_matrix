# Befehle und Cronjob

[English](../commands.md)

Als `./console <Befehl>` im Hauptordner der Installation ausführen; `--help` erklärt jeden.

| Befehl | Optionen | |
|---|---|---|
| `exp:matrix:upload` | `--file= [--subdirectory=] [--nodeid=] [--removetempfile]` | lädt eine lokale Datei hoch |
| `exp:matrix:upload-url` | `--url= [--subdirectory=] [--nodeid=] [--removetempfile]` | lädt eine Datei einer anderen Website herunter und in den Bucket |
| `exp:matrix:upload-list` | `--list=files.txt [--subdirectory=] [--removetempfile]` | dasselbe für eine Liste, in vorhandene Inhalte |
| `exp:matrix:upload-list-new` | `--list=files.txt [--subdirectory=] [--removetempfile]` | dasselbe, mit einem neuen Inhalt je Datei |
| `exp:matrix:rename` | `[--parent-node=] [--hours=] [--min=]` | benennt Dateien kürzlich geänderter Inhalte um |
| `exp:matrix:rename-file` | `--old-path= --new-path=` | kopiert eine Datei auf einen neuen Pfad |
| `exp:matrix:sizes` | `[--store]` | trägt fehlende Größen ein |
| `exp:matrix:check` | `[--yes]` | fragt den Dienst, ob er die Bedingungen gegen das Überschreiben beachtet |
| `exp:matrix:migrate` | `[--apply] [--back]` | stellt Inhalte von ezs3upload auf die neuen Namen um |

Cronjob: `php runcronjobs.php expmatrix`. Er betrachtet Inhalte der letzten `MinsAgo` Minuten. Der alte Name `rename_aws_s3_files`
geht auch.

`exp:matrix:check` versucht viermal, was der Dienst ablehnen muss: einen Upload, eine Kopie und das Ende eines Uploads in Teilen auf eine
vorhandene Datei, und das Löschen einer anderen Version. Es legt zwei leere Dateien in einem neuen Ordner unterhalb von `WritePrefix` an und löscht sie wieder; es fragt vorher.
Ohne Terminal, etwa bei `ssh host './console exp:matrix:check'`, in einem Cronjob oder hinter einer Pipe, kann es nicht fragen: Es sagt das,
tut nichts und endet mit einem Fehler. `--yes` macht ohne die Frage weiter.
In einem Bucket mit Versionierung bleiben ihre alten Versionen. Wird eine Bedingung übergangen, endet es mit einem Fehler.
Es nennt jede Datei, die es nicht löschen konnte.

Die Schreibsperre gilt auch für Befehle.
