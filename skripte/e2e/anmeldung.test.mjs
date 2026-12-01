// Der Prototyp in einem echten Browser, mit eingeschalteter Content Security Policy.
//   npm run app:e2e
import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { chromium } from 'playwright';
import { appStarten, webOrdnerBauen } from '../app-local.mjs';
import { anmelden, codeEingeben, farbprofil, KONTEN, linkAnfordern, passwortSetzen, TESTFOTO, TESTPASSWORT } from '../app-pages.mjs';
import { PROJECT } from '../php-wasm-runtime.mjs';

let web, daten, app, browser;
before(async () => {
  web = webOrdnerBauen();
  daten = mkdtempSync(join(PROJECT, 'build', 'daten-'));
  app = await appStarten({ web, daten, port: 4412 });
  browser = await chromium.launch();
});
after(async () => {
  await browser?.close();
  await app?.close();
  if (daten) rmSync(daten, { recursive: true, force: true });
});

async function neueSeite() {
  const kontext = await browser.newContext();
  const seite = await kontext.newPage();
  const probleme = [];
  seite.on('console', (m) => { if (/Content Security Policy|Refused to/i.test(m.text())) probleme.push(m.text()); });
  seite.on('response', (r) => { if (r.status() >= 400 && /\.(css|woff2|png|webmanifest)$/.test(r.url())) probleme.push(`${r.status()} ${r.url()}`); });
  return { kontext, seite, probleme };
}

async function anmeldenMitPasswort(seite, email) {
  await seite.goto(`${app.url}?r=login`);
  await seite.fill('#email', email);
  await seite.fill('#password', TESTPASSWORT);
  await seite.click('main button[type=submit]');
  await seite.waitForURL(/r=(home|login-code)/);
}

test('password fields are styled like the other fields and big enough to tap', async () => {
  const { seite } = await neueSeite();
  await seite.goto(`${app.url}?r=login`);
  for (const feld of ['#email', '#password']) {
    const box = await seite.locator(feld).boundingBox();
    assert.ok(box.height >= 48, `${feld} ist nur ${box.height}px hoch`);
  }
});

test('a member sets the password via the forgotten password link and logs in with it', async () => {
  const { seite, probleme } = await neueSeite();
  await passwortSetzen(seite, app.url, KONTEN.mitglied);
  assert.match(await seite.locator('main').innerText(), /Ihr Passwort ist gespeichert/);
  await seite.getByRole('button', { name: 'Abmelden', exact: true }).click();
  await seite.waitForURL(/abgemeldet=1/);
  await anmeldenMitPasswort(seite, KONTEN.mitglied);
  assert.match(seite.url(), /r=home$/);
  assert.match(await seite.locator('h1').innerText(), /Berger/);
  assert.deepEqual(probleme, [], 'CSP oder fehlende Dateien');
});

test('opening the set link twice consumes nothing, the second POST shows the friendly 410', async () => {
  const { seite, probleme } = await neueSeite();
  await linkAnfordern(seite, app.url, 'p.schmitt@example.org');
  await seite.goto(`${app.url}?r=postfach`);
  const link = await seite.locator('.app-mail', { hasText: 'p.schmitt@example.org' }).first().locator('a').getAttribute('href');
  for (let i = 0; i < 2; i++) {
    assert.equal((await seite.goto(link)).status(), 200);
    assert.ok(await seite.getByRole('button', { name: 'Passwort speichern und anmelden' }).isVisible());
  }
  const zweiter = await neueSeite();
  await zweiter.seite.goto(link);
  for (const s of [seite, zweiter.seite]) {
    await s.fill('#password', TESTPASSWORT);
    await s.fill('#password_repeat', TESTPASSWORT);
  }
  await seite.click('main button[type=submit]');
  await seite.waitForURL(/r=home/);
  await zweiter.seite.click('main button[type=submit]');
  assert.match(await zweiter.seite.locator('h1').innerText(), /nicht mehr gültig/);
  assert.match(await zweiter.seite.locator('main').innerText(), /gerade festgelegt/);
  assert.deepEqual(probleme, []);
});

test('the board needs the code from the mail', async () => {
  const { seite } = await neueSeite();
  await passwortSetzen(seite, app.url, KONTEN.vorstand);
  await seite.getByRole('button', { name: 'Abmelden', exact: true }).click();
  await anmeldenMitPasswort(seite, KONTEN.vorstand);
  assert.match(seite.url(), /r=login-code/);
  await codeEingeben(seite, app.url, KONTEN.vorstand);
  assert.match(seite.url(), /r=home/);
});

test('an invitation leads straight into the member area', async () => {
  const { seite } = await neueSeite();
  await anmelden(seite, app.url, KONTEN.admin);
  await seite.goto(`${app.url}?r=member&id=9`);
  await seite.getByRole('button', { name: 'Einladung senden' }).click();
  assert.match(await seite.locator('main').innerText(), /Einladung verschickt/);
  await seite.goto(`${app.url}?r=postfach`);
  const link = await seite.locator('.app-mail').filter({ hasText: 'b.krueger@example.org' }).filter({ hasText: 'Einladung' }).first().locator('a').getAttribute('href');
  const gast = await neueSeite();
  await gast.seite.goto(link);
  await gast.seite.fill('#password', TESTPASSWORT);
  await gast.seite.fill('#password_repeat', TESTPASSWORT);
  await gast.seite.click('main button[type=submit]');
  await gast.seite.waitForURL(/r=home/);
  assert.match(await gast.seite.locator('h1').innerText(), /Krüger/);
});

test('the browser keeps a hardened session cookie and logout removes it', async () => {
  const { kontext, seite } = await neueSeite();
  await anmelden(seite, app.url, KONTEN.redakteur);
  const cookie = (await kontext.cookies()).find((c) => c.name.endsWith('edg_session'));
  assert.ok(cookie, 'session cookie');
  assert.equal(cookie.httpOnly, true);
  assert.equal(cookie.sameSite, 'Lax');
  assert.equal(cookie.path, '/mitglieder/');
  await seite.getByRole('button', { name: 'Abmelden', exact: true }).click();
  await seite.waitForURL(/abgemeldet=1/);
  assert.equal((await kontext.cookies()).find((c) => c.name.endsWith('edg_session')), undefined);
});

test('without the right: 403, without login: sent to the login page', async () => {
  const { seite } = await neueSeite();
  await seite.goto(`${app.url}?r=members`);
  assert.match(seite.url(), /r=login$/);
  await anmelden(seite, app.url, KONTEN.mitglied);
  assert.equal((await seite.goto(`${app.url}?r=members`)).status(), 403);
  assert.equal((await seite.goto(`${app.url}?r=member&id=5`)).status(), 403);
});

test('the board filters members, records a handicap and downloads the CSV', async () => {
  const { seite, probleme } = await neueSeite();
  await anmelden(seite, app.url, KONTEN.vorstand);
  await seite.goto(`${app.url}?r=members`);
  await seite.fill('#q', 'berger');
  await seite.getByRole('button', { name: 'Filtern' }).click();
  assert.equal(await seite.locator('tr[data-member]').count(), 1);
  await seite.locator('tr[data-member] a').click();
  await seite.fill('#hcpi', '17,4');
  await seite.fill('#occasion', 'Testrunde');
  await seite.getByRole('button', { name: 'Eintragen', exact: true }).click();
  assert.ok(await seite.getByText('Gespeichert.').isVisible());
  await seite.goto(`${app.url}?r=members`);
  const [download] = await Promise.all([seite.waitForEvent('download'), seite.getByRole('button', { name: /CSV/ }).click()]);
  assert.match(download.suggestedFilename(), /^mitglieder-\d{4}-\d\d-\d\d\.csv$/);
  const csv = readFileSync(await download.path());
  assert.deepEqual([...csv.subarray(0, 3)], [0xef, 0xbb, 0xbf]);
  assert.match(csv.toString('utf8'), /"Berger";"A\.";"a\.berger@example\.org".*"17,4"/);
  assert.deepEqual(probleme, []);
});

test('a member changes a consent, downloads the data and moves to a new address', async () => {
  const { kontext, seite, probleme } = await neueSeite();
  await anmelden(seite, app.url, 'u.fischer@example.org');
  await seite.getByRole('link', { name: 'Meine Daten', exact: true }).click();
  const rundmail = seite.locator('li[data-consent="rundmail"]');
  await rundmail.getByRole('button').click();
  assert.match(await rundmail.innerText(), /Zurückgenommen am/);

  const [download] = await Promise.all([seite.waitForEvent('download'), seite.getByRole('button', { name: 'Datei herunterladen' }).click()]);
  const datei = readFileSync(await download.path(), 'utf8');
  assert.match(datei, /u\.fischer@example\.org/);
  assert.doesNotMatch(datei, /<script/i);

  await seite.fill('#email', 'ulla.fischer@example.org');
  await seite.fill('#email_current_password', TESTPASSWORT);
  await seite.getByRole('button', { name: 'Bestätigungslink anfordern' }).click();
  await seite.goto(`${app.url}?r=postfach`);
  const link = await seite.locator('.app-mail', { hasText: 'ulla.fischer@example.org' }).first().locator('a').getAttribute('href');
  await seite.goto(link);
  await seite.getByRole('button', { name: 'Adresse bestätigen' }).click();
  await seite.waitForURL(/geaendert=1/);
  assert.equal((await kontext.cookies()).find((c) => c.name.endsWith('edg_session')), undefined);
  await anmelden(seite, app.url, 'ulla.fischer@example.org');
  assert.deepEqual(probleme, []);
});

test('the board imports a member list and can invite the new members', async () => {
  const { seite, probleme } = await neueSeite();
  await anmelden(seite, app.url, KONTEN.vorstand);
  await seite.goto(`${app.url}?r=members-import`);
  await seite.setInputFiles('#datei', { name: 'liste.csv', mimeType: 'text/csv',
    buffer: Buffer.from('﻿Vorname;Nachname;E-Mail;Handicap;Eintrittsjahr\nGerda;Grün;gerda.gruen@example.org;22,5;2018\n') });
  await seite.getByRole('button', { name: 'Datei prüfen' }).click();
  await seite.waitForURL(/batch=/);
  assert.match(await seite.locator('main').innerText(), /Grün/);
  await seite.getByRole('button', { name: '1 Mitglieder anlegen' }).click();
  assert.match(await seite.locator('main').innerText(), /1 Mitglieder angelegt/);
  await seite.getByRole('link', { name: 'Jetzt einladen' }).click();
  assert.match(await seite.locator('main').innerText(), /Grün, Gerda/);
  assert.deepEqual(probleme, []);
});

test('a message to members carries a link that unsubscribes without login', async () => {
  const { seite } = await neueSeite();
  await anmelden(seite, app.url, KONTEN.admin);
  await seite.goto(`${app.url}?r=message-new`);
  await seite.fill('#subject', 'Platzpflege am Samstag');
  await seite.fill('#body', 'Wer hilft mit?');
  await seite.getByRole('button', { name: 'Vorschau zeigen' }).click();
  await seite.getByRole('button', { name: /Jetzt an \d+ Mitglieder senden/ }).click();
  assert.match(await seite.locator('main').innerText(), /Die Nachricht ging an \d+ Mitglieder/);
  await seite.goto(`${app.url}?r=postfach`);
  const link = await seite.locator('.app-mail').filter({ hasText: 'Platzpflege am Samstag' }).filter({ hasText: 'k.roth@example.org' })
    .first().locator('a').last().getAttribute('href');
  const gast = await neueSeite();
  await gast.seite.goto(link);
  await gast.seite.getByRole('button', { name: 'Rundmails abbestellen' }).click();
  assert.match(await gast.seite.locator('main').innerText(), /keine Rundmails mehr/);
});

test('a member chooses colors, a motif and an own photo', async () => {
  const { seite, probleme } = await neueSeite();
  await anmelden(seite, app.url, 'd.keller@example.org');
  await farbprofil(seite, app.url, 'modern');
  assert.equal(await seite.locator('html').getAttribute('data-profil'), 'modern');
  const kopf = await seite.locator('.topnav').evaluate((el) => getComputedStyle(el).backgroundColor);
  assert.equal(kopf, 'rgb(11, 59, 60)', 'Kopfzeile im Profil Modern');
  await seite.locator('label.app-motiv', { hasText: 'Fahne' }).click();
  await seite.getByRole('button', { name: 'Motiv speichern' }).click();
  assert.equal(await seite.locator('.app-kopf svg[data-motiv="fahne"]').count(), 1);
  await seite.setInputFiles('#foto', TESTFOTO);
  await seite.getByRole('button', { name: 'Foto hochladen' }).click();
  const bild = seite.locator('.app-kopf img.app-avatar');
  assert.equal(await bild.evaluate((img) => img.complete && img.naturalWidth), 256);
  assert.deepEqual(probleme, [], 'CSP oder fehlende Dateien');
});

test('an organizer hands in a post with a photo, an editor publishes it, offline hides the photo', async () => {
  const leitung = await neueSeite();
  await anmelden(leitung.seite, app.url, KONTEN.spielfuehrer);
  const tag = new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10);
  await leitung.seite.goto(`${app.url}?r=tournament-edit`);
  for (const [feld, wert] of [['#name', 'Beitragsturnier'], ['#play_date', tag], ['#venue', 'Testplatz'], ['#capacity', '4'], ['#deadline_on', tag]]) await leitung.seite.fill(feld, wert);
  await leitung.seite.getByRole('button', { name: 'Turnier speichern' }).click();
  await leitung.seite.waitForURL(/r=tournament&id=\d+/);
  await leitung.seite.selectOption('#organizer', { label: 'Berger, A.' });
  await leitung.seite.getByRole('button', { name: 'Hinzufügen' }).click();
  await leitung.seite.waitForLoadState('load');

  const autor = await neueSeite();
  await anmelden(autor.seite, app.url, KONTEN.mitglied);
  await autor.seite.goto(`${app.url}?r=post-edit`);
  await autor.seite.fill('#title', 'Bericht vom Beitragsturnier');
  await autor.seite.fill('#body', 'Es war ein schöner Tag.');
  await autor.seite.selectOption('#tournament_id', { label: await autor.seite.locator('#tournament_id option', { hasText: 'Beitragsturnier' }).innerText() });
  await autor.seite.setInputFiles('#foto', TESTFOTO);
  await autor.seite.getByRole('button', { name: 'Foto hochladen' }).click();
  await autor.seite.waitForURL(/r=post-edit&id=\d+/);
  const id = new URL(autor.seite.url()).searchParams.get('id');
  await autor.seite.locator('input[name^="alt["]').fill('Ein roter Punkt');
  await autor.seite.locator('input[name^="einverstanden["]').check();
  await autor.seite.getByRole('button', { name: 'Zur Freigabe senden' }).click();
  await autor.seite.waitForURL(/ok=eingereicht/);

  const gast = await neueSeite();
  assert.equal((await gast.seite.goto(`${app.url}?r=news-post&id=${id}`)).status(), 404, 'not public while waiting');

  const redaktion = await neueSeite();
  await anmelden(redaktion.seite, app.url, KONTEN.redakteur);
  await redaktion.seite.goto(`${app.url}?r=post-preview&id=${id}`);
  await redaktion.seite.getByRole('button', { name: 'Freigeben und veröffentlichen' }).click();
  await redaktion.seite.waitForURL(/ok=veroeffentlicht/);

  await gast.seite.goto(`${app.url}?r=news-post&id=${id}`);
  const bild = gast.seite.locator('figure img');
  await bild.waitFor();
  await bild.scrollIntoViewIfNeeded();
  await gast.seite.waitForFunction(() => document.querySelector('figure img')?.complete);
  assert.ok(await bild.evaluate((b) => b.naturalWidth > 0), 'the photo loads under the real Content Security Policy');
  assert.deepEqual(await gast.kontext.cookies(), [], 'no cookie for visitors');
  const adresse = await bild.evaluate((b) => b.src);
  assert.deepEqual(gast.probleme, []);

  await redaktion.seite.goto(`${app.url}?r=post-preview&id=${id}`);
  await redaktion.seite.getByRole('button', { name: 'Offline nehmen' }).click();
  await redaktion.seite.waitForURL(/ok=offline/);
  assert.equal((await gast.kontext.request.get(adresse)).status(), 404, 'the address of the photo is dead');
});

test('motif names are not cut off on narrow phones', async () => {
  for (const width of [320, 390]) {
    const kontext = await browser.newContext({ viewport: { width, height: 900 } });
    const seite = await kontext.newPage();
    await anmelden(seite, app.url, 'r.maurer@example.org');
    await seite.goto(`${app.url}?r=profile`);
    const abgeschnitten = await seite.locator('.app-motiv span').evaluateAll((els) => els
      .filter((e) => e.scrollWidth > e.clientWidth + 1 || e.getBoundingClientRect().right > e.closest('label').getBoundingClientRect().right)
      .map((e) => e.textContent));
    assert.deepEqual(abgeschnitten, [], `${width}px`);
    await kontext.close();
  }
});

test('review: the focus ring is visible in the dark scheme', async () => {
  const kontext = await browser.newContext({ colorScheme: 'dark' });
  const seite = await kontext.newPage();
  await seite.goto(`${app.url}?r=login`);
  await seite.keyboard.press('Tab');
  await seite.locator('#email').focus();
  const farbe = await seite.locator('#email').evaluate((el) => getComputedStyle(el).outlineColor);
  assert.equal(farbe, 'rgb(245, 197, 24)', 'Fokusring im Dunkelmodus in Gold');
  await kontext.close();
});

// Pfad zum echten Starterlisten-Tool (eigenes Projekt, nie ins Repository kopieren); ohne Pfad übersprungen.
test('the starter CSV imports into the real starter list tool', { skip: !process.env.STARTERLISTEN_TOOL }, async () => {
  const { seite } = await neueSeite();
  await anmelden(seite, app.url, KONTEN.spielfuehrer);
  await seite.goto(`${app.url}?r=tournament-edit`);
  await seite.fill('#name', 'Teststart');
  await seite.fill('#play_date', '2027-05-01');
  await seite.fill('#venue', 'Testplatz');
  await seite.fill('#capacity', '2');
  await seite.fill('#deadline_on', '2027-04-25');
  await seite.selectOption('#status', 'offen');
  await seite.getByRole('button', { name: 'Turnier speichern' }).click();
  await seite.waitForURL(/r=tournament&id=\d+/);
  const turnier = seite.url();
  for (const email of ['p.schmitt@example.org', 'r.maurer@example.org']) {
    const m = await neueSeite();
    await anmelden(m.seite, app.url, email);
    await m.seite.goto(`${app.url}?r=my-tournaments`);
    await m.seite.locator('article', { hasText: 'Teststart' }).getByRole('button', { name: /^Anmelden/ }).click();
    await m.seite.waitForURL(/ok=platz/);
  }
  await seite.goto(turnier);
  const [download] = await Promise.all([seite.waitForEvent('download'), seite.getByRole('button', { name: 'Starterliste als CSV herunterladen' }).click()]);
  const csv = readFileSync(await download.path());
  const tool = await (await browser.newContext()).newPage();
  await tool.goto(pathToFileURL(process.env.STARTERLISTEN_TOOL).href);
  await tool.setInputFiles('#player-file', { name: 'starterliste.csv', mimeType: 'text/csv', buffer: csv });
  await tool.click('#import-players-btn');
  // the tool reads the file asynchronously and reports in #import-players-status
  await tool.waitForFunction(() => document.getElementById('import-players-status').textContent.trim() !== '', null, { timeout: 5000 });
  const meldung = await tool.locator('#import-players-status').innerText();
  assert.equal(await tool.locator('#pool-count').innerText(), '2', meldung);
  const pool = await tool.locator('#pool-list').innerText();
  assert.match(pool, /Schmitt, P\./);
  assert.match(pool, /Maurer, R\./);
  await tool.context().close();
});

test('with mail switched off there is no mailbox', async () => {
  const aus = mkdtempSync(join(PROJECT, 'build', 'daten-'));
  await app.close();
  const stumm = await appStarten({ web, daten: aus, port: 4413, mailMode: 'off' });
  try {
    assert.equal((await fetch(`${stumm.url}?r=postfach`)).status, 404);
    const { seite } = await neueSeite();
    await linkAnfordern(seite, stumm.url, KONTEN.mitglied);
  } finally {
    await stumm.close();
    rmSync(aus, { recursive: true, force: true });
    app = { close: async () => {} };
  }
});
