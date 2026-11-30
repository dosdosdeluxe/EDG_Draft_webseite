// Runs a PHP script with the system PHP, or with PHP WebAssembly if there is none.
//   node skripte/php.mjs app/tests/run.php
// PHP_WASM_DIR: folder in which "npm install @php-wasm/cli@3.1.66" was run.
// PHP: version for the WebAssembly build, e.g. PHP=8.0
import { spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const args = process.argv.slice(2);
const hasNative = spawnSync('php', ['-v'], { stdio: 'ignore' }).status === 0;
const wasm = process.env.PHP_WASM_DIR && existsSync(join(process.env.PHP_WASM_DIR, 'node_modules/@php-wasm/node'));
const wasmCli = join(dirname(fileURLToPath(import.meta.url)), 'php-wasm-cli.mjs');

let result;
if (wasm) result = spawnSync(process.execPath, [wasmCli, ...args], { stdio: 'inherit' });
else if (hasNative) result = spawnSync('php', args, { stdio: 'inherit' });
else {
  console.error('Kein PHP gefunden. Entweder PHP installieren oder PHP_WASM_DIR setzen (siehe README).');
  process.exit(2);
}
process.exit(result.status ?? 1);
