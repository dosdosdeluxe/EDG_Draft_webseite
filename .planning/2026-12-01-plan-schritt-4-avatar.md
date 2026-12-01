# Avatar und Farbprofile: Umsetzungsplan (Schritt 4)

> **Für die Umsetzung:** superpowers:executing-plans, in einer Sitzung.

**Ziel:** Auf „Meine Daten“ wählt jedes Mitglied ein Farbprofil (Klassisch, Grautöne, Modern) und einen Avatar (eines von acht Motiven oder ein eigenes Foto).

**Design:** `.planning/2026-11-30-avatar-farbprofile-design.md`, freigegeben am 2026-12-01 („mach weiter mit Schritt 4“). Zweig `feat/avatar` auf `feat/verwaltung`.

## Globale Vorgaben

Wie in den Plänen zu Schritt 2 und 3. Dazu:

- Migration `004.sql`: `members.color_profile` (`klassisch`, `grau`, `modern`, Standard `klassisch`) und `member_avatars(member_id PRIMARY KEY, motif, image BLOB, updated_at)`, genau eines von Motiv oder Bild.
- Farben nur über CSS-Variablen in `src/styles/app.css`, ausgelöst durch `data-profil` am `<html>` der App. Die öffentlichen Seiten bleiben unverändert. Jedes Profil hat eine helle und eine dunkle Fassung; Meldungen und Status-Kennzeichen behalten ihre Farben; Avatare bleiben farbig.
- Motive als SVG im Code (keine Dateien), mit sichtbarem Namen.
- Foto: JPG oder PNG, höchstens 5 MB und 25 Megapixel, Typ und Maße vor dem Dekodieren aus dem Dateikopf; zusätzlich Abbruch, wenn der Speicher von PHP nicht reicht. Drehen nach EXIF, mittig quadratisch zuschneiden, 256 × 256, Transparenz weiß, neu als JPEG (Qualität 85). Das Original wird nicht gespeichert.
- Upload nur, wenn GD und EXIF vorhanden sind, sonst ist er ausgeblendet und die Route antwortet 404.
- Das Foto liefert `GET avatar` aus, nur das eigene, ohne Mitglieds-ID.
- `app/tools/probe.php` meldet zusätzlich GD, EXIF, Upload-Grenzen, Speichergrenze, cURL und ob eine HTTPS-Verbindung nach außen geht.

## Tasks

1. **Farbprofile:** Migration, `MemberRepo::setColorProfile`, Route `POST profile-colors`, `View::page` setzt `data-profil`, CSS für drei Profile hell und dunkel, Auswahl als Radiogruppe mit Farbpunkten und Text. Tests: Speichern, Ungültiges abgelehnt, Attribut auf allen App-Seiten des Mitglieds, anonym immer Klassisch, Export in Worten.
2. **Motive:** `Avatars`-Klasse mit den acht SVGs und Initialen, Routen `POST profile-avatar` (Motiv) und `POST profile-avatar-remove`, Anzeige auf „Meine Daten“ und „Mein Bereich“. Tests: Motiv wählen, unbekanntes Motiv 422, entfernen führt zu Initialen, nur das eigene Konto, Export.
3. **Foto:** `Avatars::photo(string $bytes): array`, Route `POST profile-photo` (multipart), `GET avatar`. Tests mit erzeugten Bildern: Drehung nach EXIF, Zuschnitt, keine Metadaten im Ergebnis, Transparenz weiß, falscher Typ, zu groß in Byte und Pixeln, nur eigenes Foto, ohne GD/EXIF kein Upload. `probe.php` ergänzen. Einmal mit einem echten Handyfoto lokal prüfen.
4. **Browser und Doku:** `app-pages.mjs` (alle drei Profile hell und dunkel, Auswahlseiten, Fehler), E2E (Profil wechseln, Motiv, Foto hochladen), Bildschirmfotos in 390 px, README, CLAUDE.md, Agentic OS.
