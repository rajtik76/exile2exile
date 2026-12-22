// Fingerprints the extractor itself: its scripts, column config and locked packages.
// stamp.mjs writes it into version.json, so data tells which extractor built it. The
// app re-extracts when its own extractor differs from the live data's, and CI puts the
// Contract suite off until that data is there (data-contract.yml). Node built-ins only:
// CI runs it before anything is installed.
//
// Usage: node fingerprint.mjs   (prints the fingerprint)

import { createHash } from 'node:crypto';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const TOOL_DIR = dirname(fileURLToPath(import.meta.url));
const FILES = ['config.example.json', 'package-lock.json', 'package.json'];

const scripts = (toolDir, dir) =>
    readdirSync(join(toolDir, dir))
        .filter((name) => name.endsWith('.mjs') && !name.endsWith('.test.mjs'))
        .map((name) => (dir === '' ? name : `${dir}/${name}`));

/**
 * @param {string} [toolDir]
 * @returns {string}
 */
export function extractorFingerprint(toolDir = TOOL_DIR) {
    const hash = createHash('sha256');

    for (const file of [...FILES, ...scripts(toolDir, ''), ...scripts(toolDir, 'tree')].sort()) {
        hash.update(file);
        hash.update(readFileSync(join(toolDir, file)));
    }

    return hash.digest('hex').slice(0, 12);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    console.log(extractorFingerprint());
}
