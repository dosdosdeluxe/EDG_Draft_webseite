# Checkliste: Sicherheit und Servertest (EGD Webseite)

Stand 2026-12-02. Das sind Aufgaben für dich. Claude hat die Dateien nicht geöffnet und keine Zugangsdaten gelesen.
Reihenfolge: erst Sicherheit (A), dann Servertest (B). Neue Passwörter nie in einen Chat schreiben, nicht einmal zum „Prüfen“.

## A. Sicherheit (seit 27.11. offen)

### A1. Screenshot mit Zugangsdaten löschen
- **Kandidaten** (Datum passt zur Notiz vom 27.11., nicht geöffnet, nicht bestätigt): `~/Desktop/Bildschirmfoto 2026-11-27 um 12.03.58.png` und `um 14.19.44.png`. Auch andere Bildschirmfotos der letzten Tage prüfen (Desktop, Downloads).
- **Wo es überall liegen kann:**
  1. Desktop und Papierkorb. Der Desktop wird per iCloud synchronisiert. Löschen dort entfernt es auch aus iCloud, und iCloud hält gelöschte Dateien noch 30 Tage in „Zuletzt gelöscht“.
  2. **In der Sicherung** `~/Sicherungen/2026-12-01-vor-aufraeumen/Desktop/`. Sag Bescheid, dann lösche ich dieselben Dateien dort nach deiner Bestätigung.
  3. In Claude-Chats (24.11. und 27.11.). Dort lässt sich nichts nachträglich löschen. Deshalb A2.
- Erst A2 (Passwort ändern), dann löschen: Ein geändertes Passwort macht den Screenshot wertlos, löschen allein nicht.

### A2. FTP-Passwort bei Alfahosting ändern
1. Im Kundencenter von Alfahosting das FTP-Passwort für den Zugang der Dev-Seite ändern.
2. Danach **überall dort aktualisieren, wo das alte steht**: `~/.matchplay-dev-zugang.txt` (lokal, nur du), FileZilla (gespeicherte Zugangsdaten), später die GitHub-Secrets für `deploy.yml` (noch nicht angelegt).
3. Die Dev-Seite hat zusätzlich einen Basic-Auth-Schutz (`.htpasswd` nur auf dem Server). Wenn dessen Passwort ebenfalls in den Chats stand, auch das neu setzen.

### A3. Startpasswörter des Matchplay-Tools bei IONOS ändern
- Die alte Version des Winter-Matchplay-Tools liegt unter `~/Downloads/Eaglesmatchplay/api.php` und enthält die Startpasswörter im Klartext (15 passende Zeilen, Werte nicht gelesen). Dieselben liegen live auf hammaecker.de/Eaglesmatchplay.
- Schritte: im Tool (Editor) oder direkt in der Datei auf dem Server jedem Nutzer ein neues Passwort geben, danach die Klartext-Datei in `Downloads` löschen. Das Repository enthält nur Platzhalter (`BITTE-AENDERN`).
- Hinweis: Die Datei liegt auch in der Sicherung. Sag Bescheid, dann entfernen wir sie dort ebenfalls.

## B. Servertest `probe.php` auf dev26

Ziel: wissen, ob Alfahosting mitspielt, **bevor** wir noch mehr bauen. Der Test liest nur Servereinstellungen, zeigt keine Zugangsdaten und schreibt nichts.

1. **Hochladen:** `~/Claude/Projects/EGD Webseite/app/tools/probe.php` per FTP in ein beliebiges Verzeichnis der Dev-Seite (`/html/dev26`), zum Beispiel direkt in den Hauptordner. Die Datei gehört nie in ein Paket und liegt deshalb nicht in `ausgabe/`.
2. **Einmal aufrufen:** im Browser `https://<deine Dev-Adresse>/probe.php`. Die Basic-Auth-Abfrage der Dev-Seite kommt zuerst. Eine Textseite mit etwa 35 Zeilen erscheint.
3. **Ausgabe kopieren und hier einfügen.** Sie enthält keine Passwörter.
4. **Datei sofort vom Server löschen.**
5. Danach schaue ich die Ausgabe durch.

**Worauf es ankommt:**
| Zeile | Warum |
|---|---|
| `PHP` (Version) | Die App läuft mit 8.0 und höher. Darunter nicht |
| `pdo_sqlite`, `mbstring`, `openssl` | ohne sie startet die App nicht |
| `GD`, `JPEG`, `PNG`, `EXIF` | ohne sie gibt es keine Fotos in Beiträgen und keine Avatar-Fotos |
| `Upload bis 5 MB möglich`, `15 MB` | Foto-Upload, Grenze der Beiträge |
| `mail()` | Einladungen, Passwort vergessen, Erinnerungen, Matchplay-Mails |
| `fastcgi_finish_request` | Mails nach der Antwort versenden |
| `memory_limit` | große Fotos |
| `open_basedir` | wo die App Dateien ablegen darf |

- **Eine Zeile ist inzwischen überflüssig:** `HTTPS nach außen` prüft die Verbindung zu `api.anthropic.com`. Die KI-Korrektur gibt es nicht mehr. Die Zeile ist harmlos, ich entferne sie bei Gelegenheit.
- **Was der Test nicht klärt:** ob Alfahosting einen Cron-Job anbietet. Das steht im Kundencenter unter Cronjobs oder im Support. Es hilft der automatischen Freigabe der Matchplay-Ergebnisse (siehe Plan Schritt 8).
- **Was der Test nicht klärt:** ob Mails tatsächlich ankommen. Dafür bräuchte es eine Probemail an eine Adresse von dir. Sag Bescheid, dann ergänze ich eine zweite Zeile, die eine Mail an eine von dir genannte Adresse schickt.
