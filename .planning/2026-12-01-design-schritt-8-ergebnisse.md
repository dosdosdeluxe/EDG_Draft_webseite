# Design: Matchplay-Ergebnisse melden und freigeben (Schritt 8)

Stand 2026-12-01. Status: Entwurf, wartet auf die Entscheidungen 1, 11 und 12 in `.planning/2026-12-01-entscheidungen.md`.

## Ziel

Matchplay-Ergebnisse (K.-o.-Runde, Turnierbaum auf der Seite „Matchplay“) kommen ohne Scorekarte vom Spieler über den Spielführer auf die Website. Vorlage ist die Attrappe „Ergebnisse freigeben“.

**Nicht-Ziele:** Scorekarte erfassen (gestrichen), Wertungen der Eagle Tour (folgt, wenn gewünscht), die Winter-Matchplay-Serie.

**Gescheitert wäre es, wenn** ein Ergebnis gegen den Willen eines Spielers öffentlich wird oder das Turnier stillsteht, weil der Spielführer im Urlaub ist.

**Überschneidung geprüft:** Das Winter-Matchplay-Tool (`public/matchplay-winter/`) hat schon „Ergebnis melden“ ohne Anmeldung und die Prüfung durch die Turnierleitung im Editor. Es bleibt für die Winterserie zuständig. Hier wird dasselbe Prinzip (melden, prüfen, übernehmen) im Mitgliederbereich mit Anmeldung umgesetzt.

## Ablauf

1. **Paarungen:** Der Spielführer trägt sie in der Verwaltung von Hand ein (Entscheidung 12). Heute stehen sie in `src/data/matchplay.json`.
2. **Melden:** Einer der beiden Spieler meldet im Mitgliederbereich Sieger und Ergebnis.
3. **Bestätigen:** Der Gegner bekommt eine Mail und bestätigt oder widerspricht im Mitgliederbereich.
4. **Freigeben:** Spielführer, Vorstand oder Admin geben frei. Haben beide bestätigt und niemand hat es binnen 24 Stunden angefasst, wird es automatisch freigegeben; der Spielführer wird vorher erinnert (Entscheidung 11). Ein Widerspruch läuft nie automatisch.
5. **Folgen der Freigabe:** Der Turnierbaum zeigt das Ergebnis, der Sieger rückt vor. Mails an Sieger, nächsten Gegner und Unterlegenen mit den Texten der Attrappe. Diese Mails gehören zum Turnierbetrieb und brauchen keine Rundmail-Einwilligung, wie die Nachrück-Nachrichten in `PLAN-PHASE2.md`.

Bis zur Freigabe steht im Turnierbaum „wartet auf Freigabe“.

## Ergebnisformat

Matchplay-Schreibweise, geprüft: `N&M` (N größer als M, N höchstens 10), `1 auf` oder `2 auf` nach 18 Löchern, Sieg am 19. oder späteren Loch.

## Öffentlicher Turnierbaum

Hängt an Entscheidung 1 wie die Beiträge: Bei Weg A rendert die PHP-App die Matchplay-Seite aus der Datenbank statt aus `matchplay.json`.

## Daten

Migration mit der nächsten freien Nummer: Saison, Runden und Partien (Spieler A und B, Sieger, Ergebnis, Status offen, gemeldet, bestätigt, strittig, freigegeben, wer und wann gemeldet, bestätigt und freigegeben hat).

## Prüfen

Nur die beiden Spieler können melden, nur der Gegner kann bestätigen, Widerspruch blockiert die automatische Freigabe, automatische Freigabe mit gestellter Uhr nach genau 24 Stunden, Sieger rückt richtig vor, Mails an die richtigen drei Personen, Turnierbaum barrierefrei (axe, 320 px).
