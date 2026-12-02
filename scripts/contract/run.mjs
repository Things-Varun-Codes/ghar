#!/usr/bin/env node
// `npm run contract` rewrites tests/contract/ from the seeded app; `--check` records into a
// temp directory instead and exits non-zero if it differs from the committed files.

import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(
    path.dirname(fileURLToPath(import.meta.url)),
    '../..',
);
const GOLDEN = path.join(ROOT, 'tests/contract');
const check = process.argv.includes('--check');
const out = check ? mkdtempSync(path.join(tmpdir(), 'contract-')) : GOLDEN;

if (!check) {
    rmSync(out, { recursive: true, force: true });
}

mkdirSync(out, { recursive: true });

const table = JSON.parse(
    execFileSync('php', ['artisan', 'route:list', '--json'], {
        cwd: ROOT,
        encoding: 'utf8',
        // The smoke server's environment: local also lists the Inertia devtools routes.
        env: { ...process.env, APP_ENV: 'testing' },
        maxBuffer: 64 * 1024 * 1024,
    }),
)
    .map(({ name, method, uri }) => ({ name, method, uri }))
    .sort((a, b) =>
        `${a.uri} ${a.method}`.localeCompare(`${b.uri} ${b.method}`),
    );

writeFileSync(
    path.join(out, 'routes.json'),
    JSON.stringify(table, null, 2) + '\n',
);

execFileSync(
    'npx',
    ['playwright', 'test', '-c', 'scripts/smoke/contract.config.mjs'],
    { cwd: ROOT, stdio: 'inherit', env: { ...process.env, CONTRACT_OUT: out } },
);

if (check) {
    try {
        execFileSync('diff', ['-r', '-u', GOLDEN, out], { stdio: 'inherit' });
        console.log('contract: unchanged');
    } catch {
        console.error(
            'contract: the backend no longer matches tests/contract/',
        );
        process.exitCode = 1;
    } finally {
        rmSync(out, { recursive: true, force: true });
    }
}
