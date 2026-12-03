# Umsetzungsplan: Archiv

Entwurf: `2026-12-03-design-archiv.md` (freigegeben 2026-12-03). Testgetrieben, ohne Subagenten.

1. Rote Tests: `app/tests/archiveTest.php`, Routen in `app/tests/accessTest.php`.
2. `app/migrations/010.sql` (Tabelle `archive_entries`, mit `version` und `form_token`; keine CHECK-Liste für
   die Kapitel, siehe Lehre aus 009).
3. `app/src/Archive.php` (Daten und Prüfung), `app/src/Pages/ArchivePages.php`, Vorlagen `archive.php`,
   `archive-edit.php`, `archive-delete.php`, Routen, Menü.
4. `app/src/Media.php`: Verarbeitung für Beiträge und Archiv gemeinsam; Sichtbarkeit, Bibliothek, Löschen und
   `detach` kennen das Archiv.
5. `app/src/DataExport.php`: Tabelle und Vorgänge.
6. `skripte/app-pages.mjs` (neue GET-Routen), Browser-Test, `npm run pruefen:app`, Bildschirmfotos.
7. Projekt-`CLAUDE.md`. Commit und dev26 erst nach Freigabe.
