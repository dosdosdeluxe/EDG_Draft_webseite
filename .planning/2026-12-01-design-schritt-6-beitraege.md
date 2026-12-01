# Design: Beiträge und Inhalte (Schritt 6)

Stand 2026-12-01. Status: **freigegeben am 2026-12-01.**
Entschieden: 1 A (PHP-Seiten), 3 (Vorstand schreibt nicht), 8 (keine automatische
Freigabe, Erinnerung nach 48 Stunden), 9 A (kein Video-Upload, nur Link),
Rechte statt Rang (alle am 2026-12-01).

## Ziel

Berechtigte schreiben Beiträge mit Fotos, zum Beispiel einen Turnierbericht. Nach der
Freigabe erscheinen sie unter „Aktuelles“. Vorlage sind die Attrappen „Beitrag
schreiben“ und „Inhalte verwalten“; ihre automatische Freigabe, das automatische
Speichern und die Video-Uploads entfallen.

**Nicht-Ziele:** Video-Uploads, Kommentare, Kategorien und Schlagworte, automatisches
Speichern, Formatierung im Text, Link zu „Aktuelles“ im Menü der statischen Website.

**Gescheitert wäre es, wenn** ein Foto ohne bestätigte Einwilligung öffentlich abrufbar
ist (auch über die direkte Bildadresse), Standortdaten ins Netz gelangen oder jemand
außerhalb seines Rechts veröffentlicht.

## Wege

Öffentliche Anzeige: A (PHP-Seiten im Rahmen der Website, sofort sichtbar) oder
B (Neubau über GitHub Actions, 2 bis 5 Minuten Verzögerung, GitHub-Schlüssel auf dem
Server). Gewählt: A.

Speicherort der Bilder:

| Weg | Abwägung |
|---|---|
| Öffentlicher Ordner | Schnell, aber Bilder aus Entwürfen sind für jeden abrufbar, der die Adresse kennt. Zurückziehen heißt Dateien verschieben |
| **Privater Ordner neben der Datenbank, Ausgabe durch PHP** | Jeder Abruf prüft den Status. Offline nehmen wirkt sofort. Kostet je Bild einen PHP-Aufruf, bei Vereinsgröße unkritisch |
| In der Datenbank (wie Avatare) | Eine Datei zum Sichern, aber mit großen Fotos wächst die SQLite-Datei stark |

Gewählt (Vorschlag Claude): privater Ordner. Der erste Weg verletzt das Ziel oben.

## Rechte

Neue Rechte in `Permissions`:

| Recht | Wer |
|---|---|
| `posts.write` | Redakteur, Admin; dazu Turnierveranstalter von 7 Tagen vor bis 7 Tage nach dem Turnier |
| `posts.publish` | Redakteur, Admin |

- Das Veranstalterrecht ist keine Rolle. Der Router ermittelt es mit
  `Tournaments::organizerWindowOpen()`; geprüft wird weiter nur in `Router`/`Permissions`.
- Veranstalter wählen als Turnier nur eines, dessen Zeitfenster gerade offen ist.
  Nach Ablauf sehen sie eigene Entwürfe nicht mehr bearbeitbar; ein schon
  eingereichter Beitrag bleibt in der Freigabe.
- Wer schreiben darf, sieht in der Navigation „Beiträge“. Redakteure brauchen dafür
  kein `admin.area`.

### Adresse und Status anderer: Rechte statt Rang

`mayChangeIdentity`: erlaubt für Admins, sonst nur, wenn der Handelnde **alle Rechte
der Zielperson hat und mindestens eines mehr**. `RANK` bleibt nur für die Sortierung der
Rollen. Folgen für den Vorstand (ohne weitere Rolle):

| Zielperson | bisher | künftig |
|---|---|---|
| Mitglied, Spielführer | ja | ja |
| Redakteur | ja | **nein** |
| anderer Vorstand, Admin | nein | nein |

Wer Vorstand und Redakteur ist, darf Mitglieder, Spielführer, Redakteure und reine
Vorstände ändern. Tritt ein Redakteur aus, setzt das also ein Admin oder jemand mit
beiden Rollen auf „ausgetreten“.

Das zeitlich begrenzte Veranstalterrecht zählt beim Vergleich nicht mit. Restrisiko:
Ein Vorstand könnte das Konto eines Veranstalters übernehmen und einen Beitrag
einreichen. Veröffentlicht würde er erst nach Freigabe.

## Ablauf ohne JavaScript

Status: Entwurf → wartet → veröffentlicht; wartet → abgelehnt.

1. Titel, Text (reiner Text, Leerzeile trennt Absätze), optional Turnier und ein
   Video-Link (nur `https`, öffentlich als normaler Link mit Zieladresse, nie eingebettet).
2. Fotos **einzeln** hochladen, höchstens 10 je Beitrag. Ein Formular mit 10 großen
   Fotos scheitert an den PHP-Upload-Grenzen. Jeder Upload speichert den Text mit.
3. Je Foto Bildbeschreibung und der Haken „Alle erkennbaren Personen sind mit der
   Veröffentlichung einverstanden“. Einreichen und Veröffentlichen verlangen beides
   für jedes Foto, geprüft auf dem Server.
4. Knöpfe: „Als Entwurf speichern“, „Vorschau“, „Veröffentlichen“ oder „Zur Freigabe
   senden“. Hinweis am Textfeld, dass nichts automatisch gespeichert wird.

- Veranstalter ändern nur Entwürfe und abgelehnte Beiträge, damit sich nach der
  Freigabe nichts ändert.
- Freigebende können freigeben, mit Begründung ablehnen (die Person bekommt eine Mail),
  veröffentlichte Beiträge bearbeiten und **offline nehmen** (zurück auf Entwurf), zum
  Beispiel wenn jemand seine Einwilligung widerruft.
- Gleichzeitiges Bearbeiten: Versionsnummer wie bei den Mitgliedern.
- Erinnerung: Wartet ein Beitrag länger als 48 Stunden, geht einmal eine Mail an
  Redakteure und Admins. Ausgelöst durch das nächste abgesendete Formular, nie durch
  einen Seitenaufruf (wie bei den Turnieren, GET schreibt nichts).

## Bilder

- JPG und PNG, höchstens 15 MB. **Pixelgrenze und Dateigröße hängen vom Servertest ab**
  (Speicher, Upload-Grenzen). Bis dahin gilt die Grenze des Avatars von 25 Megapixeln.
- Drehen nach Ausrichtung, lange Kante 1600 px, Vorschau 400 px, neu als JPEG
  speichern, damit alle Metadaten samt Standort weg sind. Das Original bleibt nicht.
  Die Verarbeitung nutzt den Code des Avatars mit.
- Ablage im privaten Ordner neben der Datenbank, zufällige Dateinamen. Ausgabe über
  eine Route: ohne Anmeldung nur Bilder veröffentlichter Beiträge, sonst nur an den
  Hochladenden und an Freigebende. Alles andere ist 404.
- Medienbibliothek (`posts.publish`): Verwendung, Stand der Bildbeschreibung, belegter
  Speicher der Bilder. Löschen nur, wenn ein Bild nirgends verwendet wird. Löschen
  entfernt auch die Dateien.
- Ohne GD und EXIF ist der Foto-Upload aus, Beiträge ohne Fotos gehen trotzdem.

## Öffentliche Anzeige

„Aktuelles“ (Liste, neueste zuerst) und Beitragsseite, ohne Anmeldung, ohne Cookie,
ohne Schreibzugriff. Angezeigt werden Titel, Datum, Verfasser (Vorname und erster
Buchstabe des Nachnamens), Text, Fotos, Video-Link.

**Grenze:** Die App liegt nur im Entwurfspaket hinter dem Dev-Passwort. „Aktuelles“ ist
deshalb bis zum Echtbetrieb des Mitgliederbereichs nicht wirklich öffentlich. Die
statische Website (Livepaket, GitHub Pages) bekommt keinen Link, er würde ins Leere
führen.

## Daten

Neue Migration `006.sql`: `posts` (Autor, optional Turnier, Titel, Text, Video-Link,
Status, Version, Zeitpunkte, Freigabe durch, Ablehnungsgrund, Erinnerung verschickt),
`media` (hochgeladen von, Dateiname, Maße, Größe, Bildbeschreibung, Einwilligung
bestätigt durch und wann), `post_media` (Reihenfolge). Eigene Beiträge und Angaben zu
eigenen Bildern kommen in den Datenexport.

## Prüfen

Rechte je Route samt Zeitfenster und Rollenkombinationen, die Tabelle zu Adresse und
Status als Test, Freigabeablauf, Bildroute für jeden Status (auch nach „offline
nehmen“), Upload mit echten Handyfotos lokal (hochkant, mit Standort): Ausrichtung
stimmt, Standort ist weg. axe hell und dunkel in allen Farbprofilen, 320 px, kein
`<script>`. Nach dem Push `gh run list`.

## Risiken

- Fotos von Personen sind das größte Datenschutzrisiko. Der Haken ersetzt keine
  Einwilligung, er erinnert nur daran.
- Servertest offen: Ohne GD und EXIF gibt es keine Fotos; Upload-Grenzen, Speicher und
  Speicherplatz des Tarifs sind ungeprüft.
- Die Sicherung umfasst künftig Datenbank **und** Bildordner.
- Offline genommene Beiträge können schon kopiert oder gespeichert worden sein.

## Dem Umsetzenden überlassen

Aufteilung in Klassen und Vorlagen, Seitenlänge der Liste, genaue Texte, Grenzen für
Titel und Text.
