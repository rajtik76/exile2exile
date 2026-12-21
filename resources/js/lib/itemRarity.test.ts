import { expect, test } from 'vitest';
import { deriveRarity, itemRarity } from '@/lib/itemRarity';
import type { ItemMod } from '@/types/planner';

const stat = (id: string, type: 'prefix' | 'suffix' | null): ItemMod => ({
    modId: type ? id : null,
    text: id,
    name: null,
    type,
    family: null,
    tier: null,
    rolls: null,
    values: [],
});
const base = (type: 'base' | 'unique') => ({ type, id: 'X' });

test('a unique base is Unique regardless of its stats', () => {
    expect(
        deriveRarity(base('unique'), [
            stat('p1', 'prefix'),
            stat('s1', 'suffix'),
        ]),
    ).toBe('unique');
});

test('no modifiers is Normal', () => {
    expect(deriveRarity(base('base'), [])).toBe('normal');
    expect(deriveRarity(null, [])).toBe('normal');
});

test('up to one prefix and one suffix is Magic', () => {
    expect(deriveRarity(base('base'), [stat('p1', 'prefix')])).toBe('magic');
    expect(deriveRarity(base('base'), [stat('s1', 'suffix')])).toBe('magic');
    expect(
        deriveRarity(base('base'), [
            stat('p1', 'prefix'),
            stat('s1', 'suffix'),
        ]),
    ).toBe('magic');
});

test('more than one of either is Rare', () => {
    expect(
        deriveRarity(base('base'), [
            stat('p1', 'prefix'),
            stat('p2', 'prefix'),
        ]),
    ).toBe('rare');
    expect(
        deriveRarity(base('base'), [
            stat('p1', 'prefix'),
            stat('s1', 'suffix'),
            stat('s2', 'suffix'),
        ]),
    ).toBe('rare');
});

test('a single unmatched (plain-text) stat still counts toward the total', () => {
    expect(deriveRarity(base('base'), [stat('unknown', null)])).toBe('magic');
});

test('two unmatched stats fall back to the total-count heuristic (Magic)', () => {
    expect(deriveRarity(base('base'), [stat('a', null), stat('b', null)])).toBe(
        'magic',
    );
});

test('one known and one unmatched stat also falls back to the heuristic (Magic)', () => {
    expect(
        deriveRarity(base('base'), [stat('p1', 'prefix'), stat('a', null)]),
    ).toBe('magic');
});

test('three or more stats are Rare even when some are unmatched', () => {
    expect(
        deriveRarity(base('base'), [
            stat('p1', 'prefix'),
            stat('a', null),
            stat('b', null),
        ]),
    ).toBe('rare');
});

test('the picked rarity stands unless the mods need a higher one, a unique base always unique', () => {
    const one = [stat('p1', 'prefix')];

    expect(itemRarity(base('base'), one, 'rare')).toBe('rare');
    expect(itemRarity(base('base'), one, 'normal')).toBe('magic');
    expect(itemRarity(base('base'), [], undefined)).toBe('normal');
    // Leaving a unique for a base takes the rarity its mods need.
    expect(itemRarity(base('base'), one, 'unique')).toBe('magic');
    expect(itemRarity(base('unique'), [], 'rare')).toBe('unique');
});

test('the mods need magic while they fit what a magic item of the base takes', () => {
    const dusk = { prefixes: 2, suffixes: 0 };
    const two = [stat('p1', 'prefix'), stat('p2', 'prefix')];

    // A Dusk Amulet's magic takes 2 prefixes and no suffix.
    expect(deriveRarity(base('base'), two, dusk)).toBe('magic');
    expect(deriveRarity(base('base'), [stat('s1', 'suffix')], dusk)).toBe(
        'rare',
    );
    expect(deriveRarity(base('base'), two)).toBe('rare');
    expect(itemRarity(base('base'), two, 'magic', dusk)).toBe('magic');
});
