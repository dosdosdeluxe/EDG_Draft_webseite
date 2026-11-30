// Der Mitglieder-Prototyp auf dem eigenen Rechner, mit erfundenen Daten.
//
//   npm run app            baut die Seite und startet http://127.0.0.1:8081/mitglieder/index.php
//
// Mit installiertem PHP läuft "php -S" (Loopback). Ohne PHP übernimmt eine kleine
// Brücke zu PHP WebAssembly (PHP_WASM_DIR, siehe README). Sie steht für den
// Dev-Passwortschutz ein, indem sie REMOTE_USER setzt. .htaccess wertet keiner
// von beiden aus.
import { execSync, spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { cpSync, existsSync, mkdirSync, readFileSync, realpathSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join, normalize, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { appPacken } from '../app-package.mjs';
import { relativeAdressen } from '../relative-pfade.mjs';
import { bootPhp, PROJECT } from './php-wasm-runtime.mjs';

const TYPEN = {
  '.html': 'text/html; charset=utf-8', '.css': 'text/css', '.png': 'image/png', '.jpg': 'image/jpeg',
  '.svg': 'image/svg+xml', '.woff2': 'font/woff2', '.json': 'application/json', '.webmanifest': 'application/manifest+json',
  '.ics': 'text/calendar', '.txt': 'text/plain; charset=utf-8', '.xml': 'application/xml',
};

/** Baut die Website als Entwurf und setzt die App daneben, wie im Entwurfspaket. */
export function webOrdnerBauen(ziel = join(PROJECT, 'build', 'web')) {
  const env = { ...process.env, NOINDEX: '1', PROTOTYP: '1', BASE_PATH: '/' };
  execSync('npx astro build', { cwd: PROJECT, env, stdio: ['ignore', 'ignore', 'inherit'] });
  rmSync(ziel, { recursive: true, force: true });
  cpSync(join(PROJECT, 'dist'), ziel, { recursive: true });
  relativeAdressen(ziel);
  appPacken(join(ziel, 'mitglieder'));
  return ziel;
}

const phpString = (text) => `'${text.replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;

/** Legt Konfiguration und Datenbankplatz an und verweist die App darauf. */
function einrichten(web, daten, port, mailMode, adminMail) {
  mkdirSync(daten, { recursive: true });
  const config = join(daten, 'config.php');
  if (!existsSync(config)) {
    writeFileSync(config, `<?php
return [
    'environment' => 'prototype',
    'base_url' => 'http://127.0.0.1:${port}/mitglieder/index.php',
    'secret' => '${randomBytes(32).toString('base64url')}',
    'db_path' => __DIR__ . '/.ht-edg.sqlite',
    'mail' => ['mode' => ${phpString(mailMode)}, 'from' => 'prototyp@example.org', 'real_only_to' => ''],
    'bootstrap_admin_email' => ${phpString(adminMail)},
];
`);
  }
  writeFileSync(join(web, 'mitglieder', 'private-path.php'), `<?php return ${phpString(realpathSync(daten))};\n`);
}

async function wasmServer(web, port) {
  const php = await bootPhp();
  let kette = Promise.resolve(); // eine PHP-Instanz, eine Anfrage zur Zeit
  const server = createServer((req, res) => {
    const teile = [];
    req.on('data', (c) => teile.push(c));
    req.on('end', () => {
      kette = kette.then(() => antworten(req, res, Buffer.concat(teile))).catch((e) => {
        console.error(e);
        if (!res.headersSent) res.writeHead(500);
        res.end();
      });
    });
  });

  async function antworten(req, res, body) {
    const url = new URL(req.url, `http://127.0.0.1:${port}`);
    const pfad = normalize(decodeURIComponent(url.pathname));
    if (pfad === '/mitglieder/index.php') {
      const ergebnis = await php.run({
        scriptPath: join(web, 'mitglieder', 'index.php'),
        relativeUri: url.pathname + url.search,
        method: req.method,
        headers: req.headers,
        body: new Uint8Array(body),
        $_SERVER: { REMOTE_USER: 'local-dev', REMOTE_ADDR: '127.0.0.1' },
      });
      if (ergebnis.errors) console.error(ergebnis.errors);
      for (const [name, werte] of Object.entries(ergebnis.headers)) {
        if (name !== 'x-powered-by') res.setHeader(name, werte.length === 1 ? werte[0] : werte);
      }
      res.writeHead(ergebnis.httpStatusCode);
      return res.end(Buffer.from(ergebnis.bytes));
    }
    // wie auf dem Server: Internes und PHP-Dateien gibt es nicht als Datei
    let datei = join(web, pfad);
    const gesperrt = !datei.startsWith(web + sep) || /\/mitglieder\/(intern\/|private-path)|\.php$|\/\.ht/.test(pfad);
    if (!gesperrt && existsSync(datei) && statSync(datei).isDirectory()) datei = join(datei, 'index.html');
    if (gesperrt || !existsSync(datei) || statSync(datei).isDirectory()) {
      res.writeHead(gesperrt ? 403 : 404);
      return res.end();
    }
    res.writeHead(200, { 'Content-Type': TYPEN[extname(datei)] || 'application/octet-stream' });
    res.end(readFileSync(datei));
  }

  await new Promise((ok, fehler) => server.once('error', fehler).listen(port, '127.0.0.1', ok));
  return async () => {
    await new Promise((ok) => { server.close(ok); server.closeAllConnections(); });
    php.exit(); // sonst hält die WebAssembly-Laufzeit den Prozess offen
  };
}

async function phpServer(web, port) {
  const kind = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', web], { stdio: 'ignore' });
  for (let i = 0; i < 100; i++) {
    try { await fetch(`http://127.0.0.1:${port}/robots.txt`); return () => kind.kill(); } catch {}
    await new Promise((r) => setTimeout(r, 100));
  }
  kind.kill();
  throw new Error('php -S startet nicht');
}

/** @returns {Promise<{url: string, close: () => void}>} */
export async function appStarten({ web, daten, port = 8081, mailMode = 'mailbox', adminMail = '' }) {
  einrichten(web, daten, port, mailMode, adminMail);
  const wasm = Boolean(process.env.PHP_WASM_DIR);
  if (!wasm && spawnSync('php', ['-v'], { stdio: 'ignore' }).status !== 0) {
    throw new Error('Kein PHP gefunden. Entweder PHP installieren oder PHP_WASM_DIR setzen (siehe README).');
  }
  const close = await (wasm ? wasmServer : phpServer)(web, port);
  return { url: `http://127.0.0.1:${port}/mitglieder/index.php`, close };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const web = webOrdnerBauen();
  const daten = join(PROJECT, 'var', 'edg-privat');
  const { url } = await appStarten({ web, daten });
  console.log(`Prototyp läuft: ${url}\nTestkonten: h.wagner@example.org (Admin), k.petersen@example.org (Vorstand), a.berger@example.org (Mitglied)\nDaten und Konfiguration: var/edg-privat/ (Ordner löschen setzt alles zurück)\nBeenden mit Strg+C`);
}
