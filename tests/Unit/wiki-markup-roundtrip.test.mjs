// Round trip of the visual editor's markup parser/serializer (resources/js/wiki-editor/markup.js).
// Run: node tests/Unit/wiki-markup-roundtrip.test.mjs   (needs `npm install` once)
//
// For every case: parse -> serialize -> parse must give the same document, and serializing again must give the
// same text. With --dump <file>, writes {source, saved} pairs as JSON so tests/Unit/wiki-markup-roundtrip.php can
// check that the PHP renderer draws the original and the saved markup identically.
import { readFileSync, writeFileSync } from 'node:fs';
import { parseMarkup, serializeMarkup } from '../../resources/js/wiki-editor/markup.js';

const cases = JSON.parse(readFileSync(new URL('./wiki-markup-cases.json', import.meta.url))).cases;

let failed = 0;
const dump = [];
for (const [name, source] of Object.entries(cases)) {
    const doc1 = parseMarkup(source);
    const saved = serializeMarkup(doc1);
    const doc2 = parseMarkup(saved);
    const again = serializeMarkup(doc2);
    if (!doc1.eq(doc2)) {
        failed++;
        console.error(`FAIL ${name}: document changed after saving\n  source: ${JSON.stringify(source)}\n  saved:  ${JSON.stringify(saved)}\n  doc1: ${JSON.stringify(doc1.toJSON())}\n  doc2: ${JSON.stringify(doc2.toJSON())}`);
    } else if (again !== saved) {
        failed++;
        console.error(`FAIL ${name}: saving is not stable\n  first:  ${JSON.stringify(saved)}\n  second: ${JSON.stringify(again)}`);
    }
    dump.push({ name, source, saved });
}

const at = process.argv.indexOf('--dump');
if (at > 0) writeFileSync(process.argv[at + 1], JSON.stringify(dump, null, 1));

console.log(failed ? `${failed} failed` : `OK (${Object.keys(cases).length} round trips)`);
process.exit(failed ? 1 : 0);
