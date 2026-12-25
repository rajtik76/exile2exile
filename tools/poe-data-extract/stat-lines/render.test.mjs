import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from 'vitest';

const SCRIPT = fileURLToPath(new URL('render.mjs', import.meta.url));

const DESCRIPTIONS = [
    {
        blocks: [
            { stats: ['regen'], lines: ['# "Regenerate {0} [Life|Life] per second" per_minute_to_per_second 1'], order: 2 },
            { stats: ['speed'], lines: ['1|# "{0}% increased Speed"', '#|-1 "{0}% reduced Speed" negate 1'], order: 1 },
        ],
        stats: { regen: 0, speed: 1 },
    },
];

test('words each mod at its rolls, null where nothing describes it', () => {
    const dir = mkdtempSync(join(tmpdir(), 'stat-lines-'));

    try {
        const path = join(dir, 'stat-descriptions.json');
        writeFileSync(path, JSON.stringify(DESCRIPTIONS));

        const input = JSON.stringify([
            { stats: ['regen', 'speed', 'hidden'], rolls: [[4510, 4510], [-6, -6], [1, 1]] },
            { stats: ['speed'], rolls: [[5, 9]] },
            { stats: ['hidden'], rolls: [[1, 1]] },
        ]);

        expect(JSON.parse(execFileSync('node', [SCRIPT, path], { input, encoding: 'utf8' }))).toEqual([
            ['6% reduced Speed', 'Regenerate 75.1 Life per second'],
            ['(5-9)% increased Speed'],
            null,
        ]);
    } finally {
        rmSync(dir, { recursive: true });
    }
});
