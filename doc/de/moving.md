# Umstieg von ezs3upload

[English](../moving.md)

Inhalte, Klasse, Workflow-Ereignis und `s3.ini` von ezs3upload funktionieren mit Exponential Matrix unverändert. Die Namen lassen sich
später umstellen.

1. Datenbank sichern.
2. `extension/exp_matrix` ablegen, in `ActiveExtensions` `ezs3upload` durch `exp_matrix` ersetzen, Autoloads neu erzeugen, Caches
   löschen. Sind beide aktiv, zählt Exponential Matrix und warnt.
3. `WriteAccess` (und `WritePrefix`) in `s3.ini` eintragen. Ohne das wird nichts mehr geschrieben.
4. Override-Templates von `content/datatype/edit/ezs3upload.tpl` suchen und ihre Upload-Skripte entfernen. Die Operatoren
   `aws_s3_policydoc64` und `aws_s3_sigpolicydoc` liefern jetzt eine leere Zeichenkette.
5. Den Schlüssel des Buckets wechseln: [INSTALL.de.md](../../INSTALL.de.md).
6. Wenn alles läuft: `./console exp:matrix:migrate` zeigt, was geändert würde, `--apply` führt es aus. Zurück geht es mit
   `--back --apply`; das nimmt nur zurück, was umgestellt wurde, nicht was Sie seitdem angelegt haben. Bricht es ab, sagt es, was
   geändert wurde. Danach den Namen des Datentyps in Override-Bedingungen ersetzen und `s3.ini` `[S3Settings]` nach `expmatrix.ini`
   `[MatrixSettings]` übernehmen. Dort `DownloadLinks` setzen, denn in der neuen Datei ist die Vorgabe `signed`.

Von den Richtlinien wird nur `exps3upload/download` umgestellt. Andere dieses Moduls (`anypath` oder alle Funktionen) erlauben mehr. Der
Befehl nennt sie mit ihren Rollen, und Sie entscheiden, ob eine Rolle `expmatrix/read`, `upload` oder `manage` bekommt.

Anders als in ezs3upload: Größen werden beim Speichern abgefragt, nicht beim Anzeigen (`exp:matrix:sizes --store` trägt alte nach);
Adresslisten kommen aus einer Datei; `--permissions` gibt es nicht mehr; die alte
Browser-Dateiverwaltung (eine neue steht an ihrer Stelle) und der Flash-Upload sind weg.
