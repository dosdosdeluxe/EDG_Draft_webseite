// Boots PHP WebAssembly from PHP_WASM_DIR with the project folder and the temp folder mounted.
import { createRequire } from 'node:module';
import { realpathSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

export const PROJECT = realpathSync(join(dirname(fileURLToPath(import.meta.url)), '..'));

export async function bootPhp({ version = process.env.PHP || '8.5', mounts = [] } = {}) {
  const load = createRequire(join(process.env.PHP_WASM_DIR, 'package.json'));
  const from = (name) => import(pathToFileURL(load.resolve(name)).href);
  const { loadNodeRuntime, createNodeFsMountHandler } = await from('@php-wasm/node');
  const { PHP } = await from('@php-wasm/universal');
  const php = new PHP(await loadNodeRuntime(version, { emscriptenOptions: { processId: process.pid } }));
  for (const dir of new Set([PROJECT, realpathSync(tmpdir()), ...mounts])) {
    php.mkdir(dir);
    await php.mount(dir, createNodeFsMountHandler(dir));
  }
  php.chdir(PROJECT);
  return php;
}
