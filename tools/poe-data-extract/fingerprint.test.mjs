import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, beforeEach, expect, it } from 'vitest';
import { extractorFingerprint } from './fingerprint.mjs';

let dir;

beforeEach(() => {
    dir = mkdtempSync(join(tmpdir(), 'extractor-'));
    mkdirSync(join(dir, 'tree'));

    for (const file of ['config.example.json', 'package-lock.json', 'package.json', 'extract.mjs', 'tree/publish.mjs']) {
        writeFileSync(join(dir, file), file);
    }
});

afterEach(() => {
    rmSync(dir, { recursive: true });
});

it.each(['config.example.json', 'package-lock.json', 'extract.mjs', 'tree/publish.mjs'])('moves when %s changes', (file) => {
    const before = extractorFingerprint(dir);
    writeFileSync(join(dir, file), 'changed');

    expect(extractorFingerprint(dir)).not.toBe(before);
});

it('ignores what an extraction run leaves behind, and the tests', () => {
    const before = extractorFingerprint(dir);
    writeFileSync(join(dir, 'config.json'), '{"patch":"1.0"}');
    writeFileSync(join(dir, 'extract.test.mjs'), 'test');
    mkdirSync(join(dir, 'out'));
    writeFileSync(join(dir, 'out/data.json'), '{}');

    expect(extractorFingerprint(dir)).toBe(before);
});
