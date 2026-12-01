# Website Eagle Golfers Dribbdebach e.V.

Phase 1 des Relaunch: die vollständige öffentliche Website, noch ohne
Mitgliederbereich.

---

## Was Sie ändern wollen, und wo

Fast alle Inhalte stehen in vier Dateien unter `src/data/`. Diese Dateien
lassen sich direkt auf github.com im Browser bearbeiten — Sie brauchen
dafür kein Programm auf dem Rechner.

| Was | Datei |
|---|---|
| Vereinsname, Zahlen auf der Startseite, **Impressumsdaten** | `src/data/verein.json` |
| Turniere und Veranstaltungen | `src/data/termine.json` |
| Eagle Tour, Holy Mountain, Hall of Fame | `src/data/ergebnisse.json` |
| Beschreibung der Wettbewerbe | `src/data/wettbewerbe.json` |
| Checklisten für Turniere, Fristen und Ablauf der Mitgliederversammlung | `src/data/organisatorisches.json` |
| Reihenfolge der Menüpunkte | `src/data/navigation.js` |

Längere Texte wie Vereinsgeschichte oder Datenschutzerklärung stehen in den
Seiten selbst unter `src/pages/`.

Vorlagen zum Herunterladen (Ausschreibung, Protokoll, Satzung) werden in
`public/unterlagen/` abgelegt und in `src/data/organisatorisches.json`
eingetragen. Die Datei `public/unterlagen/LIESMICH.txt` erklärt das Schritt
für Schritt. **In diesen Ordner gehört nichts, was Mitgliedernamen enthält** —
er ist öffentlich erreichbar.

### Beim Bearbeiten der JSON-Dateien beachten

Jeder Eintrag steht in geschweiften Klammern, die Angaben sind durch Kommas
getrennt. **Nach dem letzten Eintrag steht kein Komma.** Ein vergessenes oder
zu viel gesetztes Komma bricht den Build ab — die Website bleibt dann auf dem
letzten funktionierenden Stand stehen, es geht also nichts verloren.

Datumsangaben immer im Format `JJJJ-MM-TT`, also `2026-10-11` für den
11. Oktober 2026.

---

## Vor dem Start unbedingt erledigen

- [ ] **Impressum ausfüllen.** In `src/data/verein.json` alle Platzhalter in
      eckigen Klammern ersetzen. Fehlende Angaben können abgemahnt werden.
- [ ] **Datenschutzerklärung prüfen lassen.** Der Entwurf beschreibt den
      technischen Stand zutreffend, ist aber keine Rechtsberatung.
- [ ] Echte Termine eintragen
- [ ] Echte Punktestände aus dem PC-Caddie-Export eintragen
- [ ] Vorstandsmitglieder auf der Club-Seite ergänzen
- [ ] Fotos übertragen — nur solche, für die eine Einwilligung vorliegt
- [ ] Weiterleitungen der alten Joomla-Adressen einrichten

---

## Matchplay

Die Seite `/matchplay/` zeigt den Turnierbaum öffentlich. Die Paarungen und
Ergebnisse stehen in `src/data/matchplay.json`.

Ergebnisse werden im Matchplay-Format notiert: `5&4` heißt fünf Löcher vorn
bei vier verbleibenden Löchern, `1 auf` heißt, die Partie ging über alle
18 Löcher und wurde mit einem Loch Vorsprung gewonnen.

Der Status steuert die Anzeige: `gespielt` zeigt das Ergebnis, `offen` zeigt
"Termin offen", `wartet_freigabe` zeigt, dass der Spielführer noch nicht
bestätigt hat. Der letzte Status ist bewusst öffentlich sichtbar, damit
niemand rätselt, warum ein gespieltes Match noch nicht im Baum steht.

---

## Vorschau der kommenden Phasen

Unter `/vorschau/` liegen Layout-Entwürfe für Phase 2 bis 5: Anmeldung,
Mitgliederprofil mit Handicap-Verlauf, Beitrags-Editor, KI-Textkorrektur,
Benachrichtigungen und die Verwaltungsansicht.

**Diese Seiten funktionieren nicht.** Sie zeigen nur, wie es aussehen soll,
damit der Vorstand entscheiden kann, bevor programmiert wird. Jede trägt
oben ein braunes Band, das darauf hinweist — sonst hält jemand die
Anmeldemaske für echt und tippt ein Passwort ein.

Der Zugang steht nur in der Fußzeile, nicht in der Hauptnavigation.
**Vor dem echten Start entfernen:** den Eintrag `vorschau` aus
`src/data/navigation.js` und den Ordner `src/pages/vorschau/`.

---

## Mitglieder-Prototyp

Unter `app/` liegt ein Prototyp mit **erfundenen Daten**: Anmeldung mit E-Mail-Adresse
und Passwort (Vorstand und Admin zusätzlich mit Code per Mail), Einladung,
„Passwort vergessen?“, Verwaltung mit mehreren Rollen je Mitglied, Import der
Mitgliederliste als CSV, Rundmail mit Abmeldelink, Avatar (Motiv oder eigenes Foto) und drei
Farbprofile für den Mitgliederbereich, Turniere (Anmeldung mit Warteliste, Einladung,
Erinnerung, Starter-CSV, Veranstalter), Beiträge mit Fotos samt Freigabe, „Aktuelles“
und Medienbibliothek, Testpostfach, Mitgliederprofil mit Einwilligungen und Datenexport sowie
Mitgliederverwaltung. Er ist in PHP mit SQLite
geschrieben, kommt ohne JavaScript aus und gehört nur in den passwortgeschützten
Dev-Bereich. Für den Echtbetrieb ist er nicht gedacht. Stand und Grenzen stehen in
`.planning/PLAN-PHASE2.md`.

```bash
npm run app        # http://127.0.0.1:8081/mitglieder/index.php
npm run app:test
npm run app:e2e
npm run pruefen:app
```

Testkonten: `h.wagner@example.org` (Admin), `k.petersen@example.org` (Vorstand),
`a.berger@example.org` (Mitglied), `m.schulz@example.org` (Redakteur). Sie haben kein Passwort: Auf der Anmeldeseite
„Passwort vergessen?“ wählen, den Link im Testpostfach öffnen und ein Passwort
festlegen. Die E-Mails landen im Testpostfach der App.
Zurücksetzen: Ordner `var/` löschen.

„Aktuelles“ (`?r=news`) braucht keine Anmeldung, liegt aber wie die ganze App nur im
Entwurfspaket hinter dem Dev-Passwort. Die statische Website verlinkt es deshalb nicht.
Beiträge lassen sich offline nehmen, aber noch nicht löschen. „Foto löschen“ im Beitrag
entfernt auch die Dateien. Je Mitglied sind 40 Foto-Uploads am Tag möglich.

Ist kein PHP installiert, genügt PHP WebAssembly in einem Ordner außerhalb des
Projekts (rund 480 MB):

```bash
mkdir -p ~/.php-wasm && cd ~/.php-wasm && npm install --ignore-scripts @php-wasm/cli@3.1.66
export PHP_WASM_DIR=~/.php-wasm
```

---

## Veröffentlichen

Es gibt zwei Wege, die sich nicht in die Quere kommen.

### Testversion auf GitHub Pages

Zum Herumklicken und Herzeigen, ohne die echte Domain anzufassen.

1. Im Repository: *Settings → Pages*
2. Bei **Source** `GitHub Actions` auswählen (nicht „Deploy from a branch")
3. Fertig. Nach dem nächsten Push steht die Adresse unter *Settings → Pages*

Die Adresse lautet `https://<benutzername>.github.io/<repository-name>/`.
Dass die Seite dort in einem Unterordner liegt, ist berücksichtigt — der
Workflow setzt den Pfad automatisch.

Ist das Repository öffentlich, ist auch die Testseite öffentlich. Solange
dort nur Platzhalterdaten stehen, ist das unproblematisch. **Echte
Mitgliederdaten gehören nicht dorthin.**

### Echtbetrieb auf Alfahosting

Der Arbeitsablauf läuft nur von Hand (*Actions → Run workflow*). GitHub baut die
Seite und lädt sie per FTP mit TLS hoch.
Das dauert ungefähr zwei Minuten.

Einmalig einzurichten sind vier Zugangsdaten im Repository unter
*Settings → Secrets and variables → Actions*. Welche das sind, steht als
Kommentar am Ende von `.github/workflows/deploy.yml`.

### Interne Links

Interne Adressen immer über die Hilfsfunktion schreiben, nie direkt:

```astro
---
import { pfad } from '../utils/url.js';
---
<a href={pfad('/termine/')}>Termine</a>   <!-- richtig -->
<a href="/termine/">Termine</a>           <!-- falsch, bricht auf GitHub Pages -->
```

### Örtlich ausprobieren

```bash
npm install     # nur beim ersten Mal
npm run dev     # startet unter http://localhost:4321
npm run build   # erzeugt den Ordner dist/
```

---

## Wie die Seite gebaut ist

Astro erzeugt beim Bauen fertige HTML-Dateien. Auf dem Webserver läuft
**kein Node.js und für die öffentlichen Seiten keine Datenbank** — er liefert nur Dateien aus. Genau
deshalb passt die Seite auf das bestehende Alfahosting-Paket.

Die Ausgabe enthält **kein einziges Byte JavaScript**. Das Aufklappen der
Fragen auf der Seite *Spielbetrieb* nutzt die eingebauten HTML-Elemente
`details` und `summary`. Die Navigation besteht aus gewöhnlichen Links. Die
Seite funktioniert damit auch bei abgeschaltetem JavaScript vollständig.

### Barrierefreiheit

Die Seite ist auf WCAG 2.1 AA ausgelegt:

- 18 px Grundschrift, keine Textgröße unter 16 px
- Alle Farbkombinationen geprüft, die Werte stehen als Kommentar in
  `src/styles/design-system.css`
- Bedienelemente mindestens 48 × 48 Pixel
- Sichtbare Fokusrahmen — **diese Regeln nicht entfernen**
- Sprunglink zum Hauptinhalt
- Farbe trägt nie allein die Bedeutung; Status hat immer Zeichen und Text
- Bewegung wird abgeschaltet, wenn das Betriebssystem das vorgibt

Wer Farben ändert, muss den Kontrast neu prüfen, zum Beispiel auf
[webaim.org/resources/contrastchecker](https://webaim.org/resources/contrastchecker/).
Das helle Gold `#d4a820` erreicht auf Weiß nur 2,23:1 und darf deshalb
**niemals als Textfarbe auf hellem Grund** verwendet werden. Dafür gibt es
`--gold-text`.

### Datenschutz

Die Schriftart wird mitgeliefert und **nicht von Google geladen**. Beim
Seitenaufruf entsteht damit keine Verbindung zu einem Drittanbieter. Auf den
öffentlichen Seiten gibt es keine Cookies, kein Tracking und kein Einwilligungsbanner — weil nichts da
ist, wofür eingewilligt werden müsste.

---

## Abweichung vom Pflichtenheft

Das Pflichtenheft nennt Tailwind CSS. Umgesetzt ist stattdessen gewöhnliches
CSS mit benannten Farbwerten. Grund: Bei Tailwind stehen Dutzende
Hilfsklassen im Markup, was das Bearbeiten für Vereinsmitglieder ohne
Programmierkenntnisse deutlich erschwert. Der Nutzen — schnelleres Gestalten
durch Entwickler — wiegt das bei acht Seiten nicht auf.

---

## Aufbau der Dateien

```
src/
├── data/         Inhalte — hier wird gepflegt
├── pages/        je eine Datei pro Seite
├── layouts/      gemeinsamer Rahmen aller Seiten
├── components/   wiederverwendete Bausteine
├── styles/       Design-System mit allen Farben und Größen
└── utils/        Hilfsfunktionen, z.B. Datumsformat
public/           Dateien, die unverändert ausgeliefert werden
```
