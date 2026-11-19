// Runs the shared drop odds cases against public/assets/wiki/drop-odds.js: node tests/Unit/drop-odds.test.mjs
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire(import.meta.url);
const { oneIn, format } = require('../../public/assets/wiki/drop-odds.js');
const { cases } = JSON.parse(readFileSync(new URL('./drop-odds-cases.json', import.meta.url)));

let failed = 0;
for (const [name, c] of Object.entries(cases)) {
    const got = oneIn(c.rule, c.kind, c.chance, c.rare, c.bond, c.dropRate);
    if (got !== c.oneIn) {
        failed++;
        console.error(`FAIL ${name}: expected ${c.oneIn}, got ${got}`);
    }
}
if (format(2501) !== '1/2,501' || format(null) !== 'Always') {
    failed++;
    console.error('FAIL format');
}
console.log(failed ? `${failed} failed` : `OK (${Object.keys(cases).length} cases)`);
process.exit(failed ? 1 : 0);
