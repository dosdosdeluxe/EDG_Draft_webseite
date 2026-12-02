# Upload auf dev26: Schritte

Stand 2026-12-02. Das Entwurfspaket ist gebaut (`ausgabe/alfahosting-entwurf/`, 156 Dateien, 3,3 MB, dazu `alfahosting-entwurf.zip`). Claude lädt nichts hoch und hat keine Zugangsdaten. Alles auf dem Server machst du.
Die allgemeine Anleitung steht in `ausgabe/UPLOAD-ANLEITUNG.txt` (neu erzeugt). Diese Liste ist die konkrete Reihenfolge für das erste Mal.

## 0. Vorher (in dieser Reihenfolge)

1. **FTP-Passwort bei Alfahosting ändern** und überall dort eintragen, wo es gebraucht wird (FileZilla, `~/.matchplay-dev-zugang.txt`). Siehe `2026-12-02-checkliste-sicherheit-und-servertest.md`, A2.
2. **dev26 sichern:** den kompletten Inhalt von `/html/dev26` per FTP in einen neuen Ordner auf deinem Mac herunterladen (versteckte Dateien einschalten, sonst fehlen `.htaccess` und `.htpasswd`). Das ist dein Rückweg.
3. **`probe.php` zuerst:** Siehe Checkliste, Abschnitt B. Ausgabe an Claude, dann erst weiter.

## 1. Hochladen

Quelle: der **Inhalt** von `ausgabe/alfahosting-entwurf/` (nicht der Ordner selbst), Ziel `/html/dev26`. Verbindung „FTP über TLS“, versteckte Dateien anzeigen.

**Auslassen (nicht hochladen, nicht überschreiben):**
| Datei | Warum |
|---|---|
| `.htaccess` ganz oben im Paket (Wurzel) | Die auf dem Server enthält den Passwortschutz der Dev-Seite |
| `.htpasswd` | Liegt nur auf dem Server (steckt nicht im Paket) |
| `matchplay-winter/api.php` | Die auf dem Server trägt die echten Passwörter (im Paket nur Platzhalter) |
| `matchplay-winter/data.json` | Die auf dem Server trägt die echten Spieldaten (im Paket eine leere Vorlage) |

**Unbedingt mit hochladen:** `matchplay-winter/.htaccess`, `mitglieder/.htaccess` und `mitglieder/intern/.htaccess`. Ohne sie sind interne Dateien aus dem Netz lesbar.

## 2. Einmalig einrichten (Mitgliederbereich)

1. **Privaten Ordner anlegen**, außerhalb der Webordner, zum Beispiel `edg-privat/` neben `html/`. Geht das nicht: einen Ordner mit Zufallsnamen in `mitglieder/` anlegen, darin eine `.htaccess` mit dem einen Satz `Require all denied`.
2. **`config.php`** dorthin legen, nach dem Muster von `app/config.example.php`:
   - `environment` bleibt `prototype`.
   - `base_url`: die volle Adresse der `index.php`, zum Beispiel `https://<deine Domain>/dev26/mitglieder/index.php`. Links in Mails kommen nur von hier.
   - `secret`: mindestens 32 zufällige Zeichen. Erzeugen auf dem Mac mit `openssl rand -base64 48`, **nie in einen Chat einfügen**.
   - `db_path`: Voreinstellung genügt (Datei `.ht-edg.sqlite` im privaten Ordner).
   - `mail` → `mode`: **`mailbox`** für den ersten Test. Alle Mails landen im Testpostfach der App, nichts geht nach außen. Später `real`, dann geht Post ausschließlich an die eine Adresse in `real_only_to`.
   - `bootstrap_admin_email`: optional, eine zusätzliche Admin-Adresse, die beim ersten Start angelegt wird. Das ist deine Entscheidung.
3. **`mitglieder/private-path.php`** auf dem Server anlegen, eine Zeile mit dem **vollen Pfad** zum privaten Ordner: `<?php return '/voller/Pfad/zu/edg-privat';`. Fehlt sie, meldet die App „noch nicht eingerichtet“ (503).

## 3. Prüfen (nach der Dev-Anmeldung im Browser)

1. `.../dev26/mitglieder/index.php` zeigt die Anmeldeseite. Beim ersten Aufruf legt die App die Datenbank an und spielt alle 8 Migrationen ein. Dauert einen Moment.
2. Diese Adressen müssen **abgelehnt werden (403)**: `.../mitglieder/intern/src/Auth.php`, `.../mitglieder/intern/seed/mitglieder.json`, `.../mitglieder/private-path.php`. Liegt die Datenbank in `mitglieder/`, auch sie.
3. In einem **privaten Fenster ohne Dev-Anmeldung** muss die Passwortabfrage des Servers kommen, nicht die App.
4. Anmelden mit einem Testkonto (Mitglied `a.berger@example.org`): „Passwort vergessen?“, Link im Testpostfach öffnen, Passwort festlegen, anmelden. Danach Profil und Farbprofil wählen.
5. Foto-Upload bei einem Beitrag mit einem Foto aus `Downloads` (Fotos nur mit GD und EXIF, das zeigt `probe.php`).
6. Matchplay: als Spielführer `t.richter@example.org` eine Saison anlegen, Paarung eintragen, als Spieler melden, bestätigen, freigeben. Den öffentlichen Turnierbaum ohne Anmeldung ansehen (privates Fenster mit Dev-Anmeldung).

Bei **Fehler 500** nach dem Upload: die `.htaccess` enthält vielleicht Einstellungen, die der Server nicht erlaubt. Datei löschen, neu laden, und die Zeile aus dem Fehlerprotokoll im Kundenmenü an Claude geben.

## 4. Rückweg

- **Code:** den Download aus Schritt 0.2 wieder hochladen (dieselben vier Dateien auslassen), oder das alte Paket vom 30.11. aus `~/Sicherungen/2026-12-01-vor-aufraeumen/Claude/Projects/EGD Webseite/ausgabe/`.
- **Datenbank:** Die Migrationen gehen nur vorwärts. Läuft eine alte App-Version auf einer neuen Datenbank, passt das nicht. Auf dev26 liegen nur erfundene Daten: die Datei `.ht-edg.sqlite` im privaten Ordner löschen, die App legt sie beim nächsten Aufruf neu an. Willst du die Testdaten behalten, vorher die Datei kopieren.

## 5. Danach

- `probe.php` ist gelöscht? Auf dem Server nachsehen.
- Was nicht klappt oder anders aussieht, mit Seite und Meldung an Claude geben.
- Erst dann `main` pushen (siehe `2026-12-02-weg-nach-main.md`).
