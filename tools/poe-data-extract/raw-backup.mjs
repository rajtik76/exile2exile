// Keeps the raw GGG files of a patch, so it can be extracted again once GGG has removed it
// from the patch CDN. A backup is <rawDir>/<patch>/ with every file the extraction read, every
// game table (the ones nothing reads yet too) and a manifest.json of checksums, written last:
// a folder without one is not a backup.
//
// The files are hard links of the bundle cache where both are on one disk, so a backup next to
// the cache takes no space of its own. That is safe: the cache only ever replaces a file by
// renaming a new one over it, and pruning it removes its links, not the backup's.
//
// Usage: PATCH=<version> GGPK_RAW_DIR=<dir> [GGPK_CACHE_DIR=<dir>] node raw-backup.mjs
// (after a finished `npm run refresh:data` with the same GGPK_CACHE_DIR)

import { createHash, randomUUID } from 'node:crypto';
import {
    copyFileSync,
    existsSync,
    linkSync,
    mkdirSync,
    readdirSync,
    readFileSync,
    renameSync,
    rmSync,
    statSync,
    writeFileSync,
} from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { CACHE_DIR, RAW_DIR } from './paths.mjs';

const CDN = 'https://patch-poe2.poecdn.com';
const INDEX = '_.index.bin';
const SCHEMA = 'schema.json';
const MANIFEST = 'manifest.json';
/** In a patch's cache folder once its extraction finished: only then does it hold every file one needs. */
const EXTRACTED = '.extracted';
const RAW_FILE = /^(_\.index\.bin|schema\.json|.+\.bundle\.bin)$/;
/** How many patches without an up-to-date backup keep their cache: a limit, so that backups that keep failing cannot fill the disk. */
const MAX_AWAITING = 3;
const RETRY_DELAYS_MS = [1_000, 5_000, 30_000];
const FETCH_TIMEOUT_MS = 300_000;

const sha256 = (bytes) => createHash('sha256').update(bytes).digest('hex');
const readIfThere = (path) => (existsSync(path) ? readFileSync(path) : null);

/** The cache names a file by its CDN path, with `@` for `/`. */
const cacheName = (bundle) => `${bundle.replaceAll('/', '@')}.bundle.bin`;

/**
 * Whether a bundle holds game tables, by its name: the `data` folder and the `Tiny` bundles of
 * small files. `datcl64` is the same tables in another encoding, which nothing reads.
 *
 * @param {string} bundle
 */
export const isTableBundle = (bundle) => /^(Folders\/data\/|Tiny\.)/i.test(bundle) && !/\.datcl64/i.test(bundle);

/** The decoder ggpk itself reads bundles with, resolved from there: it is ggpk's dependency, not this tool's. */
async function bundleDecoder() {
    const ggpk = createRequire(import.meta.url).resolve('@poe2-toolkit/ggpk');

    return import(createRequire(ggpk).resolve('pathofexile-dat/bundles.js'));
}

async function decompress(bundle) {
    const { decompressedBundleSize, decompressSliceInBundle } = await bundleDecoder();
    const contents = new Uint8Array(decompressedBundleSize(bundle));
    decompressSliceInBundle(bundle, 0, contents);

    return contents;
}

/** The names of the patch's table bundles, from its bundle index. */
async function tableBundles(index) {
    const { readIndexBundle } = await bundleDecoder();
    const { bundlesInfo } = readIndexBundle(await decompress(index));
    const view = new DataView(bundlesInfo.buffer, bundlesInfo.byteOffset, bundlesInfo.byteLength);
    const names = [];

    // One record: name length, name, decompressed size.
    for (let offset = 0; offset < bundlesInfo.byteLength; ) {
        const length = view.getInt32(offset, true);
        names.push(new TextDecoder().decode(bundlesInfo.subarray(offset + 4, offset + 4 + length)));
        offset += 4 + length + 4;
    }

    return names.filter(isTableBundle);
}

/** Whether the file decodes whole. It finds a truncated file, not a flipped byte: that takes the checksum. */
async function decodes(name, bytes) {
    try {
        await (name === SCHEMA ? JSON.parse(bytes.toString('utf8')) : decompress(bytes));

        return true;
    } catch {
        return false;
    }
}

async function downloadFromCdn(patch, name) {
    if (name === SCHEMA) {
        throw new Error(`${SCHEMA} of patch ${patch} is missing and GGG does not serve it`);
    }

    const url = `${CDN}/${patch}/Bundles2/${name.replaceAll('@', '/')}`;

    for (let attempt = 0; ; attempt++) {
        try {
            const response = await fetch(url, { signal: AbortSignal.timeout(FETCH_TIMEOUT_MS) });

            if (response.ok) {
                return Buffer.from(await response.arrayBuffer());
            }

            throw Object.assign(new Error(`HTTP ${response.status} from ${url}`), { final: response.status === 404 });
        } catch (error) {
            if (error.final || attempt === RETRY_DELAYS_MS.length) {
                throw error;
            }

            await new Promise((resolve) => setTimeout(resolve, RETRY_DELAYS_MS[attempt]));
        }
    }
}

/** Puts a file in place in one step, so an interrupted run leaves the old one or the new one. */
function putInPlace(target, write) {
    const temporary = `${target}.${randomUUID()}.tmp`;

    try {
        write(temporary);
        renameSync(temporary, target);
    } finally {
        rmSync(temporary, { force: true });
    }
}

/** Hard-links a file, or copies it where the two folders are on different disks and checks the copy. */
function mirror(source, target, checksum) {
    putInPlace(target, (temporary) => {
        try {
            linkSync(source, temporary);
        } catch {
            copyFileSync(source, temporary);

            if (sha256(readFileSync(temporary)) !== checksum) {
                throw new Error(`the copy of ${source} differs from it`);
            }
        }
    });
}

function holds(path, checksum) {
    return existsSync(path) && sha256(readFileSync(path)) === checksum;
}

function isSameFile(a, b) {
    if (!existsSync(a) || !existsSync(b)) {
        return false;
    }

    const [first, second] = [statSync(a), statSync(b)];

    return first.ino === second.ino && first.dev === second.dev;
}

/**
 * Null when the patch has no manifest, or a damaged one: the backup is then made anew.
 *
 * @returns {{ patch: string, files: Record<string, { size: number, sha256: string }> } | null}
 */
export function readManifest(rawDir, patch) {
    const bytes = readIfThere(join(rawDir, patch, MANIFEST));

    if (bytes === null) {
        return null;
    }

    try {
        const manifest = JSON.parse(bytes.toString('utf8'));

        return manifest?.files ? manifest : null;
    } catch {
        return null;
    }
}

/** Records that the patch's extraction finished, so its cache may be backed up. */
export function markExtracted(cacheDir, patch) {
    writeFileSync(join(cacheDir, patch, EXTRACTED), new Date().toISOString());
}

/** Whether the patch was extracted and no backup finished since. */
function awaitsBackup(cacheDir, rawDir, patch) {
    const extracted = join(cacheDir, patch, EXTRACTED);

    return (
        existsSync(extracted) &&
        (readManifest(rawDir, patch) === null || statSync(join(rawDir, patch, MANIFEST)).mtimeMs < statSync(extracted).mtimeMs)
    );
}

/**
 * The patches whose cache must outlive the extraction of another patch, as their backup is
 * still to be made or brought up to date from it.
 *
 * @returns {string[]} the newest ones, oldest first
 */
export function patchesAwaitingBackup({ cacheDir, rawDir }) {
    if (!existsSync(cacheDir)) {
        return [];
    }

    return readdirSync(cacheDir)
        .filter((patch) => awaitsBackup(cacheDir, rawDir, patch))
        .sort((a, b) => a.localeCompare(b, 'en', { numeric: true }))
        .slice(-MAX_AWAITING);
}

/**
 * Brings the cache of a patch in line with its backup: a file missing or damaged in the cache
 * comes from the backup, one damaged in both is removed, so the extraction downloads it again.
 * The backup is only read. Null when the patch has none.
 *
 * @returns {Promise<{ restored: number, lost: string[] } | null>}
 */
export async function seedCache({ cacheDir, rawDir, patch }) {
    const manifest = readManifest(rawDir, patch);

    if (manifest === null) {
        return null;
    }

    const cache = join(cacheDir, patch);
    const lost = [];
    let restored = 0;

    mkdirSync(cache, { recursive: true });

    for (const [name, { sha256: checksum }] of Object.entries(manifest.files)) {
        const cached = join(cache, name);
        const kept = join(rawDir, patch, name);
        const bytes = readIfThere(cached);

        // The toolkit may have replaced the schema by a newer one it needs.
        if (bytes !== null && (sha256(bytes) === checksum || (name === SCHEMA && (await decodes(name, bytes))))) {
            continue;
        }

        if (holds(kept, checksum)) {
            mirror(kept, cached, checksum);
            restored += 1;
        } else {
            rmSync(cached, { force: true });
            lost.push(name);
        }
    }

    return { restored, lost };
}

/**
 * Backs up the raw files of an extracted patch, or brings its backup up to date with what a
 * newer extractor read. Throws, and leaves the last manifest in place, when a file cannot be
 * downloaded, read or copied.
 *
 * @returns {Promise<{ files: number, bytes: number, downloaded: number }>}
 */
export async function backupRaw({
    cacheDir,
    rawDir,
    patch,
    download = downloadFromCdn,
    listTableBundles = tableBundles,
    isReadable = decodes,
}) {
    const cache = join(cacheDir, patch);
    const target = join(rawDir, patch);
    const manifest = readManifest(rawDir, patch);

    if (manifest === null && !existsSync(join(cache, EXTRACTED))) {
        throw new Error(`no finished extraction of patch ${patch} in ${cacheDir}: its backup would lack files`);
    }

    await seedCache({ cacheDir, rawDir, patch });
    mkdirSync(target, { recursive: true });

    let downloaded = 0;

    async function fetchIntoCache(name) {
        const bytes = await download(patch, name);

        if (!(await isReadable(name, bytes))) {
            throw new Error(`${name} of patch ${patch} is damaged and downloading it again did not help`);
        }

        putInPlace(join(cache, name), (temporary) => writeFileSync(temporary, bytes));
        downloaded += 1;

        return bytes;
    }

    async function readableBytes(name) {
        const bytes = readIfThere(join(cache, name));

        if (bytes === null) {
            return fetchIntoCache(name);
        }

        // What the manifest vouches for was decoded when it was first backed up.
        if (sha256(bytes) === manifest?.files[name]?.sha256 || (await isReadable(name, bytes))) {
            return bytes;
        }

        return fetchIntoCache(name);
    }

    const names = new Set([
        INDEX,
        SCHEMA,
        ...(await listTableBundles(await readableBytes(INDEX))).map(cacheName),
        ...Object.keys(manifest?.files ?? {}),
        ...readdirSync(cache).filter((name) => RAW_FILE.test(name)),
    ]);
    const files = {};
    let total = 0;

    for (const name of [...names].sort()) {
        const bytes = await readableBytes(name);
        const checksum = sha256(bytes);
        const [cached, kept] = [join(cache, name), join(target, name)];

        if (!isSameFile(cached, kept) && !holds(kept, checksum)) {
            mirror(cached, kept, checksum);
        }

        files[name] = { size: bytes.length, sha256: checksum };
        total += bytes.length;
    }

    // Flushed, or a power cut could leave the manifest in place with nothing in it.
    putInPlace(join(target, MANIFEST), (temporary) =>
        writeFileSync(temporary, `${JSON.stringify({ patch, files }, null, 2)}\n`, { flush: true }),
    );

    return { files: names.size, bytes: total, downloaded };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const patch = process.env.PATCH;

    if (!patch || RAW_DIR === null) {
        console.error('PATCH and GGPK_RAW_DIR must be set.');
        process.exit(1);
    }

    const { files, bytes, downloaded } = await backupRaw({ cacheDir: CACHE_DIR, rawDir: RAW_DIR, patch });
    console.log(`raw files of ${patch} backed up: ${files} files, ${(bytes / 1e9).toFixed(2)} GB (${downloaded} downloaded for it)`);
}
