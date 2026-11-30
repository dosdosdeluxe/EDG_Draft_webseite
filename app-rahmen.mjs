// Macht aus der gebauten Seite dist/app-rahmen/ den Rahmen des Mitglieder-Prototyps:
//   build/app-rahmen/frame.html   HTML mit {{TITLE}} und {{CONTENT}}
//   build/app-rahmen/assets/      Stylesheets und Schriften
// Die Seite selbst wird aus dist/ entfernt: Sie gehört in keine Veröffentlichung.
//
// Die App liegt als Unterordner "mitglieder/" neben der Website. Eigene Dateien
// holt sie aus assets/, alles andere liegt eine Ebene höher (../).

import { cpSync, existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const PROJEKT = dirname(fileURLToPath(import.meta.url));
export const RAHMEN = join(PROJEKT, 'build', 'app-rahmen');

export function rahmenSchreiben(dist, basis = '/', ziel = RAHMEN) {
  const quelle = join(dist, 'app-rahmen');
  const wurzel = basis.replace(/\/*$/, '/');
  const assets = join(ziel, 'assets');
  rmSync(ziel, { recursive: true, force: true });
  mkdirSync(assets, { recursive: true });

  const ohneBasis = (adresse) => (adresse.startsWith(wurzel) ? adresse.slice(wurzel.length) : adresse.slice(1));

  // Stylesheet samt der darin genannten Schriften mitnehmen.
  const cssUebernehmen = (datei) => {
    const css = readFileSync(join(dist, datei), 'utf8').replace(/url\((['"]?)(\/[^)'"]+)\1\)/g, (_, __, adresse) => {
      const rest = ohneBasis(adresse);
      if (!rest.startsWith('assets/')) return `url(../../${rest})`;
      cpSync(join(dist, rest), join(assets, basename(rest)));
      return `url(${basename(rest)})`;
    });
    writeFileSync(join(assets, basename(datei)), css);
  };

  const html = readFileSync(join(quelle, 'index.html'), 'utf8')
    .replace(/(href|src|action)="(\/[^"/][^"]*|\/)"/g, (_, attribut, adresse) => {
      let rest = ohneBasis(adresse);
      if (rest.startsWith('assets/')) {
        cssUebernehmen(rest);
        return `${attribut}="assets/${basename(rest)}"`;
      }
      if (rest === '' || rest.endsWith('/')) rest += 'index.html';
      return `${attribut}="../${rest}"`;
    })
    // Hintergrundbilder in eingebetteten Styles
    .replace(/url\((['"]?)\/([^)'"]+)\1\)/g, (_, anf, adresse) => `url(${anf}../${ohneBasis('/' + adresse)}${anf})`);

  for (const marke of ['{{TITLE}}', '{{CONTENT}}']) {
    if (!html.includes(marke)) throw new Error(`app-rahmen: ${marke} fehlt in der Rahmenseite`);
  }
  if (/<script/i.test(html)) throw new Error('app-rahmen: die Rahmenseite enthält JavaScript');
  writeFileSync(join(ziel, 'frame.html'), html);
  rmSync(quelle, { recursive: true });
}

/** Astro-Integration, siehe astro.config.mjs */
export function appRahmen() {
  let base = '/';
  return {
    name: 'app-rahmen',
    hooks: {
      'astro:config:done': ({ config }) => { base = config.base; },
      'astro:build:done': ({ dir }) => {
        const dist = fileURLToPath(dir);
        if (existsSync(join(dist, 'app-rahmen'))) rahmenSchreiben(dist, base);
      },
    },
  };
}
