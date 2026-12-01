# Design: Beiträge und Inhalte (Schritt 6)

Stand 2026-12-01. Status: Entwurf, wartet auf die Entscheidungen 1, 3, 8 und 9 in `.planning/2026-12-01-entscheidungen.md`.

## Ziel

Berechtigte schreiben Beiträge mit Fotos, zum Beispiel einen Turnierbericht. Nach der Freigabe erscheinen sie öffentlich unter „Aktuelles“. Vorlage sind die Attrappen „Beitrag schreiben“ und „Inhalte verwalten“.

**Nicht-Ziele:** Video-Uploads (Entscheidung 9), Kommentare, Kategorien und Schlagworte, automatisches Speichern beim Tippen (bräuchte JavaScript).

**Gescheitert wäre es, wenn** ein Foto mit erkennbaren Personen ohne deren Einwilligung öffentlich wird, Standortdaten aus Handyfotos im Netz landen oder jemand außerhalb seines Rechts veröffentlicht.

## Wer schreibt und wer gibt frei

- Schreiben: Redakteur, Admin, Turnierveranstalter im Zeitfenster seines Turniers (Schritt 5); Vorstand nur, wenn Entscheidung 3 es so will.
- Redakteur und Admin veröffentlichen direkt.
- Beiträge von Veranstaltern gehen zur Freigabe an Redakteur oder Admin. **Entscheidung 8:** Die Attrappe sah eine automatische Freigabe nach 48 Stunden vor. Empfehlung: keine automatische Freigabe, weil vorher jemand prüfen muss, ob alle Abgebildeten einverstanden sind. Stattdessen nach 48 Stunden eine Erinnerung an die Redakteure (ohne Cron, beim nächsten Aufruf der App).

## Ablauf ohne JavaScript

Titel, Text, bis zu 10 Fotos. Jedes Foto braucht eine Bildbeschreibung (Pflicht, für blinde Besucher) und den Haken „Alle erkennbaren Personen sind mit der Veröffentlichung einverstanden“. Knöpfe: „Als Entwurf speichern“, „Vorschau“, „Veröffentlichen“ beziehungsweise „Zur Freigabe senden“. Weil es kein automatisches Speichern gibt, steht ein Hinweis am Textfeld. In Schritt 7 kommt „Rechtschreibung prüfen lassen“ dazu.

## Bilder

- JPG und PNG, je Datei höchstens 15 MB. Der Server dreht nach der Ausrichtung, verkleinert (lange Kante 1600 px, Vorschau 400 px), entfernt alle Metadaten samt Standort und speichert neu. Das Original bleibt nicht.
- Braucht wie der Avatar die PHP-Erweiterungen GD und EXIF (Servertest).
- Öffentliche Bilder liegen in einem eigenen Ordner, in dem der Server keine Skripte ausführt und nur Bildtypen ausliefert.
- Medienbibliothek wie in der Attrappe: Liste mit Verwendung und Status der Bildbeschreibung, Löschen nur, wenn ein Bild nirgends mehr verwendet wird, Anzeige des belegten Speichers.

## Öffentliche Anzeige (Entscheidung 1)

Die öffentlichen Seiten sind heute statisch (Astro, gebaut mit Node). Alfahosting hat kein Node. Zwei Wege:

| Weg | So funktioniert es | Abwägung |
|---|---|---|
| **A: PHP-Seiten im Rahmen der Website (Empfehlung)** | „Aktuelles“ und die Beitragsseiten rendert die PHP-App im selben Rahmen wie den Mitgliederbereich (gleiches Aussehen, kein JavaScript) | Sofort sichtbar, keine Verbindung zu GitHub nötig. Die öffentliche Seite bekommt dafür PHP-Teile, die nur lesen. Der Turnierbaum (Schritt 8) läuft genauso |
| B: Neuaufbau über GitHub Actions | Die App stellt die Beiträge als Daten bereit, GitHub baut die Seite neu und lädt sie hoch | Alles bleibt statisch und durchläuft die Prüfungen. Dafür 2 bis 5 Minuten Verzögerung, ein GitHub-Schlüssel auf dem Server oder ein Zeitplan, und der Upload mit `--delete` läuft oft |

## Daten

Migration mit der nächsten freien Nummer: `posts` (Autor, optional Turnier, Titel, Text, Status Entwurf, wartet, veröffentlicht oder abgelehnt, Zeitpunkte, Freigabe durch), `media` (hochgeladen von, Datei, Maße, Bildbeschreibung, Einwilligung bestätigt, Zeitpunkt), `post_media` (Reihenfolge). Im Datenexport stehen die eigenen Beiträge und Bilder des Mitglieds.

## Prüfen

Rechte samt Zeitfenster, Freigabeablauf, Upload mit echten Handyfotos (hochkant, mit Standort) lokal: Ausrichtung stimmt, Standort ist weg. axe hell und dunkel, 320 px, kein `<script>`.

## Vorher zu klären: „nur von oben ändern“ (aus der Prüfung von Schritt 3)

Adresse und Status eines anderen darf heute ändern, wer im Rang höher steht (Vorstand über Redakteur). Sobald Redakteure in diesem Schritt eigene Rechte bekommen, die der Vorstand nicht hat, könnte ein Vorstand die Adresse eines Redakteurs auf seine eigene ändern, ein Passwort setzen und so Beiträge schreiben. Vorschlag: Die Identität einer Person darf nur ändern, wer Admin ist oder alle Rechte dieser Person selbst hat und noch mehr. Die Prüfung rechnet das aus der Rechtetabelle, statt aus dem Rang.

## Risiken

- Fotos von Personen sind das größte Datenschutzrisiko der Website. Der Haken ersetzt keine echte Einwilligung, er erinnert nur daran.
- Speicherplatz des Tarifs (Attrappe: Speicheranzeige) ist ungeprüft.
