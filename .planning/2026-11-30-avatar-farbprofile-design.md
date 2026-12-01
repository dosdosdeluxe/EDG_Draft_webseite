# Design: Avatar und Farbprofile im Mitgliederprofil

Stand 2026-11-30. Status: Entwurf, wartet auf Freigabe (Entscheidung 5 in `2026-12-01-entscheidungen.md`). Kommt als Schritt 4 nach der Passwort-Anmeldung.

## Ziel

Jedes Mitglied gestaltet die Seite nach persönlichem Geschmack: mit eigenem Avatar und einem von drei Farbprofilen. Beides wird auf der bestehenden Seite „Meine Daten“ im PHP-Prototyp eingestellt.

**Nicht-Ziele:** Farbwahl auf den öffentlichen Seiten, wählbarer Bildausschnitt, Live-Vorschau vor dem Speichern, Avatare anderer Mitglieder anzeigen (auch nicht in der Mitgliederverwaltung).

**Gescheitert wäre es, wenn** ein Konto an das Bild eines anderen kommt, Foto-Metadaten gespeichert bleiben oder ein Farbprofil unlesbar ist.

**Rahmen:** kein JavaScript, WCAG 2.1 AA, Bedienung ab 320 px, nur erfundene Daten, harte Regeln aus `CLAUDE.md`.

## Ansätze

| Foto-Upload | Abwägung | Ergebnis |
|---|---|---|
| A: Server schneidet zu, verkleinert, kodiert neu | Klein und ohne Metadaten, braucht die Erweiterung GD | **Gewählt** |
| B: Original speichern | Ohne GD möglich, aber GPS-Daten und ungeprüfte Inhalte bleiben | Verworfen |
| C: Erst nur Motive | Kein Risiko, aber keine eigenen Fotos | Verworfen |

Farbwahl nur im Mitgliederbereich (Vorschlag von Claude, nicht widersprochen). Für die ganze Website wären JavaScript oder PHP auf allen Seiten nötig.

## Avatar

- Acht Motive wie im freigegebenen Entwurf: Golfball, Fahne, Schläger, Golfcap, Fußball, Tor, Pfeife, Pokal. Eigene SVG-Dateien, keine Vereinslogos.
- Ohne Wahl erscheinen die Initialen.
- Auswahl über Radiobuttons mit Bild und Name. Die Wahl ist zusätzlich durch ein Zeichen erkennbar, nicht nur durch Farbe.
- Foto: JPG oder PNG, höchstens 5 MB und 25 Megapixel. Typ und Maße werden am Inhalt geprüft, vor dem Dekodieren.
- Der Server dreht das Bild nach der EXIF-Ausrichtung, schneidet mittig quadratisch zu und speichert 256 × 256 px als neues JPEG. Transparente Flächen werden weiß. Das Original wird nicht gespeichert.
- Hinweis am Upload: „Prototyp: nur Testbilder ohne Personen.“ Technisch erzwingen lässt sich das nicht.
- Es gibt immer nur einen Avatar. Ein neuer ersetzt den alten. „Avatar entfernen“ führt zu den Initialen zurück.
- Das Foto liefert eine eigene Route aus. Sie nimmt keine Mitglieds-ID an.
- Fehlt GD, wird nur der Upload ausgeblendet. Fehlt die EXIF-Erweiterung, ebenfalls, damit keine Fotos gedreht erscheinen.
- Lehnt der Server eine zu große Datei schon vorher ab, erscheint eine verständliche Fehlermeldung.

## Farbprofile

| Profil | Kopfzeile | Überschrift | Hauptknopf | Akzent | Fläche |
|---|---|---|---|---|---|
| Klassisch (Standard) | #122848 | #1a3a5c | #3a7c3f | #F5C518 | #f4f6f9 |
| Grautöne | #26292e | #2f343b | #454b54 | #d9dce1 | #f3f4f5 |
| Modern | #0b3b3c | #0f4c4d | #b8432a | #ff9e80 | #f5efe6 |

- Gilt für alle Seiten des Mitgliederbereichs samt Navigation und Fußzeile, sobald man angemeldet ist. Ohne Anmeldung gilt Klassisch.
- Umsetzung über CSS-Variablen und ein Attribut am Seitenrahmen. Fest eingetragene Farben, die stören, werden durch Variablen ersetzt. Die öffentlichen Seiten sehen unverändert aus.
- Jedes Profil bekommt eine dunkle Variante, weil die Seite dem Gerät folgt. Die dunklen Farben sind noch nicht entworfen. Claude legt sie fest und zeigt sie vor dem Abschluss.
- Meldungen und Status-Kennzeichen behalten ihre Farben. Avatare bleiben auch bei Grautöne farbig.
- Die Wahl wird im Konto gespeichert und gilt damit auf jedem Gerät.

## Daten

- Migration mit der nächsten freien Nummer (nach der Passwort-Migration `002.sql`): Farbprofil je Mitglied (Standard `klassisch`) und eine Tabelle für höchstens einen Avatar je Mitglied (Motiv oder Bilddaten). Beim Löschen des Mitglieds wird er mitgelöscht.
- Das Foto liegt in der Datenbank, also außerhalb der Webordner.
- Beides kommt in den Datenexport, das Foto eingebettet.

## Prüfen

- Zuerst Tests: neue Routen in `accessTest.php` und `skripte/app-pages.mjs`, nur eigene Daten, ungültige Werte, falsche Dateitypen, zu große Bilder, Metadaten entfernt, Ausrichtung, Export, Verhalten ohne GD.
- axe für alle drei Profile hell und dunkel, 320 px ohne Querscrollen, kein `<script>`.
- Upload einmal im echten Browser mit einem Testbild.
- `probe.php` prüft zusätzlich GD, EXIF und die Upload-Grenzen.

## Offen und Risiken

- Ob Alfahosting GD und EXIF hat, ist ungeprüft. Ob das lokale PHP WebAssembly beides hat, auch.
- Über das Testpostfach kommt jeder mit dem Dev-Passwort in jedes Testkonto und sieht dessen Avatar.
- Etappe 2 ist noch nicht committet. Das sollte vor dem Bauen passieren, damit sich beides nicht vermischt.

## Entscheidet beim Bauen Claude

Namen von Tabellen, Routen und Klassen, Aufteilung der Dateien, Reihenfolge der Abschnitte auf der Profilseite.
