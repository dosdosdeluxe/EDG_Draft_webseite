// Alle Ansichten des Mitglieder-Prototyps je Rolle, samt Fehlerzuständen.
// Die beiden Prüfskripte laufen mit --app hierüber.
import { chromium } from 'playwright';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { appStarten, webOrdnerBauen } from './app-local.mjs';
import { PROJECT } from './php-wasm-runtime.mjs';

export const KONTEN = {
  mitglied: 'a.berger@example.org', redakteur: 'm.schulz@example.org', spielfuehrer: 't.richter@example.org',
  vorstand: 'k.petersen@example.org', admin: 'h.wagner@example.org',
};

export const TESTPASSWORT = 'Abschlag am Sonntag 9';
/** 1 x 1 Pixel, rot: reicht, um den Upload samt Umwandlung zu prüfen. */
export const TESTFOTO = { name: 'test.png', mimeType: 'image/png',
  buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==', 'base64') };

export async function farbprofil(seite, url, name) {
  await seite.goto(`${url}?r=profile`);
  await seite.locator('input[name="profil"]').and(seite.locator(`[value="${name}"]`)).check();
  await seite.getByRole('button', { name: 'Darstellung speichern' }).click();
  await seite.waitForURL(/ok=darstellung/);
}

/** Welche Konten in welchem laufenden Prototyp schon ein Passwort haben. */
const mitPasswort = new Map();
function konten(url) {
  if (!mitPasswort.has(url)) mitPasswort.set(url, new Set());
  return mitPasswort.get(url);
}
export function vergessen(url) { mitPasswort.delete(url); }

/** Neueste Mail an diese Adresse mit diesem Betreff, im Testpostfach eines zweiten Tabs. */
async function mailText(seite, url, email, betreff) {
  const tab = await seite.context().newPage();
  await tab.goto(`${url}?r=postfach`);
  const mail = tab.locator('.app-mail').filter({ hasText: email }).filter({ hasText: betreff }).first();
  const text = await mail.innerText();
  // a code mail has no link: count first instead of waiting for one
  const links = mail.locator('a');
  const link = (await links.count()) ? await links.first().getAttribute('href') : null;
  await tab.close();
  return { text, link };
}

export async function linkAnfordern(seite, url, email) {
  await seite.goto(`${url}?r=password-forgot`);
  await seite.fill('#email', email);
  await seite.click('main button[type=submit]');
  await seite.waitForURL(/gesendet=1/);
}

/** „Passwort vergessen?“, Link aus dem Testpostfach, Passwort zweimal: danach angemeldet. */
export async function passwortSetzen(seite, url, email) {
  await linkAnfordern(seite, url, email);
  const { link } = await mailText(seite, url, email, 'Neues Passwort für den Mitgliederbereich');
  await seite.goto(link);
  await seite.fill('#password', TESTPASSWORT);
  await seite.fill('#password_repeat', TESTPASSWORT);
  await seite.click('main button[type=submit]');
  await seite.waitForURL(/r=home/);
  konten(url).add(email);
}

export async function codeEingeben(seite, url, email) {
  const { text } = await mailText(seite, url, email, 'Ihr Anmeldecode');
  await seite.fill('#code', text.match(/^\s*(\d{6})\s*$/m)[1]);
  await seite.click('main button[type=submit]');
  await seite.waitForURL(/r=home/);
}

/** Beim ersten Mal über „Passwort vergessen?“, danach mit Passwort; Vorstand und Admin zusätzlich mit Code. */
export async function anmelden(seite, url, email) {
  if (!konten(url).has(email)) return passwortSetzen(seite, url, email);
  await seite.goto(`${url}?r=login`);
  await seite.fill('#email', email);
  await seite.fill('#password', TESTPASSWORT);
  await seite.click('main button[type=submit]');
  await seite.waitForURL(/r=(home|login-code)/);
  if (seite.url().includes('r=login-code')) await codeEingeben(seite, url, email);
}

/** Absenden ohne die Prüfung des Browsers, damit die Fehlermeldung vom Server kommt. */
async function ungeprueftSenden(seite, knopf) {
  await knopf.evaluate((b) => { b.form.noValidate = true; });
  await knopf.click();
  await seite.waitForLoadState('load');
}

async function falschesPasswort(seite, email) {
  await seite.fill('#email', email);
  await seite.fill('#password', 'falsch falsch falsch');
  await seite.click('main button[type=submit]');
  await seite.waitForLoadState('load');
}

/** Beiträge: schreiben mit Foto, freigeben, ablehnen, Aktuelles, Medienbibliothek, samt Leer- und Fehlerzuständen. */
async function beitraege(neueSeite, url, besuche) {
  const gast = await neueSeite();
  await gast.goto(`${url}?r=news`); await besuche(gast, 'anonym: Aktuelles');
  await gast.locator('article h2 a').first().click(); await besuche(gast, 'anonym: Beitrag');
  await gast.goto(`${url}?r=news-post&id=9999`); await besuche(gast, 'anonym: unbekannter Beitrag');

  const s = await neueSeite();
  await anmelden(s, url, KONTEN.redakteur);
  await s.goto(`${url}?r=media-library`); await besuche(s, 'redakteur: Medienbibliothek leer');
  await s.goto(`${url}?r=posts`); await besuche(s, 'redakteur: Beiträge');
  await s.locator('table a', { hasText: 'fünften Stop' }).first().click(); await besuche(s, 'redakteur: Freigabe ansehen');
  await s.fill('#grund', 'Bitte ergänze die Ergebnisse.');
  await s.getByRole('button', { name: 'Ablehnen' }).click(); await besuche(s, 'redakteur: abgelehnt');

  await s.goto(`${url}?r=post-edit`); await besuche(s, 'redakteur: Beitrag schreiben');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Als Entwurf speichern' })); await besuche(s, 'redakteur: Beitrag unvollständig');
  await s.fill('#title', 'Prüfbeitrag mit einer ziemlich langen Überschrift Donaudampfschifffahrtsgesellschaft');
  await s.fill('#body', 'Erster Absatz.\n\nZweiter Absatz.');
  await s.fill('#video_url', 'https://example.org/video');
  await s.setInputFiles('#foto', TESTFOTO);
  await s.getByRole('button', { name: 'Foto hochladen' }).click(); await s.waitForURL(/r=post-edit&id=\d+/); await besuche(s, 'redakteur: Foto hochgeladen');
  const beitrag = new URL(s.url()).searchParams.get('id');
  await s.goto(`${url}?r=post-delete&id=${beitrag}`); await besuche(s, 'redakteur: Beitrag löschen, Rückfrage');
  await s.goto(`${url}?r=post-edit&id=${beitrag}`);
  await s.getByRole('button', { name: 'Veröffentlichen' }).click(); await besuche(s, 'redakteur: Foto ohne Angaben');
  await s.getByRole('button', { name: 'Speichern und Vorschau' }).click(); await besuche(s, 'redakteur: Vorschau unvollständig');
  await s.goto(`${url}?r=post-edit&id=${beitrag}`);
  await s.locator('input[name^="alt["]').fill('Ein roter Punkt');
  await s.locator('input[name^="einverstanden["]').check();
  await s.getByRole('button', { name: 'Veröffentlichen' }).click(); await s.waitForURL(/r=posts&ok=/); await besuche(s, 'redakteur: veröffentlicht');
  await gast.goto(`${url}?r=news`); await besuche(gast, 'anonym: Aktuelles mit Foto');
  await gast.goto(`${url}?r=news-post&id=${beitrag}`); await besuche(gast, 'anonym: Beitrag mit Foto und Video');
  await s.goto(`${url}?r=media-library`); await besuche(s, 'redakteur: Medienbibliothek');
  await s.goto(`${url}?r=post-edit&id=${beitrag}`);
  // Konflikt: ein zweites Fenster speichert zuerst
  const zweites = await s.context().newPage();
  await zweites.goto(`${url}?r=post-edit&id=${beitrag}`);
  await zweites.getByRole('button', { name: 'Speichern', exact: true }).last().click(); await zweites.waitForURL(/ok=1/);
  await zweites.close();
  await s.fill('#body', 'Mein getippter Stand.');
  await s.getByRole('button', { name: 'Speichern', exact: true }).last().click(); await besuche(s, 'redakteur: Konflikt beim Speichern');
  await s.goto(`${url}?r=post-edit&id=${beitrag}`);
  await s.getByRole('button', { name: /^Foto löschen/ }).click(); await besuche(s, 'redakteur: Foto gelöscht');
  await s.goto(`${url}?r=media-library`); await besuche(s, 'redakteur: Medienbibliothek wieder leer');
  // alles offline: Aktuelles ist leer
  for (const id of [beitrag, '1', '2']) {
    await s.goto(`${url}?r=post-preview&id=${id}`);
    const offline = s.getByRole('button', { name: 'Offline nehmen' });
    if (await offline.count()) await offline.click();
  }
  await gast.goto(`${url}?r=news`); await besuche(gast, 'anonym: Aktuelles leer');
  for (const profil of ['grau', 'modern']) {
    await farbprofil(s, url, profil);
    await s.goto(`${url}?r=post-edit&id=${beitrag}`); await besuche(s, `${profil}: Beitrag bearbeiten`);
    await s.goto(`${url}?r=posts`); await besuche(s, `${profil}: Beiträge`);
  }
  await farbprofil(s, url, 'klassisch');
}

/** Archiv: leer, Formular mit Fehlern, Einträge mit Foto und Link, Löschen; Mitglieder nur lesend. */
async function archiv(neueSeite, url, besuche) {
  const m = await neueSeite();
  await anmelden(m, url, KONTEN.mitglied);
  await m.goto(`${url}?r=archive`); await besuche(m, 'mitglied: Archiv leer');
  const s = await neueSeite();
  await anmelden(s, url, KONTEN.redakteur);
  await s.goto(`${url}?r=archive-edit`); await besuche(s, 'redakteur: Archiveintrag hinzufügen');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Eintrag speichern' })); await besuche(s, 'redakteur: Archiveintrag unvollständig');
  await s.fill('#year', '2019'); await s.fill('#event', 'Clubmeisterschaft'); await s.fill('#title', 'Clubmeister');
  await s.fill('#name', 'Dr. Maximiliane Donaudampfschifffahrtsgesellschaft-Kapitänin'); await s.fill('#link', 'https://example.org/fotos');
  await s.setInputFiles('#foto', TESTFOTO); await s.fill('#alt', 'Ein roter Punkt'); await s.locator('input[name="einverstanden"]').check();
  await s.getByRole('button', { name: 'Eintrag speichern' }).click(); await s.waitForURL(/r=archive&ok=1/); await besuche(s, 'redakteur: Archiv mit Eintrag');
  await s.goto(`${url}?r=archive-edit`);
  await s.locator('input[name="chapter"][value="ehrentraeger"]').check();
  await s.fill('#year', '2015'); await s.fill('#title', 'Ehrenmitglied'); await s.fill('#name', 'Otto Ehre');
  await s.getByRole('button', { name: 'Eintrag speichern' }).click(); await s.waitForURL(/r=archive&ok=1/);
  await m.goto(`${url}?r=archive`); await besuche(m, 'mitglied: Archiv');
  await s.locator('a', { hasText: /^Bearbeiten/ }).first().click(); await besuche(s, 'redakteur: Archiveintrag bearbeiten');
  await s.goto(`${url}?r=archive`); await s.locator('a', { hasText: /^Löschen/ }).last().click(); await besuche(s, 'redakteur: Archiveintrag löschen, Rückfrage');
  await s.getByRole('button', { name: 'Ja, Eintrag löschen' }).click(); await s.waitForURL(/ok=geloescht/); await besuche(s, 'redakteur: Archiveintrag gelöscht');
  for (const profil of ['grau', 'modern']) {
    await farbprofil(m, url, profil);
    await m.goto(`${url}?r=archive`); await besuche(m, `${profil}: Archiv`);
  }
  await farbprofil(m, url, 'klassisch');
}

async function ansichten(neueSeite, url, besuche) {
  vergessen(url);
  let s = await neueSeite();
  await s.goto(`${url}?r=login`); await besuche(s, 'anonym: Anmeldung');
  await s.fill('#email', 'keine-adresse');
  await ungeprueftSenden(s, s.locator('main button[type=submit]'));
  await besuche(s, 'anonym: ungültige Adresse');
  await s.goto(`${url}?r=login`);
  await falschesPasswort(s, 'niemand@example.org'); await besuche(s, 'anonym: falsches Passwort');
  for (let i = 0; i < 10; i++) await falschesPasswort(s, 'niemand@example.org');
  await besuche(s, 'anonym: gesperrt');
  await s.goto(`${url}?r=password-forgot`); await besuche(s, 'anonym: Passwort vergessen');
  await linkAnfordern(s, url, 'niemand@example.org'); await besuche(s, 'anonym: Link angefordert');
  await linkAnfordern(s, url, KONTEN.mitglied);
  await s.goto(`${url}?r=postfach`); await besuche(s, 'anonym: Testpostfach');
  await s.locator('.app-mail', { hasText: KONTEN.mitglied }).first().locator('a').click(); await besuche(s, 'anonym: Passwort festlegen');
  await s.fill('#password', TESTPASSWORT); await s.fill('#password_repeat', 'etwas ganz anderes');
  await s.click('main button[type=submit]'); await besuche(s, 'anonym: Passwörter ungleich');
  await s.fill('#password', TESTPASSWORT); await s.fill('#password_repeat', TESTPASSWORT);
  await s.click('main button[type=submit]'); await s.waitForURL(/r=home/); await besuche(s, 'mitglied: Passwort gespeichert');
  konten(url).add(KONTEN.mitglied);
  await s.goto(`${url}?r=password-set&t=falsch`); await besuche(s, 'anonym: ungültiger Link');
  await s.goto(`${url}?r=gibtsnicht`); await besuche(s, 'anonym: 404');

  for (const rolle of ['mitglied', 'redakteur', 'spielfuehrer']) {
    s = await neueSeite();
    await anmelden(s, url, KONTEN[rolle]); await besuche(s, `${rolle}: Mein Bereich`);
    await s.goto(`${url}?r=members`); await besuche(s, `${rolle}: kein Zugriff`);
  }
  await s.click('.app-nav button'); await besuche(s, 'abgemeldet');

  // Turniere: der Spielführer legt an und lädt ein, Mitglieder melden sich an und ab
  s = await neueSeite();
  await anmelden(s, url, KONTEN.spielfuehrer);
  await s.goto(`${url}?r=admin`); await besuche(s, 'spielführer: Verwaltung');
  await s.goto(`${url}?r=tournaments`); await besuche(s, 'spielführer: Turniere');
  await s.goto(`${url}?r=tournament-edit`); await besuche(s, 'spielführer: neues Turnier');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Turnier speichern' })); await besuche(s, 'spielführer: Turnier unvollständig');
  await s.fill('#name', 'Prüfturnier'); await s.fill('#play_date', '2027-05-01'); await s.fill('#venue', 'Testplatz');
  await s.fill('#capacity', '1'); await s.fill('#deadline_on', '2027-04-25'); await s.selectOption('#status', 'offen');
  await s.getByRole('button', { name: 'Turnier speichern' }).click(); await s.waitForURL(/r=tournament&id=\d+/); await besuche(s, 'spielführer: Turnier');
  const turnier = s.url();
  await s.getByRole('button', { name: 'Einladungen verschicken' }).click(); await besuche(s, 'spielführer: eingeladen');
  await s.getByRole('button', { name: 'Hinzufügen' }).click(); await besuche(s, 'spielführer: Veranstalter eingetragen');
  for (const [rolle, erwartet] of [['mitglied', 'angemeldet'], ['redakteur', 'Warteliste']]) {
    const m = await neueSeite();
    await anmelden(m, url, KONTEN[rolle]);
    await m.goto(`${url}?r=my-tournaments`); await besuche(m, `${rolle}: Turniere`);
    await m.locator('article', { hasText: 'Prüfturnier' }).getByRole('button', { name: /^Anmelden/ }).click(); await besuche(m, `${rolle}: ${erwartet}`);
    if (rolle === 'mitglied') { await m.locator('article', { hasText: 'Prüfturnier' }).getByRole('button', { name: /^Absagen/ }).click(); await besuche(m, 'mitglied: abgesagt'); }
  }
  await s.goto(turnier); await besuche(s, 'spielführer: Anmeldungen');
  await s.goto(turnier.replace('r=tournament&', 'r=tournament-edit&')); await besuche(s, 'spielführer: Turnier bearbeiten');
  await s.goto(`${url}?r=tournament&id=99999`); await besuche(s, 'spielführer: unbekanntes Turnier');
  await s.goto(turnier); await s.getByRole('button', { name: 'Turnier absagen' }).click(); await besuche(s, 'spielführer: Turnier abgesagt');

  await beitraege(neueSeite, url, besuche);
  await archiv(neueSeite, url, besuche);

  // Matchplay: Saison anlegen und paaren, zwei Spieler melden und widersprechen, der Spielführer entscheidet
  const waehle = (auswahl, text) => auswahl.evaluate((el, t) => { el.value = [...el.options].find((o) => o.text.includes(t)).value; }, text);
  s = await neueSeite();
  await anmelden(s, url, KONTEN.spielfuehrer);
  await s.goto(`${url}?r=matchplay-admin`); await besuche(s, 'spielführer: Matchplay ohne Saison');
  await s.fill('#name', '');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Saison anlegen' })); await besuche(s, 'spielführer: Saison unvollständig');
  await s.fill('#name', 'Prüf-Matchplay'); await s.selectOption('#size', '4');
  await s.getByRole('button', { name: 'Saison anlegen' }).click(); await s.waitForURL(/r=matchplay-admin&saison=\d+/); await besuche(s, 'spielführer: Saison mit leerem Turnierbaum');
  for (const [i, [a, b]] of [['Berger', 'Neumann'], ['Schulz', 'Petersen']].entries()) {
    // das Formular bleibt, solange die Partie offen ist: Partie 1 und 2 stehen untereinander
    const formular = s.locator('form[action*="matchplay-pairing"]').nth(i);
    await waehle(formular.locator('select[name="player_a"]'), a); await waehle(formular.locator('select[name="player_b"]'), b);
    await formular.getByRole('button', { name: 'Paarung speichern' }).click(); await s.waitForURL(/ok=paarung/);
  }
  await besuche(s, 'spielführer: Paarungen eingetragen');
  const besucher = await neueSeite();
  await besucher.goto(`${url}?r=matchplay`); await besuche(besucher, 'anonym: Turnierbaum ohne Ergebnisse');
  const spieler = await neueSeite();
  await anmelden(spieler, url, KONTEN.mitglied);
  await spieler.goto(`${url}?r=my-matchplay`); await besuche(spieler, 'mitglied: Matchplay, Ergebnis melden');
  await spieler.getByRole('button', { name: 'Ergebnis melden' }).click(); await spieler.waitForURL(/ok=gemeldet/); await besuche(spieler, 'mitglied: Ergebnis gemeldet');
  const gegner = await neueSeite();
  await anmelden(gegner, url, 'r.neumann@example.org');
  await gegner.goto(`${url}?r=my-matchplay`); await besuche(gegner, 'gegner: Ergebnis bestätigen oder widersprechen');
  await gegner.getByRole('button', { name: 'Nein, ich widerspreche' }).click(); await besuche(gegner, 'gegner: Widerspruch ohne Begründung');
  await gegner.fill('textarea[name="grund"]', 'Loch 12 war geteilt.');
  await gegner.getByRole('button', { name: 'Nein, ich widerspreche' }).click(); await gegner.waitForURL(/ok=widerspruch/); await besuche(gegner, 'gegner: Widerspruch eingetragen');
  await s.goto(`${url}?r=matchplay-admin`); await besuche(s, 'spielführer: strittiges Ergebnis wartet');
  await s.getByRole('button', { name: 'Entscheiden und freigeben' }).click(); await s.waitForURL(/ok=freigegeben/); await besuche(s, 'spielführer: Ergebnis freigegeben');
  await besucher.goto(`${url}?r=matchplay`); await besuche(besucher, 'anonym: Turnierbaum mit Ergebnis');
  await s.locator('summary', { hasText: 'Ergebnis korrigieren' }).click(); await besuche(s, 'spielführer: Korrektur geöffnet');
  await s.getByRole('button', { name: 'Korrektur speichern' }).click(); await s.waitForURL(/ok=korrigiert/); await besuche(s, 'spielführer: Ergebnis korrigiert');
  await s.locator('summary', { hasText: 'Ergebnis korrigieren' }).click();
  await s.getByRole('button', { name: 'Freigabe zurücknehmen' }).click(); await s.waitForURL(/ok=zurueckgenommen/); await besuche(s, 'spielführer: Freigabe zurückgenommen');

  // Profil; die Adressänderung zuletzt, sie beendet die Anmeldung
  s = await neueSeite();
  await anmelden(s, url, 'r.neumann@example.org');
  await s.goto(`${url}?r=profile`); await besuche(s, 'profil: Übersicht');
  await s.locator('label.app-motiv', { hasText: 'Pokal' }).click();
  await s.getByRole('button', { name: 'Motiv speichern' }).click(); await besuche(s, 'profil: Motiv gewählt');
  await s.setInputFiles('#foto', { name: 'kein-foto.txt', mimeType: 'text/plain', buffer: Buffer.from('Hallo') });
  await s.getByRole('button', { name: 'Foto hochladen' }).click(); await besuche(s, 'profil: Foto abgelehnt');
  await s.setInputFiles('#foto', TESTFOTO);
  await s.getByRole('button', { name: 'Foto hochladen' }).click(); await besuche(s, 'profil: eigenes Foto');
  await farbprofil(s, url, 'grau'); await besuche(s, 'grau: Meine Daten');
  await s.goto(`${url}?r=home`); await besuche(s, 'grau: Mein Bereich');
  await farbprofil(s, url, 'modern'); await besuche(s, 'modern: Meine Daten');
  await s.goto(`${url}?r=home`); await besuche(s, 'modern: Mein Bereich');
  await s.goto(`${url}?r=profile`);
  await s.getByRole('button', { name: /^Zurücknehmen/ }).first().click(); await besuche(s, 'profil: Einwilligung geändert');
  await s.fill('#first_name', '');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Änderungen speichern' }));
  await besuche(s, 'profil: Fehler');
  await s.goto(`${url}?r=profile`);
  await s.fill('#current_password', 'falsch falsch falsch');
  await s.fill('#new_password', 'Neuer Abschlag am Montag'); await s.fill('#new_password_repeat', 'Neuer Abschlag am Montag');
  await s.getByRole('button', { name: 'Passwort ändern' }).click(); await besuche(s, 'profil: falsches Passwort');
  await s.goto(`${url}?r=profile`);
  await s.fill('#current_password', TESTPASSWORT);
  await s.fill('#new_password', 'Neuer Abschlag am Montag'); await s.fill('#new_password_repeat', 'Neuer Abschlag am Montag');
  await s.getByRole('button', { name: 'Passwort ändern' }).click(); await besuche(s, 'profil: Passwort geändert');
  await s.fill('#email', 'neu.neumann@example.org');
  await s.fill('#email_current_password', 'Neuer Abschlag am Montag');
  await s.getByRole('button', { name: 'Bestätigungslink anfordern' }).click(); await besuche(s, 'profil: Link angefordert');
  await s.goto(`${url}?r=postfach`);
  await s.locator('.app-mail', { hasText: 'neu.neumann@example.org' }).first().locator('a').click();
  await besuche(s, 'adresse: Bestätigungsseite');
  await s.getByRole('button', { name: 'Adresse bestätigen' }).click(); await besuche(s, 'adresse: geändert');
  await s.goto(`${url}?r=email-confirm&t=falsch`); await besuche(s, 'adresse: ungültiger Link');

  s = await neueSeite();
  await anmelden(s, url, KONTEN.vorstand);
  await s.click('.app-nav button');
  await s.goto(`${url}?r=login`);
  await s.fill('#email', KONTEN.vorstand); await s.fill('#password', TESTPASSWORT);
  await s.click('main button[type=submit]'); await s.waitForURL(/r=login-code/); await besuche(s, 'vorstand: Code-Seite');
  await s.fill('#code', '000000'); await s.click('main button[type=submit]'); await besuche(s, 'vorstand: falscher Code');
  await codeEingeben(s, url, KONTEN.vorstand); await besuche(s, 'vorstand: Mein Bereich');
  // die Verwaltung im Profil Modern, die Seiten des Admins weiter in Klassisch
  await farbprofil(s, url, 'modern');
  await s.goto(`${url}?r=members`); await besuche(s, 'vorstand: Mitgliederliste');
  await s.goto(`${url}?r=members&q=gibtesnicht&band=bis18`); await besuche(s, 'vorstand: leerer Filter');
  await s.goto(`${url}?r=member&id=5`); await besuche(s, 'vorstand: Admin ansehen (gesperrte Felder)');
  await s.goto(`${url}?r=member&id=28`); await besuche(s, 'vorstand: Ausgetretener (kein Zugang)');
  await s.goto(`${url}?r=member&id=7`); await besuche(s, 'vorstand: nicht eingeladen');
  await s.getByRole('button', { name: 'Einladung senden' }).click(); await besuche(s, 'vorstand: Einladung verschickt');
  await s.goto(`${url}?r=members-invite`); await besuche(s, 'vorstand: Sammeleinladung');
  await s.getByRole('button', { name: /Einladungen verschicken/ }).click(); await besuche(s, 'vorstand: Einladungen verschickt');
  await s.goto(`${url}?r=members-invite`); await besuche(s, 'vorstand: niemand mehr einzuladen');
  await s.goto(`${url}?r=member&id=3`); await besuche(s, 'vorstand: Detail mit Passwort');
  await s.fill('#email', 'echt@anbieter.test'); await s.click('text=Speichern'); await besuche(s, 'vorstand: Fehler beim Speichern');
  await s.goto(`${url}?r=member&id=3`);
  await s.fill('#phone', '0170 5550000'); await s.click('text=Speichern'); await besuche(s, 'vorstand: gespeichert');
  await s.goto(`${url}?r=member&id=9999`); await besuche(s, 'vorstand: unbekanntes Mitglied');
  await s.goto(`${url}?r=admin`); await besuche(s, 'vorstand: Verwaltung');
  await s.goto(`${url}?r=members-import`); await besuche(s, 'vorstand: Import');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Datei prüfen' })); await besuche(s, 'vorstand: Import ohne Datei');
  await s.setInputFiles('#datei', { name: 'mitglieder.csv', mimeType: 'text/csv', buffer: Buffer.from(
    'Vorname;Nachname;E-Mail;Status\nNeu;Person;neu.person@example.org;\nAndreas;Berger;a.berger@example.org;ruhend\nKaputt;Zeile;keine-adresse;\n') });
  await s.getByRole('button', { name: 'Datei prüfen' }).click(); await s.waitForURL(/batch=/); await besuche(s, 'vorstand: Import-Vorschau');
  await s.getByRole('button', { name: /Mitglied(er)? anlegen/ }).click(); await besuche(s, 'vorstand: Import erledigt');
  await s.goto(`${url}?r=members-import&batch=99999`); await besuche(s, 'vorstand: Import abgelaufen');
  await s.goto(`${url}?r=message-new`); await besuche(s, 'vorstand: Nachricht schreiben');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Vorschau zeigen' })); await besuche(s, 'vorstand: Nachricht unvollständig');
  await s.fill('#subject', 'Saisonabschluss'); await s.fill('#body', 'Liebe Mitglieder,\nam Samstag feiern wir.');
  await s.getByRole('button', { name: 'Vorschau zeigen' }).click(); await besuche(s, 'vorstand: Nachricht Vorschau');
  await s.getByRole('button', { name: /Jetzt an/ }).click(); await besuche(s, 'vorstand: Nachricht verschickt');
  await s.goto(`${url}?r=postfach`);
  const abmelden = await s.locator('.app-mail').filter({ hasText: 'Saisonabschluss' }).first().locator('a').last().getAttribute('href');
  const gast = await neueSeite();
  await gast.goto(abmelden); await besuche(gast, 'anonym: Rundmail abbestellen');
  await gast.getByRole('button', { name: 'Rundmails abbestellen' }).click(); await besuche(gast, 'anonym: abbestellt');
  await gast.goto(`${url}?r=unsubscribe&m=1&k=falsch`); await besuche(gast, 'anonym: ungültiger Abmeldelink');

  s = await neueSeite();
  await anmelden(s, url, KONTEN.admin);
  await farbprofil(s, url, 'grau');
  await s.goto(`${url}?r=members`); await besuche(s, 'grau: Mitgliederliste');
  await farbprofil(s, url, 'klassisch');
  await s.goto(`${url}?r=member&id=13`); await besuche(s, 'admin: Detail mit Rollenwahl');
  await s.uncheck('input[name="roles[]"][value="admin"]'); await s.getByRole('button', { name: 'Rollen speichern' }).click();
  await s.goto(`${url}?r=members`); await besuche(s, 'admin: Warnung nur ein Admin');
}

/**
 * Besucht jede Ansicht in jedem Durchlauf mit frischen Daten.
 * pruefe(seite, name) gibt die Fundstellen als Liste zurück.
 */
export async function appPruefen(durchlaeufe, pruefe) {
  const web = webOrdnerBauen();
  const browser = await chromium.launch();
  const funde = [];
  let anzahl = 0;
  try {
    for (const { name: lauf, ...optionen } of durchlaeufe) {
      const daten = mkdtempSync(join(PROJECT, 'build', 'daten-'));
      const app = await appStarten({ web, daten, port: 4411 });
      const besucht = new Set();
      try {
        const neueSeite = async () => (await browser.newContext(optionen)).newPage();
        await ansichten(neueSeite, app.url, async (seite, name) => {
          await seite.waitForLoadState('load');
          besucht.add(new URL(seite.url()).searchParams.get('r'));
          const neu = await pruefe(seite, name);
          if (await seite.locator('script').count()) neu.push('enthält <script>');
          if (!(await seite.content()).includes('Prototyp: nur erfundene Daten')) neu.push('Banner fehlt');
          anzahl++;
          console.log(`${neu.length ? 'FEHLER' : 'ok    '} [${lauf}] ${name}`);
          neu.forEach((f) => console.log(`         ${f}`));
          funde.push(...neu);
        });
      } finally {
        await app.close();
        rmSync(daten, { recursive: true, force: true });
      }
      // Jede GET-Route der App muss besucht worden sein.
      // avatar und media liefern ein Bild, keine Seite; dass sie laden, prüft skripte/e2e/anmeldung.test.mjs
      const ohneSeite = ['avatar', 'media'];
      const routen = [...readFileSync(join(PROJECT, 'app/src/routes.php'), 'utf8').matchAll(/'GET ([a-z-]+)'/g)].map((m) => m[1]).filter((r) => !ohneSeite.includes(r));
      for (const r of routen.filter((r) => !besucht.has(r))) {
        console.log(`FEHLER GET-Route "${r}" wird nicht geprüft (skripte/app-pages.mjs ergänzen)`);
        funde.push(r);
      }
    }
  } finally {
    await browser.close();
  }
  return { funde, anzahl };
}
