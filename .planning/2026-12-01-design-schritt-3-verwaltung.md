# Design: Verwaltung, Rollen und Mitglieder-Import (Schritt 3)

Stand 2026-12-01. Status: freigegeben am 2026-12-01 („alles wie empfohlen“: mehrere Rollen ja, Vorstand schreibt keine Beiträge, Nachricht an Mitglieder in diesem Schritt).

## Ziel

Ein Bereich „Verwaltung“ in der App bündelt alles, was nicht jedes Mitglied darf. Die Attrappen „Verwaltung“, „Mitgliederverwaltung“, „Turnier zusammenstellen“, „Inhalte verwalten“ und „Ergebnisse freigeben“ werden Schritt für Schritt zu echten Seiten darin (Schritte 3, 5, 6 und 8). Dieser Schritt baut den Rahmen, die neue Rechteverteilung, den Import der Mitgliederliste und streicht die Scorekarte.

**Nicht-Ziele:** Turniere, Beiträge und Ergebnisse selbst (eigene Schritte), Löschen von Mitgliedern (braucht vorher das Löschkonzept), Push-Mitteilungen, Import echter Daten.

**Gescheitert wäre es, wenn** jemand durch die neue Rechteverteilung mehr darf als vorgesehen, der Import vorhandene Daten still überschreibt oder echte Adressen in den Prototyp gelangen.

## Verwaltung

- Eine Startseite der Verwaltung mit Kacheln nur für das, was die Rolle darf: Mitglieder, Mitglieder importieren, Nachricht an Mitglieder, später Turniere, Inhalte und Ergebnisse. Darüber „Was wartet“ mit Zahlen (offene Freigaben, ab Schritt 6 und 8).
- In der Navigation erscheint „Verwaltung“, sobald jemand mindestens ein Verwaltungsrecht hat.

## Rechte (Vorschlag)

| Recht | Mitglied | Redakteur | Spielführer | Vorstand | Admin |
|---|---|---|---|---|---|
| Beiträge schreiben | – | ja | – | – (Entscheidung 3) | ja |
| Beiträge freigeben | – | ja | – | – | ja |
| Turniere anlegen und verwalten | – | – | ja | ja | ja |
| Ergebnisse freigeben | – | – | ja | ja | ja |
| Mitglieder sehen, ändern, exportieren, einladen | – | – | – | ja | ja |
| Mitglieder importieren | – | – | – | ja | ja |
| Nachricht an Mitglieder | – | – | – | ja | ja |
| Rollen vergeben | – | – | – | – | ja |

Dazu der **Turnierveranstalter**: keine Rolle, sondern eine Zuordnung zu einem Turnier (Schritt 5). Er darf Beiträge schreiben, aber nur vom 7. Tag vor bis zum 7. Tag nach seinem Turnier. Die Prüfung rechnet bei jedem Aufruf neu, deshalb erlischt das Recht ohne Cron von selbst.

**Mehrere Rollen je Mitglied (Entscheidung 2):** Heute hat jedes Mitglied genau eine Rolle. In kleinen Vereinen trägt aber oft eine Person mehrere Hüte, etwa Vorstand und Redakteur. Empfehlung: Rollen als Menge (Ankreuzfelder beim Admin). Folgen: eigene Tabelle für Rollen, der Rang für „Adresse und Status nur von oben ändern“ ist die höchste Rolle, die Zugriffstests laufen auch für Kombinationen. Ohne Mehrfachrollen müsste man die Rechte einer Rolle erweitern, wenn eine Person zwei Aufgaben hat.

## Mitglieder-Import

- **Wer:** Vorstand und Admin.
- **Datei:** CSV aus Excel. Semikolon oder Komma wird erkannt, die Kopfzeile ist Pflicht. Spalten wie in der Beispieltabelle (`material/EDG-Beispieldaten-Mitglieder-Rollen.xlsx`): Vorname, Nachname, E-Mail (Pflicht); Telefon, Eintrittsjahr oder Eintrittsdatum, Status, Handicap (freiwillig). Rollen und IDs werden nicht übernommen, Rollen vergibt nur der Admin in der App.
- **Ablauf ohne JavaScript:** Datei hochladen. Die Vorschau zeigt jede Zeile als „neu“, „schon vorhanden“ (gleiche Adresse, bleibt unverändert, Abweichungen werden angezeigt) oder „Fehler“ mit Grund und Zeilennummer. Knopf „`N` Mitglieder anlegen“. Danach der Link „Jetzt einladen“ (Schritt 2).
- **Zwischenspeicher:** Zwischen Vorschau und Anlegen liegen die geprüften Zeilen höchstens eine Stunde in der Datenbank und werden danach gelöscht. Die Datei selbst wird nicht gespeichert.
- **Grenzen:** höchstens 1 MB und 2000 Zeilen. Status leer heißt `aktiv`. Nur ein Jahr als Eintritt heißt 1. Januar. Das Handicap wird erster Eintrag im Vorgabenverlauf mit dem Anlass „Import“.
- **Excel-Fallen:** UTF-8 mit und ohne BOM; eine Datei in Windows-1252 (Excel „CSV (Trennzeichen-getrennt)“) wird erkannt und umgewandelt; Kommas im Handicap.
- **Prototyp:** Adressen, die nicht auf `@example.org` enden, werden wie überall abgelehnt.
- **Protokoll:** „Import: `N` angelegt“, ohne die Zeilen.

## Nachricht an Mitglieder (Entscheidung 4)

- Vorstand und Admin schreiben Betreff und Text. Empfänger: alle aktiven Mitglieder mit Rundmail-Einwilligung, wahlweise auch ruhende. Eine Vorschau nennt die Zahl der Empfänger, dann wird verschickt, im Prototyp ins Testpostfach.
- Jede Mail endet mit einem Abmeldelink, der ohne Anmeldung funktioniert (signiert, das Öffnen zeigt eine Bestätigungsseite, erst das Absenden trägt den Widerruf ein). So steht es auch in der Attrappe „Benachrichtigungen“.

## Scorekarte streichen

`src/pages/vorschau/matchplay-erfassen.astro` entfällt samt Karte in `vorschau/index.astro`. Verweise auf das Foto der Scorekarte in `vorschau/matchplay-freigabe.astro` werden ersetzt. Die Phasen in der Vorschau-Übersicht folgen dem neuen Fahrplan.

## Daten

Migration mit der nächsten freien Nummer: Rollen als eigene Tabelle (falls Entscheidung 2 ja), zwei Tabellen für den Import-Zwischenspeicher. Der Datenexport schließt den Zwischenspeicher mit Grund aus (gehört nicht zum exportierenden Mitglied, nach einer Stunde gelöscht).

## Prüfen

Zugriffstabelle für alle neuen Routen und, bei Mehrfachrollen, für Kombinationen. Import mit CSV-Dateien aus der Beispieltabelle (UTF-8 und Windows-1252) und mit einer echten Excel-Datei von dir, lokal. axe hell und dunkel, 320 px, kein `<script>`.

## Risiken

- Mehrfachrollen ändern die zentrale Rechteprüfung. Sie bleibt an einer Stelle und ist gut testbar, aber jede bestehende Prüfung auf `role` muss mit.
- Ein Import echter Adressen ist erst nach den Punkten zum Echtbetrieb erlaubt (SMTP, Backups, Löschfristen, AV-Vertrag, Datenschutztext).
