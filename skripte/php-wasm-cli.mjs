// Like "php script.php args", but with a trustworthy exit code (the packaged CLI always returns 0).
import { realpathSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { bootPhp } from './php-wasm-runtime.mjs';

const [script, ...args] = process.argv.slice(2);
const php = await bootPhp();
const wrapper = join(realpathSync(tmpdir()), `edg-cli-${process.pid}.php`);
const argv = [resolve(script), ...args].map((a) => `base64_decode('${Buffer.from(a).toString('base64')}')`);
writeFileSync(wrapper, `<?php $argv = [${argv.join(',')}]; $argc = count($argv); require $argv[0];`);
try {
  const result = await php.runStream({ scriptPath: wrapper });
  const pipe = (stream, target) => stream.pipeTo(new WritableStream({ write: (c) => { target.write(c); } }));
  await Promise.all([pipe(result.stdout, process.stdout), pipe(result.stderr, process.stderr)]);
  process.exitCode = await result.exitCode;
} finally {
  rmSync(wrapper, { force: true });
}
setImmediate(() => process.exit(process.exitCode));
