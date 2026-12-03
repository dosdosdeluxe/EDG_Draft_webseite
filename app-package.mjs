// Stellt den Ordner "mitglieder/" zusammen, lokal und für den Upload derselbe.
// Voraussetzung: vorher "astro build" (erzeugt build/app-rahmen/).
import { cpSync, existsSync, mkdirSync, readdirSync, rmSync, statSync, writeFileSync, readFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { RAHMEN } from './app-rahmen.mjs';

const PROJEKT = dirname(fileURLToPath(import.meta.url));
const APP = join(PROJEKT, 'app');

// Gesperrt für alle. Bewusst ohne "Require all granted" und "Satisfy Any":
// beides würde den Passwortschutz des Dev-Bereichs aufheben.
const GESPERRT = `<IfModule mod_authz_core.c>
  Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
  Order allow,deny
  Deny from all
</IfModule>
`;

function alleDateien(ordner) {
  return readdirSync(ordner).flatMap((e) => {
    const voll = join(ordner, e);
    return statSync(voll).isDirectory() ? alleDateien(voll) : [voll];
  });
}

/** Was nie in ein Paket gehört. Gibt die Fundstellen zurück. */
export function verbotenes(ordner) {
  return alleDateien(ordner)
    .map((f) => relative(ordner, f))
    .filter((f) => /(^|\/)(tests|tools|edg-privat|var)\/|(^|\/)(config(\.example)?\.php|private-path\.php|probe\.php|\.htpasswd)$|\.sqlite|\.ht-edg/.test(f));
}

export function appPacken(ziel) {
  if (!existsSync(join(RAHMEN, 'frame.html'))) throw new Error('build/app-rahmen/ fehlt: zuerst bauen');
  rmSync(ziel, { recursive: true, force: true });
  mkdirSync(ziel, { recursive: true });
  for (const datei of ['index.php', '.htaccess']) cpSync(join(APP, 'public', datei), join(ziel, datei));
  cpSync(join(RAHMEN, 'assets'), join(ziel, 'assets'), { recursive: true });
  const intern = join(ziel, 'intern');
  for (const teil of ['src', 'templates', 'migrations', 'seed', 'starterliste']) cpSync(join(APP, teil), join(intern, teil), { recursive: true });
  cpSync(join(RAHMEN, 'frame.html'), join(intern, 'templates', 'frame.html'));
  // die erfundenen Testmitglieder
  cpSync(join(PROJEKT, 'src', 'data', 'mitglieder.json'), join(intern, 'seed', 'mitglieder.json'));
  writeFileSync(join(intern, '.htaccess'), GESPERRT);

  const funde = verbotenes(ziel);
  if (funde.length) throw new Error(`App-Paket enthält Verbotenes: ${funde.join(', ')}`);
  for (const f of alleDateien(ziel).filter((f) => f.endsWith('.htaccess'))) {
    if (/^\s*(Require all granted|Satisfy\s+Any)/im.test(readFileSync(f, 'utf8'))) {
      throw new Error(`${f} würde den Dev-Passwortschutz aufheben`);
    }
  }
  return alleDateien(ziel).length;
}
