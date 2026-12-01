# Plan: vier Review-Funde aus Schritt 6 (Beiträge)

Stand 2026-12-01. Ausgangslage: Zweig `feat/beitraege` (870b944), 262/262 Tests grün auf PHP 8.5.12, GitHub-Test grün.
Vorgehen je Fund: erst ein fehlschlagender Test, der den Fund belegt, dann die kleinste Korrektur, dann alle Tests. Am Ende ECC-Review (`ecc:php-reviewer`).

## Fund 1: Doppelklick erzeugt zwei Entwürfe
- Ursache (Code gelesen, noch nicht per Test belegt): `PostPages::save` ohne `id` ruft `Posts::save(null, ...)` auf und legt bei jedem Absenden einen neuen Beitrag an. Zwei Absendungen kurz nacheinander ergeben zwei Entwürfe.
- Ohne JavaScript hilft nur ein Token pro geöffnetem Formular.
- Vorschlag: Formular erhält beim Öffnen ein zufälliges Token (hidden), Spalte `posts.form_token` (UNIQUE, nullable) per neuer Migration `007.sql`. Zweites Absenden mit demselben Token legt nichts an, sondern öffnet den bereits angelegten Beitrag (wie `reopen`).
- Alternative ohne Migration: gleiche Autor/Titel/Text innerhalb weniger Sekunden als Duplikat behandeln. Verworfen: raten statt wissen, und Textgleichheit sagt nichts über die Absicht.
- Betrifft: `migrations/007.sql`, `Posts::save`, `PostPages::emptyForm/editForm/save`, `post-edit.php`, Tests in `postsTest.php`.

## Fund 2: Foto-Upload nach Statuswechsel
- Ursache (Code gelesen): `PostPages::save` lädt das Foto erst nach der Transaktion hoch (`upload()` ruft `Media::add`). `Media::add` prüft nicht, ob der Beitrag noch bearbeitbar ist. Wurde er zwischenzeitlich eingereicht oder veröffentlicht (anderes Fenster), hängt das Foto trotzdem an einem Beitrag, den der Autor nicht mehr ändern darf.
- Vorschlag: `Media::add` bekommt das Mitglied und prüft in derselben Transaktion `Posts::mayEdit` gegen den frischen Stand. Sonst Fehlermeldung, Datei wird entfernt.
- Betrifft: `Media::add`, `PostPages::upload`, Tests in `mediaTest.php`.

## Fund 3: Autor sieht fremd hochgeladene Fotos nicht
- Ursache (Code gelesen): `Media::visibleTo` erlaubt vor der Veröffentlichung nur die hochladende Person und Redakteure. Lädt ein Redakteur ein Foto an den Beitrag eines anderen, liefert die Bildadresse für den Autor 404.
- Vorschlag: zusätzlich erlauben, wenn das Foto an einem Beitrag hängt, dessen Autor das Mitglied ist.
- Betrifft: `Media::visibleTo`, Tests in `mediaTest.php`.

## Fund 4: Emoji im Titel abgelehnt
- Geprüft (Probe mit PHP 8.5): Einfache Emoji, Variationsselektor, Hautfarbe und Flaggen sind erlaubt. **Abgelehnt werden nur Emoji-Folgen mit Zero Width Joiner** (z. B. Familie, Golfer mit Geschlechtszeichen), weil `\p{C}` das Zeichen U+200D mitzählt.
- Vorschlag: U+200D im Titel erlauben, alle anderen Steuer- und Formatzeichen bleiben gesperrt (z. B. U+202E, das Text umkehren kann).
- Gilt auch für Bildbeschreibungen (gleiche Regel in `PostPages::save`). Beides gemeinsam ändern.
- Betrifft: `Posts::errors`, `PostPages::save`, Tests in `postsTest.php`.

## Entscheidungen für dich
1. Fund 1 mit Token und Migration `007` (Empfehlung) oder gar nicht beheben, weil im Alltag selten?
2. Fund 4: nur U+200D erlauben (Empfehlung)?

## Ablauf nach Freigabe
Tests rot, Korrektur, grün, `npm run app:test` (PHP 8.5 und `PHP=8.0`), `npm run app:e2e`, `npm run pruefen:app`, ECC-Review, Commit je Fund, Push, `gh run list`.

## Nicht in diesem Plan
Zweiter Faktor für Redakteure, Beiträge löschen, Servertest `probe.php`, Schritt 7 und 8.
