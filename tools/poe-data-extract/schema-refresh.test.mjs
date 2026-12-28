import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { exportTables } from '@poe2-toolkit/ggpk';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { withFreshSchema } from './schema-refresh.mjs';

const PATCH = '1.0.1.2.2';

let root;

beforeEach(() => {
    root = mkdtempSync(join(tmpdir(), 'schema-refresh-'));
    vi.spyOn(console, 'warn').mockImplementation(() => undefined);
});

afterEach(() => {
    rmSync(root, { recursive: true, force: true });
    vi.restoreAllMocks();
});

it("refreshes a kept schema of a format the toolkit's own export refuses", async () => {
    const cacheDir = join(root, 'cache');
    mkdirSync(join(cacheDir, PATCH), { recursive: true });
    writeFileSync(join(cacheDir, PATCH, 'schema.json'), JSON.stringify({ version: 1, createdAt: 0, tables: [] }));

    const exported = vi.fn((options) => (options.refreshSchema ? Promise.resolve('decoded') : exportTables(options)));
    const options = { patch: PATCH, tables: ['Mods'], tablesDir: join(root, 'tables'), cacheDir, refreshSchema: false };

    await expect(withFreshSchema(exported, options)).resolves.toBe('decoded');
    expect(exported).toHaveBeenCalledTimes(2);
});

it('tries only once where a new schema would not help', async () => {
    const offline = vi.fn().mockRejectedValue(new Error('HTTP 503'));
    await expect(withFreshSchema(offline, { refreshSchema: false })).rejects.toThrow('HTTP 503');
    expect(offline).toHaveBeenCalledTimes(1);

    const refused = vi.fn().mockRejectedValue(new Error('export again with refreshSchema'));
    await expect(withFreshSchema(refused, { refreshSchema: true })).rejects.toThrow('refreshSchema');
    expect(refused).toHaveBeenCalledTimes(1);
});
