# Probleme und Antworten

[English](../problems.md)

**"Das Hochladen ist auf dieser Website ausgeschaltet."** `WriteAccess` fehlt oder ist `disabled` in der Datei, die den Bucket nennt, oder
`WritePrefix` ist leer, zu kurz oder endet nicht mit einem Schrägstrich. Der Grund steht in `error.log`.

**Ein Besucher bekommt "Access Denied" vom Bucket.** Die Datei ist privat und der Link öffentlich. `DownloadLinks=signed` setzen.

**Ein Download wird nicht gefunden, obwohl es die Datei gibt.** Der Pfad ist markiert: Er wurde eingetragen, bevor es die Datei gab,
oder solange Links öffentlich waren. Ein Benutzer mit `expmatrix/read` öffnet den Inhalt, sieht sich die Datei an, kreuzt das Kästchen
am Pfad an und veröffentlicht.

**"Auf diese Datei dürfen Sie nicht verlinken."** Die Datei gibt es, und sie gehört zu keiner Version dieses Inhalts. Laden Sie sie
hoch, oder jemand mit `expmatrix/read` trägt den Pfad ein.

**Die Größe fehlt.** S3 hat beim Speichern nicht geantwortet: `./console exp:matrix:sizes --store`.

**Ein Upload vom Browser scheitert sofort.** Dem Bucket fehlt die CORS-Regel für POST von dieser Website. Regel anlegen oder
`BrowserUpload=disabled` setzen. Oder dem Benutzer fehlt die Richtlinie `ezjscore/call`.

**"Der Bucket hat nicht geantwortet."** Es wurde nichts veröffentlicht, der Entwurf ist noch da. Gleich noch einmal veröffentlichen; die
Datei muss nicht erneut hochgeladen werden.

**Etwas geht nicht mit einem anderen Dienst als Amazon S3.** `./console exp:matrix:check` ausführen und den Dienst unter
[Welche Dienste funktionieren](compatibility.md) nachsehen. Bei einer Meldung zur Signatur erwartet der Dienst eine andere `Region` oder einen
anderen `PathStyle`.

**"Exponential Matrix is not set up here."** Ein Befehl lief dort, wo kein Bucket eingetragen ist, etwa weil die Erweiterung mit den Paketen
von Exponential kam und niemand sie verwendet. Es ist nichts kaputt. Wer sie verwenden will, folgt [INSTALL.de.md](../../INSTALL.de.md).

**Die Dateiverwaltung bietet keine Änderungen an.** Sie nennt den Grund: Schreibsperre, oder die Erweiterung ezformtoken ist nicht aktiv.

**Die Browser-Konsole zeigt 404 für directupload/presign.** Exponential fragt dort, ob direkte Uploads in den eigenen Speicher der
Website eingeschaltet sind (`file.ini`, `PresignedUploads`). Sie sind aus, und die Datei geht über den Server. Das ist normal.
