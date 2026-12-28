import { existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, utimesSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { backupRaw, isTableBundle, markExtracted, patchesAwaitingBackup, readManifest, seedCache } from './raw-backup.mjs';

const PATCH = '1.0.1.2.2';
const TABLES = 'Folders@data@09@balance.datc64.bundle.bin';
const ART = 'Streaming@art.bundle.bin';

let root;
let cacheDir;
let rawDir;

const cached = (name) => join(cacheDir, PATCH, name);
const kept = (name) => join(rawDir, PATCH, name);
const read = (path) => readFileSync(path, 'utf8');

/** Replaces the file rather than writing into it, as a hard link shares its content. */
function replace(path, content) {
    rmSync(path, { force: true });
    writeFileSync(path, content);
}

/** A backup run where GGG serves `served` and a file is readable unless it says "damaged". */
function backup(served = {}) {
    const download = vi.fn(async (patch, name) => {
        if (served[name] === undefined) {
            throw new Error(`GGG does not serve ${name}`);
        }

        return Buffer.from(served[name]);
    });
    const run = backupRaw({
        cacheDir,
        rawDir,
        patch: PATCH,
        download,
        listTableBundles: async () => ['Folders/data/09/balance.datc64'],
        isReadable: async (name, bytes) => !bytes.toString().includes('damaged'),
    });

    return { run, download };
}

beforeEach(() => {
    root = mkdtempSync(join(tmpdir(), 'raw-backup-'));
    cacheDir = join(root, 'cache');
    rawDir = join(root, 'raw');
    mkdirSync(join(cacheDir, PATCH), { recursive: true });

    for (const name of ['_.index.bin', 'schema.json', ART]) {
        writeFileSync(cached(name), name);
    }

    markExtracted(cacheDir, PATCH);
});

afterEach(() => {
    rmSync(root, { recursive: true });
});

it.each([
    ['Folders/data/09/balance.datc64', true],
    ['Folders/data/09/balance.datc64.1', true],
    ['Folders/data/02/statdescriptions', true],
    ['Tiny.V0.1', true],
    ['Folders/data/09/balance.datcl64', false],
    ['Folders/art', false],
    ['Streaming/data/09', false],
])('takes %s for a bundle of tables: %s', (bundle, expected) => {
    expect(isTableBundle(bundle)).toBe(expected);
});

it('backs up what the extraction read and the tables it did not', async () => {
    writeFileSync(cached(`${ART}.123.tmp`), 'half');

    await backup({ [TABLES]: 'tables' }).run;

    expect(readdirSync(join(rawDir, PATCH)).sort()).toEqual([TABLES, ART, '_.index.bin', 'manifest.json', 'schema.json'].sort());
    expect(read(kept(TABLES))).toBe('tables');
    expect(Object.keys(readManifest(rawDir, PATCH).files).sort()).toEqual([TABLES, ART, '_.index.bin', 'schema.json'].sort());
});

it('refuses a patch whose extraction did not finish', async () => {
    rmSync(cached('.extracted'));

    await expect(backup({ [TABLES]: 'tables' }).run).rejects.toThrow('no finished extraction');
    expect(existsSync(join(rawDir, PATCH))).toBe(false);
});

it('leaves no manifest when a file cannot be downloaded', async () => {
    await expect(backup().run).rejects.toThrow('GGG does not serve');

    expect(readManifest(rawDir, PATCH)).toBeNull();
});

it('downloads a file damaged in the cache again', async () => {
    replace(cached(ART), 'damaged');

    await backup({ [TABLES]: 'tables', [ART]: 'art' }).run;

    expect(read(kept(ART))).toBe('art');
});

it('fails when a file is damaged even after downloading it again', async () => {
    await expect(backup({ [TABLES]: 'damaged' }).run).rejects.toThrow('is damaged');

    expect(readManifest(rawDir, PATCH)).toBeNull();
});

it('adds what a newer extractor read to the backup, without downloading the rest', async () => {
    await backup({ [TABLES]: 'tables' }).run;
    writeFileSync(cached('New@art.bundle.bin'), 'new');

    const { run, download } = backup();
    await run;

    expect(download).not.toHaveBeenCalled();
    expect(read(kept('New@art.bundle.bin'))).toBe('new');
    expect(readManifest(rawDir, PATCH).files).toHaveProperty(['New@art.bundle.bin']);
});

it('keeps the last manifest when a later run fails', async () => {
    await backup({ [TABLES]: 'tables' }).run;
    const before = readManifest(rawDir, PATCH);
    writeFileSync(cached('New@art.bundle.bin'), 'damaged');

    await expect(backup().run).rejects.toThrow();

    expect(readManifest(rawDir, PATCH)).toEqual(before);
});

it('fills an emptied cache from the backup', async () => {
    await backup({ [TABLES]: 'tables' }).run;
    rmSync(cacheDir, { recursive: true });

    expect(await seedCache({ cacheDir, rawDir, patch: PATCH })).toEqual({ restored: 4, lost: [] });
    expect(read(cached(TABLES))).toBe('tables');
});

it('survives the cache being pruned', async () => {
    await backup({ [TABLES]: 'tables' }).run;
    rmSync(cacheDir, { recursive: true });

    expect(read(kept(ART))).toBe(ART);
});

it('restores only the file whose bytes changed in the cache', async () => {
    await backup({ [TABLES]: 'tables' }).run;
    replace(cached(ART), 'flipped byte');

    expect(await seedCache({ cacheDir, rawDir, patch: PATCH })).toEqual({ restored: 1, lost: [] });
    expect(read(cached(ART))).toBe(ART);
});

it('leaves a file damaged in both places to be downloaded, and repairs the backup with it', async () => {
    await backup({ [TABLES]: 'tables' }).run;
    // One inode, as a failing disk would hit both links.
    writeFileSync(kept(ART), 'flipped byte');

    expect(await seedCache({ cacheDir, rawDir, patch: PATCH })).toEqual({ restored: 0, lost: [ART] });
    expect(existsSync(cached(ART))).toBe(false);

    await backup({ [ART]: ART }).run;

    expect(read(kept(ART))).toBe(ART);
});

it('keeps a newer table schema of the cache over the backed up one', async () => {
    replace(cached('schema.json'), '{"createdAt":1}');
    await backup({ [TABLES]: 'tables' }).run;
    replace(cached('schema.json'), '{"createdAt":2}');

    await seedCache({ cacheDir, rawDir, patch: PATCH });
    expect(read(cached('schema.json'))).toBe('{"createdAt":2}');

    await backup().run;
    expect(read(kept('schema.json'))).toBe('{"createdAt":2}');
});

it('has nothing to seed a patch without a backup with', async () => {
    expect(await seedCache({ cacheDir, rawDir, patch: PATCH })).toBeNull();
});

it.each(['', '{"patch":', '{}'])('makes a backup with the damaged manifest %j anew', async (manifest) => {
    await backup({ [TABLES]: 'tables' }).run;
    replace(kept('manifest.json'), manifest);

    expect(await seedCache({ cacheDir, rawDir, patch: PATCH })).toBeNull();

    await backup().run;

    expect(Object.keys(readManifest(rawDir, PATCH).files)).toHaveLength(4);
});

describe('patches awaiting their backup', () => {
    const awaiting = () => patchesAwaitingBackup({ cacheDir, rawDir });

    it('holds a patch from its extraction to its backup', async () => {
        expect(awaiting()).toEqual([PATCH]);

        await backup({ [TABLES]: 'tables' }).run;

        expect(awaiting()).toEqual([]);
    });

    it('holds a patch extracted again after its backup', async () => {
        await backup({ [TABLES]: 'tables' }).run;
        const later = new Date(Date.now() + 60_000);
        utimesSync(cached('.extracted'), later, later);

        expect(awaiting()).toEqual([PATCH]);
    });

    it('leaves out a patch whose extraction did not finish', () => {
        rmSync(cached('.extracted'));

        expect(awaiting()).toEqual([]);
    });

    it('holds only the three newest, by version', () => {
        for (const patch of ['1.0.1.9', '1.0.1.10', '1.0.1.11']) {
            mkdirSync(join(cacheDir, patch));
            markExtracted(cacheDir, patch);
        }

        expect(awaiting()).toEqual(['1.0.1.9', '1.0.1.10', '1.0.1.11']);
    });

    it('is empty without a cache', () => {
        rmSync(cacheDir, { recursive: true });

        expect(awaiting()).toEqual([]);
    });
});
