// `npm run contract`: records every listed route's Inertia payload. See scripts/contract/run.mjs.
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';

import { defineSmokeConfig, REPO_ROOT } from './harness.mjs';

// The seed is relative to today, so every PHP process of the run gets a frozen clock.
const iniDir = path.join(REPO_ROOT, 'test-results/contract-php');
mkdirSync(iniDir, { recursive: true });
writeFileSync(
    path.join(iniDir, 'freeze.ini'),
    `auto_prepend_file=${path.join(REPO_ROOT, 'scripts/contract/php/freeze.php')}\n`,
);

export default defineSmokeConfig({
    name: 'contract',
    port: 8766,
    database: 'ghar_smoke_contract',
    overrides: {
        // File sessions age by file mtime, which a frozen clock would make "expired".
        SESSION_DRIVER: 'database',
        PHP_INI_SCAN_DIR: `:${iniDir}`,
        // Same placeholders as the smoke run, so the pages render the same way.
        VAPID_SUBJECT: 'mailto:smoke@example.test',
        VAPID_PRIVATE_KEY: 'smoke-private-key-placeholder',
        PHOTON_URL: 'http://127.0.0.1:9',
        MAP_TILES_URL: 'http://127.0.0.1:9',
    },
});
