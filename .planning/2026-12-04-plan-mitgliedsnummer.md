# Plan: Mitgliedsnummer (Vereinsnummer)

Freigegeben 2026-12-04 („ja bitte ein bauen“). Standardentscheidungen, die ich getroffen habe und die du ändern kannst:
- Optional, Text, 1 bis 20 Zeichen aus Buchstaben, Ziffern, Punkt, Bindestrich, Schrägstrich.
- Eindeutig, wenn gesetzt (Datenbank und Prüfung in der App).
- Nur Vorstand und Admin (`members.manage`) pflegen sie.
- Import über Spalte „Mitgliedsnummer“ (Vorlage). Bei Doppelten in der Vorschau: Zeile „fehler“.
- Im Export der Stammdaten. Die bisherige Bezeichnung „Mitgliedsnummer“ für die interne ID wird zu „Interne Nummer“.

Schritte (rot zuerst):
1. Tests: `app/tests/memberNumberTest.php` (Speichern, Format, Eindeutigkeit, Import-Vorschau, Export, Rechte).
2. Migration `011.sql`: `members.member_no TEXT` mit UNIQUE, `import_rows.member_no TEXT`.
3. `MemberRepo` (create, update, find), `MemberPages::save`, Vorlage `member.php`.
4. `MemberImport` (Spalte + Prüfung), `ImportBatches` (Feld), `ImportBatches::apply` (übernehmen).
5. `DataExport` (Spalte, Bezeichnung). Schema-Test prüft Vollständigkeit.
6. Browser-Test in `anmeldung.test.mjs` und Sichtprüfung. Projekt-`CLAUDE.md`.
