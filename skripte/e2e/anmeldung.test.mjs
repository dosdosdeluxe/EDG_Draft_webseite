// Der Prototyp in einem echten Browser, mit eingeschalteter Content Security Policy.
//   npm run app:e2e
import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright';
import { appStarten, webOrdnerBauen } from '../app-local.mjs';
import { anfordern, anmelden, KONTEN } from '../app-pages.mjs';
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

test('opening the link twice consumes nothing, then the POST works and a replay fails', async () => {
  const { seite, probleme } = await neueSeite();
  await anfordern(seite, app.url, KONTEN.mitglied);
  await seite.goto(`${app.url}?r=postfach`);
  const link = await seite.locator('.app-mail', { hasText: KONTEN.mitglied }).first().locator('a').getAttribute('href');
  for (let i = 0; i < 2; i++) {
    assert.equal((await seite.goto(link)).status(), 200);
    assert.ok(await seite.getByRole('button', { name: 'Jetzt anmelden' }).isVisible());
  }
  const zweiter = await neueSeite();
  await zweiter.seite.goto(link);
  await seite.getByRole('button', { name: 'Jetzt anmelden' }).click();
  await seite.waitForURL(/r=home/);
  assert.match(await seite.locator('h1').innerText(), /Berger/);
  await zweiter.seite.getByRole('button', { name: 'Jetzt anmelden' }).click();
  assert.match(await zweiter.seite.locator('h1').innerText(), /nicht mehr gültig/);
  assert.deepEqual(probleme, [], 'CSP oder fehlende Dateien');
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

test('login with the six digit code', async () => {
  const { seite } = await neueSeite();
  await anfordern(seite, app.url, KONTEN.spielfuehrer);
  const postfach = await seite.context().newPage();
  await postfach.goto(`${app.url}?r=postfach`);
  const text = await postfach.locator('.app-mail', { hasText: KONTEN.spielfuehrer }).first().innerText();
  await seite.fill('#code', text.match(/^\s*(\d{6})\s*$/m)[1]);
  await seite.getByRole('button', { name: 'Anmelden' }).click();
  await seite.waitForURL(/r=home/);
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

test('with mail switched off there is no mailbox', async () => {
  const aus = mkdtempSync(join(PROJECT, 'build', 'daten-'));
  await app.close();
  const stumm = await appStarten({ web, daten: aus, port: 4413, mailMode: 'off' });
  try {
    assert.equal((await fetch(`${stumm.url}?r=postfach`)).status, 404);
    const { seite } = await neueSeite();
    await anfordern(seite, stumm.url, KONTEN.mitglied);
  } finally {
    await stumm.close();
    rmSync(aus, { recursive: true, force: true });
    app = { close: async () => {} };
  }
});
