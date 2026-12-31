import { execFileSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { expect, test } from 'vitest';

const SCRIPT = join(import.meta.dirname, 'render.mjs');

const DESCRIPTIONS = [
    {
        names: { specific_skill: { 98: 'Arc' } },
        blocks: [
            { stats: ['regen'], lines: ['# "Regenerate {0} [Life|Life] per second" per_minute_to_per_second 1'], order: 2 },
            { stats: ['level', 'skill'], lines: ['# "+{0} to Level of all {1} Skills" specific_skill 2'], order: 3 },
            { stats: ['speed'], lines: ['1|# "{0}% increased Speed"', '#|-1 "{0}% reduced Speed" negate 1'], order: 1 },
        ],
        stats: { regen: 0, level: 1, skill: 1, speed: 2 },
    },
];

const TOOLTIPS = {
    keywords: {},
    strings: { ModStatJewelAddToSmall: '[SmallPassive|Small Passive] Skills in Radius also grant {0}' },
};

/** The script's answer for the mods. */
function render(mods) {
    const dir = mkdtempSync(join(tmpdir(), 'stat-lines-'));

    try {
        const [descriptions, tooltips] = ['stat-descriptions.json', 'tooltips.json'].map((name) => join(dir, name));
        writeFileSync(descriptions, JSON.stringify(DESCRIPTIONS));
        writeFileSync(tooltips, JSON.stringify(TOOLTIPS));

        return JSON.parse(execFileSync('node', [SCRIPT, descriptions, tooltips], { input: JSON.stringify(mods), encoding: 'utf8' }));
    } finally {
        rmSync(dir, { recursive: true });
    }
}

test('words each mod at its rolls, null where nothing describes it', () => {
    expect(
        render([
            { stats: ['regen', 'speed', 'hidden'], rolls: [[4510, 4510], [-6, -6], [1, 1]] },
            { stats: ['speed'], rolls: [[5, 9]] },
            { stats: ['hidden'], rolls: [[1, 1]] },
        ]),
    ).toEqual([['6% reduced Speed', 'Regenerate 75.1 Life per second'], ['(5-9)% increased Speed'], null]);
});

test('names what a value stands for', () => {
    expect(
        render([
            { stats: ['level', 'skill'], rolls: [[3, 3], [98, 98]] },
            { stats: ['level', 'skill'], rolls: [[1, 3], [98, 98]] },
        ]),
    ).toEqual([['+3 to Level of all Arc Skills'], ['+(1-3) to Level of all Arc Skills']]);
});

test('says which passives in the radius have the lines, a value as well as a range', () => {
    expect(
        render([
            { stats: ['regen', 'speed'], rolls: [[60, 60], [7, 7]], radiusPassives: 'small' },
            { stats: ['speed'], rolls: [[5, 9]], radiusPassives: 'small' },
            { stats: ['hidden'], rolls: [[1, 1]], radiusPassives: 'small' },
        ]),
    ).toEqual([
        ['Small Passive Skills in Radius also grant 7% increased Speed', 'Small Passive Skills in Radius also grant Regenerate 1 Life per second'],
        ['Small Passive Skills in Radius also grant (5-9)% increased Speed'],
        null,
    ]);
});
