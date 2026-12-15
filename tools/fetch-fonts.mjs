// Fetches the Fontin typeface from its author's site before a build or dev server.
// Its free license allows using it on a web page via @font-face but not
// distributing the files, so they are not committed: every build downloads the
// official archive, checks it against the pinned hash and unpacks the four cuts
// into resources/fonts/fontin/, where app.css points. A changed archive fails the
// build rather than shipping unknown files. A stamp of the pinned hash next to the
// cuts lets CI and Docker caches keep the folder: it is fetched again only when
// the pin moves.
//
// Usage: node tools/fetch-fonts.mjs   (the npm build, build:ssr and dev scripts run it first)

import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ARCHIVE_URL = 'https://www.exljbris.com/dl/fontin2_pc.zip';
const ARCHIVE_SHA256 =
    'd5dae334a8a01fe0ee817bb94a1a567d0128827818f72418735e1f1fc0738d62';
const CUTS = ['Regular', 'Italic', 'Bold', 'SmallCaps'].map(
    (cut) => `Fontin-${cut}.ttf`,
);

const target = fileURLToPath(new URL('../resources/fonts/fontin/', import.meta.url));
const stamp = join(target, '.sha256');

if (
    CUTS.every((file) => existsSync(join(target, file))) &&
    existsSync(stamp) &&
    readFileSync(stamp, 'utf8') === ARCHIVE_SHA256
) {
    process.exit(0);
}

const response = await fetch(ARCHIVE_URL);

if (!response.ok) {
    throw new Error(`Fontin download failed: HTTP ${response.status} from ${ARCHIVE_URL}`);
}

const archive = Buffer.from(await response.arrayBuffer());
const hash = createHash('sha256').update(archive).digest('hex');

if (hash !== ARCHIVE_SHA256) {
    throw new Error(
        `Fontin archive changed (sha256 ${hash}, expected ${ARCHIVE_SHA256}); check ${ARCHIVE_URL} and update the pinned hash.`,
    );
}

const workDir = mkdtempSync(join(tmpdir(), 'fontin-'));

try {
    const zipPath = join(workDir, 'fontin.zip');

    writeFileSync(zipPath, archive);
    mkdirSync(target, { recursive: true });
    execFileSync('unzip', ['-o', '-j', zipPath, ...CUTS, '-d', target], {
        stdio: 'ignore',
    });
    writeFileSync(stamp, ARCHIVE_SHA256);
} finally {
    rmSync(workDir, { recursive: true, force: true });
}

console.log(`Fontin fetched into ${target}`);
