# Dateien aus dem Inhalt heraus umbenennen

[English](../rename.md)

Pfad im Inhalt ändern und veröffentlichen. Das Workflow-Ereignis, der Cronjob oder `exp:matrix:rename` kopiert die Datei dann auf den
neuen Pfad und prüft die Kopie.

- Beide Pfade müssen dort liegen, wo `WriteAccess` das Schreiben erlaubt. Sonst wird trotzdem veröffentlicht, der Inhalt zeigt wieder
  auf die alte Datei, und das Formular sagt es vorher.
- Liegt am neuen Pfad schon eine Datei, wird sie verwendet und nicht überschrieben. Ein Redakteur ohne `expmatrix/read` kann das nur
  mit einer Datei, die es beim Speichern schon gab; sonst behält der Inhalt die alte Datei.
- Ist der alte Pfad markiert (niemand hat ihn geprüft, siehe [Sicherheit](security.md)), wird nichts kopiert, und der neue Pfad bleibt
  markiert.
- Der neue Name braucht eine erlaubte Endung. Rechte (ACL) der alten Datei werden nicht kopiert.
- Die alte Datei bleibt. Mit `DeleteAfterRename=enabled` wird sie gelöscht, wenn diese Erweiterung sie abgelegt hat und keine Version
  eines Inhalts auf sie zeigt. Die Version vor dem Umbenennen tut das, praktisch bleibt sie also, bis alte Versionen weg sind.

Jedes Umbenennen steht als Zeile in `var/<site>/log/expmatrix.log`.
