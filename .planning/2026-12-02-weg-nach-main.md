# Weg nach main

Stand 2026-12-02. Status: **vorbereitet, nichts gepusht, nichts gemergt.** Wartet auf deine Entscheidung (unten).

## Ausgangslage (gemessen am 2026-12-02)

| Zweig | Stand | Abstand zum Vorgänger |
|---|---|---|
| `origin/main` | `0a2686a` | |
| `origin/import` | `30b7951` | 10 Commits vor `main` |
| `origin/feat/passwort-anmeldung` | | 15 Commits |
| `origin/feat/verwaltung` | | 9 Commits |
| `origin/feat/avatar` | | 6 Commits |
| `origin/feat/turniere` | | 8 Commits |
| `origin/feat/beitraege` | `f4377b5` | 15 Commits, enthält alle Schritte 1 bis 8 |

- Die Kette ist **linear**: Jeder Zweig enthält den vorigen. `main` lässt sich deshalb per **Fast-Forward** nach `feat/beitraege` bringen, ohne Merge-Commit und ohne Force. Insgesamt 63 Commits. Der eine Merge-Commit im Bereich (`cdf2fe5`) liegt schon innerhalb von `feat/verwaltung`.
- Der alte `main` ist als `alt-main` (`b6cf619`) gesichert.
- Der Test auf GitHub ist an der Spitze grün (338 Tests lokal, PHP 8.5 und 8.0). Ältere Zweige der Kette sind einzeln rot (`Config.php` fehlte durch `.gitignore`), nur die Spitze ist maßgeblich, deshalb nie Zweige einzeln mergen.

## Was ein Push nach main auslöst

1. **GitHub Pages baut und veröffentlicht die statische Seite neu** (`github-pages.yml`, Push auf `main`). Öffentlich unter https://dosdosdeluxe.github.io/EDG_Draft_webseite/. Die Seite ist ein Entwurf und `noindex` (`NOINDEX=1` im Workflow), trägt aber Platzhalterdaten. Geändert würden unter anderem `src/data/*.json`, `src/pages/app-rahmen`, die Winter-Matchplay-Dateien in `public/matchplay-winter/` (ohne PHP-Ausführung, Pages kann kein PHP), `termine.ics` und CSS.
2. **Der Mitgliederbereich (`app/`) kommt nicht auf Pages** und nicht auf Alfahosting. Er gelangt nur über das Entwurfspaket (`npm run alfahosting`) von Hand auf dev26. Ein Push nach `main` ändert dev26 nicht.
3. `deploy.yml` (Alfahosting per FTP) läuft nur von Hand und es gibt noch keine Secrets (0). Es passiert nichts am Server.
4. Das Repository ist **öffentlich**. Alle Zweige und damit alle Commits sind es schon heute. Mit `main` wird nichts zusätzlich sichtbar, es ändert sich nur, was auf der Startseite des Repos und auf Pages steht.

## Geprüft

- Verlauf der 63 Commits ohne Tests nach Zugangsdaten, Schlüsseln und Tokens durchsucht: **keine echten Funde.** Treffer sind nur das Test-Passwort der Prüfskripte (`Abschlag am Sonntag 9`, laut `CLAUDE.md` nur für Wegwerf-Datenbanken, nicht für dev26) und Code- und Plantexte, die das Wort Passwort enthalten.
- Adressen: nur `example.org`, `beispiel.de`, die Vereinsadresse aus dem Impressum (öffentliche Angabe, vom Vorstand noch nicht bestätigt) und Kalender-Kennungen der Domain des Vereins.
- Verfolgte Dateien mit riskanten Namen: `app/src/Config.php` ist Quellcode, `public/matchplay-winter/data.json` ist die leere Vorlage (1 KB, nur Strukturen). Keine `.env`, keine `.htpasswd`, keine Datenbanken, keine Datei über 1 MB.

## Vorschlag

Einmal `git push origin origin/feat/beitraege:refs/heads/main` (Fast-Forward, kein Force). Danach `gh run list` für `main` und die Seite ansehen. Rückweg: `main` zurück auf `0a2686a` setzen, das ist ein Force-Push und braucht dein ausdrückliches Okay.

Alternative in Etappen: erst `import`, dann nacheinander die übrigen fünf Zweige. Mehr Kontrolle, sechs Veröffentlichungen, kein anderes Ergebnis.

## Danach (nicht Teil dieses Schritts)

- Zweige `feat/*` und `import` stehen lassen oder aufräumen (löschen erst nach Absprache).
- Schutz für `main` einschalten (Test muss grün sein, kein Force-Push). Ist heute aus: "Branch not protected".
- Go-Live bleibt blockiert durch: Impressum und Datenschutz bestätigen, echte Daten, Fotos, juristische Prüfung, Servertest, Passwortwechsel.
