# Entwurf: Archiv mit Hall of Fame und Ehrenträgern (nur für Mitglieder)

Stand 2026-12-03. Status: wartet auf Freigabe, nichts gebaut.

## Ziel
Die alten Erfolge und Ehrungen des Vereins sammeln, nachträglich befüllbar durch die Redaktion, sichtbar
nur für angemeldete Mitglieder. Fotos und Namen kommen später (Upload oder Link auf ein Shared Drive).

## Varianten
- A) Öffentlich als statische Seite: klein, aber Namen im öffentlichen Repo (auch in der
  Versionsgeschichte), jeder Eintrag braucht eine Code-Änderung.
- **B) Im Mitgliederbereich mit Formular (gewählt):** Redaktion pflegt selbst, Inhalte nur auf dem Server.

## Was Mitglieder sehen
Neuer Menüpunkt „Archiv“, eine Seite mit zwei Kapiteln:

```
Archiv                                        [Eintrag hinzufügen]  (nur Redaktion)
Hall of Fame | Ehrenträger                    (Sprungmarken)

Hall of Fame
  2025
    Clubmeisterschaft: Clubmeister  Berger, A.    [Foto]  Fotos ansehen (externer Link)
  2024 ...

Ehrenträger
  2019  Ehrenmitglied: Neumann, R.
```

Neueste Jahre zuerst. Leere Kapitel zeigen „Noch keine Einträge“.

## Eingaben je Eintrag
| Feld | Hall of Fame | Ehrenträger |
|---|---|---|
| Jahr | Pflicht | Pflicht |
| Event (z. B. Clubmeisterschaft) | Pflicht | entfällt |
| Titel bzw. Ehrung (freier Text) | Pflicht | Pflicht |
| Name (freier Text, auch Ehemalige) | Pflicht | Pflicht |
| Link auf Shared Drive (nur https) | freiwillig | freiwillig |
| Ein Foto mit Bildbeschreibung und Einverständnis | freiwillig | freiwillig |

## Entscheidungen
- **Wer pflegt:** Redakteur und Admin (vorhandenes Recht `posts.publish`, kein neues Recht). Soll der
  Vorstand pflegen, gibt der Admin zusätzlich die Rolle Redakteur.
- **Fotos:** vorhandene Verarbeitung (verkleinern, EXIF und Ort entfernen, Vorschaubild, Grenze 5 MB auf
  dem Server, 40 pro Tag). Sichtbar nur angemeldet und nur mit Beschreibung und Einverständnis.
  Die Medienbibliothek zählt die Verwendung im Archiv mit und löscht ein verwendetes Foto nicht.
- **Link:** nur verlinken, nichts einbetten. Kein Verweis-Ursprung (Referrer) geht an den Anbieter.
- **Löschen:** mit Rückfrage. **Gleichzeitiges Bearbeiten:** Versionsprüfung wie bei Turnieren.
- **Datenbank:** Migration `010.sql`, Tabelle `archive_entries`. Datenexport: Einträge, die man selbst
  angelegt hat.
- Die öffentliche Hall of Fame auf „Ergebnisse“ (Platzhalter) bleibt vorerst unverändert.

## Nicht enthalten
- CSV-Import alter Siegerlisten (nachrüstbar, sobald ihr eine Liste habt).
- Mehrere Fotos je Eintrag, eigene Alben ohne Namen.

## Grenzen und Risiken
- Namen sind freier Text und keinem Konto zugeordnet: „Meine Daten herunterladen“ findet sie nicht.
  Eine Auskunft nach DSGVO braucht dafür eine Suche von Hand.
- Einwilligungen für alte Fotos, auch von Ehemaligen, muss der Verein klären. Bei Drive-Links kann die
  App das nicht prüfen.
- Shared Drive: Freigabe nicht auf „jeder mit dem Link“, Konto des Vereins statt Privatkonto, Anbieter
  in die Datenschutzerklärung.

## Umfang
Migration, eine Datenklasse, eine Seitenklasse, drei Vorlagen, Routen, Menü, Anpassung in `Media` und
`DataExport`. Tests: PHP (Rechte, Eingaben, Foto-Sichtbarkeit, Export) auf 8.5 und 8.0, Browser-Test,
Barrierefreiheit und Breite (neue GET-Routen in `skripte/app-pages.mjs`).
