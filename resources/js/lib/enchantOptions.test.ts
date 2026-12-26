import { expect, test } from 'vitest';
import { enchantOptions } from '@/lib/enchantOptions';
import type { CorruptionMod } from '@/lib/tooltipData';

const AMULET = { modDomain: 'Item', itemClass: 'Amulet', tags: ['amulet'] };

function corruption(tag: string): CorruptionMod {
    return {
        name: null,
        generationType: 'Corrupted',
        domain: 'Item',
        group: null,
        tier: null,
        level: 1,
        stats: ['+(20-25) to maximum Mana'],
        rolls: [{ stat: 'mana', min: 20, max: 25 }],
        spawnWeights: [
            { tag, weight: 1 },
            { tag: 'default', weight: 0 },
        ],
    };
}

function keys(
    given: Partial<Parameters<typeof enchantOptions>[0]> = {},
): string[] {
    return enchantOptions({
        item: AMULET,
        limits: { instilled: 2, corruptions: 2 },
        taken: [],
        corruptions: {
            A: corruption('amulet'),
            B: corruption('amulet'),
            Boots: corruption('boots'),
        },
        passives: [
            { skill: 7, name: 'Beef', stats: ['Beefy'] },
            { skill: 8, name: 'Lore', stats: ['Wise'] },
        ],
        fits: () => true,
        ...given,
    }).map((option) => option.key);
}

const beef = { id: 'GrantedPassive', values: [7] };
const a = { id: 'A', values: [20] };

test('an item is offered what goes on it, within the limits of each kind', () => {
    expect(keys()).toEqual(['passive:7', 'passive:8', 'A', 'B']);
    expect(keys({ limits: { instilled: 0, corruptions: 2 } })).toEqual([
        'A',
        'B',
    ]);
    expect(
        keys({ limits: { instilled: 1, corruptions: 1 }, taken: [beef, a] }),
    ).toEqual([]);
});

test('what the item has is not offered again, nor what the whole item cannot have', () => {
    expect(keys({ taken: [beef, a] })).toEqual(['passive:8', 'B']);
    expect(keys({ fits: (option) => option.key === 'B' })).toEqual([
        'passive:7',
        'passive:8',
        'B',
    ]);
});

test('a second instilled passive goes under the next mod', () => {
    const [option] = enchantOptions({
        item: AMULET,
        limits: { instilled: 2, corruptions: 0 },
        taken: [beef],
        corruptions: {},
        passives: [{ skill: 8, name: 'Lore', stats: [] }],
        fits: () => true,
    });

    expect(option.enchant).toEqual({ id: 'GrantedPassive2', values: [8] });
    expect(option.references[0].enchant?.rolls[0].stat).toBe(
        'mod_granted_passive_hash_2',
    );
});
