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

export async function anfordern(seite, url, email) {
  await seite.goto(`${url}?r=login`);
  await seite.fill('#email', email);
  await seite.click('button[type=submit]');
  await seite.waitForURL(/r=login-code/);
}

/** Anmeldung über den neuesten Link im Testpostfach. */
export async function anmelden(seite, url, email) {
  await anfordern(seite, url, email);
  await seite.goto(`${url}?r=postfach`);
  await seite.locator('.app-mail', { hasText: email }).first().locator('a').click();
  await seite.click('text=Jetzt anmelden >> nth=-1');
  await seite.waitForURL(/r=home/);
}

/** Absenden ohne die Prüfung des Browsers, damit die Fehlermeldung vom Server kommt. */
async function ungeprueftSenden(seite, knopf) {
  await knopf.evaluate((b) => { b.form.noValidate = true; });
  await knopf.click();
  await seite.waitForLoadState('load');
}

async function ansichten(neueSeite, url, besuche) {
  let s = await neueSeite();
  await s.goto(`${url}?r=login`); await besuche(s, 'anonym: Anmeldung');
  await s.fill('#email', 'keine-adresse');
  await ungeprueftSenden(s, s.locator('main button[type=submit]'));
  await besuche(s, 'anonym: ungültige Adresse');
  await anfordern(s, url, 'niemand@example.org'); await besuche(s, 'anonym: Code-Seite');
  await s.fill('#code', '000000'); await s.click('main button[type=submit]'); await besuche(s, 'anonym: falscher Code');
  await anfordern(s, url, KONTEN.mitglied);
  await s.goto(`${url}?r=postfach`); await besuche(s, 'anonym: Testpostfach');
  await s.locator('.app-mail a').first().click(); await besuche(s, 'anonym: Link-Seite');
  await s.goto(`${url}?r=login-link&t=falsch`); await besuche(s, 'anonym: ungültiger Link');
  await s.goto(`${url}?r=gibtsnicht`); await besuche(s, 'anonym: 404');

  for (const rolle of ['mitglied', 'redakteur', 'spielfuehrer']) {
    s = await neueSeite();
    await anmelden(s, url, KONTEN[rolle]); await besuche(s, `${rolle}: Mein Bereich`);
    await s.goto(`${url}?r=members`); await besuche(s, `${rolle}: kein Zugriff`);
  }
  await s.click('.app-nav button'); await besuche(s, 'abgemeldet');

  // Profil; die Adressänderung zuletzt, sie beendet die Anmeldung
  s = await neueSeite();
  await anmelden(s, url, 'r.neumann@example.org');
  await s.goto(`${url}?r=profile`); await besuche(s, 'profil: Übersicht');
  await s.getByRole('button', { name: /^Zurücknehmen/ }).first().click(); await besuche(s, 'profil: Einwilligung geändert');
  await s.fill('#first_name', '');
  await ungeprueftSenden(s, s.getByRole('button', { name: 'Änderungen speichern' }));
  await besuche(s, 'profil: Fehler');
  await s.goto(`${url}?r=profile`);
  await s.fill('#email', 'neu.neumann@example.org');
  await s.getByRole('button', { name: 'Bestätigungslink anfordern' }).click(); await besuche(s, 'profil: Link angefordert');
  await s.goto(`${url}?r=postfach`);
  await s.locator('.app-mail', { hasText: 'neu.neumann@example.org' }).first().locator('a').click();
  await besuche(s, 'adresse: Bestätigungsseite');
  await s.getByRole('button', { name: 'Adresse bestätigen' }).click(); await besuche(s, 'adresse: geändert');
  await s.goto(`${url}?r=email-confirm&t=falsch`); await besuche(s, 'adresse: ungültiger Link');

  s = await neueSeite();
  await anmelden(s, url, KONTEN.vorstand); await besuche(s, 'vorstand: Mein Bereich');
  await s.goto(`${url}?r=members`); await besuche(s, 'vorstand: Mitgliederliste');
  await s.goto(`${url}?r=members&q=gibtesnicht&band=bis18`); await besuche(s, 'vorstand: leerer Filter');
  await s.goto(`${url}?r=member&id=5`); await besuche(s, 'vorstand: Admin ansehen (gesperrte Felder)');
  await s.goto(`${url}?r=member&id=3`); await besuche(s, 'vorstand: Detail');
  await s.fill('#email', 'echt@anbieter.test'); await s.click('text=Speichern'); await besuche(s, 'vorstand: Fehler beim Speichern');
  await s.goto(`${url}?r=member&id=3`);
  await s.fill('#phone', '0170 5550000'); await s.click('text=Speichern'); await besuche(s, 'vorstand: gespeichert');
  await s.goto(`${url}?r=member&id=9999`); await besuche(s, 'vorstand: unbekanntes Mitglied');

  s = await neueSeite();
  await anmelden(s, url, KONTEN.admin);
  await s.goto(`${url}?r=member&id=13`); await besuche(s, 'admin: Detail mit Rollenwahl');
  await s.selectOption('#role', 'mitglied'); await s.click('text=Rolle ändern');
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
      const routen = [...readFileSync(join(PROJECT, 'app/src/routes.php'), 'utf8').matchAll(/'GET ([a-z-]+)'/g)].map((m) => m[1]);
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
