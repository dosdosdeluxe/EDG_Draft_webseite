# Entscheidungen für die Umsetzung (Stand 2026-12-01)

**Beantwortet am 2026-12-01: „alles wie empfohlen“.** Wo keine Empfehlung stand, gilt: 5 offen bis zur Durchsicht des Avatar-Designs vor Schritt 4, 10 Opus 5.5 als Standard, Messung und Modell werden vor Schritt 7 noch einmal gefragt, 13 offen bis Schritt 3.

Antwort genügt in Kurzform, zum Beispiel „alles wie empfohlen“ oder „2 nein, 9 B“. Danach werden die Entwürfe zu Plänen und die Umsetzung beginnt mit Schritt 2.

## Fahrplan

| Schritt | Inhalt | Stand |
|---|---|---|
| 1 | Etappe 2 (Profil, Einwilligungen, Export) committen | erledigt, `a2bda43` |
| 2 | Anmeldung mit Passwort, Einladung, Zurücksetzen, Code für Vorstand und Admin | umgesetzt und geprüft (Zweig `feat/passwort-anmeldung`) |
| 3 | Verwaltung, Rollen, Mitglieder-Import, Nachricht an Mitglieder, Scorekarte streichen | umgesetzt (Zweig `feat/verwaltung`) |
| 4 | Avatar und Farbprofile | umgesetzt (Zweig `feat/avatar`) |
| 5 | Turniere mit Veranstalterrechten | umgesetzt (Zweig `feat/turniere`), Korrektur des Starterlisten-Tools folgt |
| 6 | Beiträge und Inhalte | Entwurf: `2026-12-01-design-schritt-6-beitraege.md` |
| 7 | Textkorrektur | entschieden 2026-12-01: nur die Rechtschreibprüfung des Browsers in den Textfeldern der Beiträge, keine KI (Zweig `feat/beitraege`). KI-Entwurf bleibt als spätere Option liegen |
| 8 | Matchplay-Ergebnisse melden und freigeben | Entwurf: `2026-12-01-design-schritt-8-ergebnisse.md` |

Nicht eingeplant, weil nicht genannt: Benachrichtigungen aufs Handy, automatische Matchplay-Auslosung (siehe 12), Wertungen der Eagle Tour, Termine in der Verwaltung pflegen.

## Fragen

1. **Wie kommen Beiträge und Turnierbaum auf die öffentliche Seite?**
   A: Die PHP-App rendert diese Seiten im Rahmen der Website, sofort sichtbar. **(Empfehlung)**
   B: GitHub baut die statische Seite nach jeder Freigabe neu, 2 bis 5 Minuten Verzögerung, GitHub-Schlüssel auf dem Server oder Zeitplan.
2. **Mehrere Rollen je Mitglied** (zum Beispiel Vorstand und Redakteur)? Ja **(Empfehlung)** / nein.
3. **Darf der Vorstand Beiträge schreiben?** Nein, wie von dir festgelegt; wer beides macht, bekommt mit 2 zusätzlich „Redakteur“ **(Empfehlung)** / ja.
4. **Nachricht an Mitglieder** (Rundmail mit Abmeldelink) schon in Schritt 3? Ja **(Empfehlung)** / später.
5. **Avatar und Farbprofile:** Design so freigeben? Ja / Änderungen.
6. **Turnierveranstalter:** nur Beiträge schreiben **(Empfehlung)** / auch Anmeldungen und Warteliste seines Turniers verwalten.
7. **Fehler im Starterlisten-Tool** als letzten Teil von Schritt 5 beheben? Ja **(Empfehlung)** / nein.
8. **Beiträge von Veranstaltern:** Freigabe durch Redakteur oder Admin ohne automatische Freigabe, nach 48 Stunden Erinnerung **(Empfehlung)** / automatische Freigabe nach 48 Stunden wie in der Attrappe.
9. **Videos:** A keine Uploads, nur ein Link **(Empfehlung)** / B selbst speichern und umwandeln / C unverändert ausliefern / D bei YouTube oder Vimeo einbetten.
10. **KI-Modell für die Textkorrektur:** Opus 5.5 (Anthropic-Standard, ca. 2,64 $ im Monat) / Sonnet 5.5 (ca. 1,32 $) / Haiku 5.5 (ca. 0,07 $), jeweils bei 60 Prüfungen. Dazu: Namen vor dem Senden maskieren, Vertrag mit Anthropic vor dem Echtbetrieb. Messung an 10 Beispieltexten vorab? Ja / nein.
11. **Matchplay:** automatische Freigabe nach 24 Stunden, wenn beide Spieler bestätigt haben? Ja **(Empfehlung, wie Attrappe)** / nein.
12. **Matchplay-Paarungen:** von Hand eintragen **(Empfehlung)** / automatische Auslosung (Attrappe „Matchplay-Auslosung“) mitbauen.
13. **Noch offen aus `PLAN-PHASE2.md`:** Passt die Rechte-Tabelle in Schritt 3? Dürfen Vorstands-Tester das dev26-Passwort bekommen (öffnet den ganzen Dev-Bereich und über das Testpostfach jedes Testkonto)?
14. **Umsetzung von Schritt 2:** in einer Sitzung durch Claude mit einer Prüfung am Ende **(Empfehlung)** / mit Subagenten je Task.

## Vor den Schritten 4, 6 und 7 nötig (deine Aufgabe)

Servertest auf dev26: `app/tools/probe.php` wird vorher um GD, EXIF, ausgehendes HTTPS, Upload-Grenzen und Composer-Tauglichkeit ergänzt. Hochladen, einmal aufrufen, löschen. Ohne GD und EXIF gibt es keine Foto-Uploads, ohne ausgehendes HTTPS keine KI-Korrektur.
