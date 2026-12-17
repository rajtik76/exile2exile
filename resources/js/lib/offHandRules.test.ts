import type { TreeData } from '@poe2-toolkit/tree-core';
import { expect, test } from 'vitest';
import { offHandRules } from '@/lib/offHandRules';

const data = {
    nodes: {
        32349: {
            name: "Giant's Blood",
            stats: [
                'You can wield Two-Handed Axes, Maces and Swords in one hand\nTriple Attribute requirements of Martial Weapons',
            ],
        },
        55208: {
            name: 'Arcane Archery',
            stats: ['You can equip a Wand while wielding a Bow'],
        },
        800: { name: 'Plain', stats: ['+5 to Strength'] },
    },
} as unknown as TreeData;

test('the off hand rules follow the passives that grant them', () => {
    expect(offHandRules(data, [800, 32349, 55208])).toEqual([
        'giantsBlood',
        'arcaneArchery',
    ]);
    expect(offHandRules(data, [800])).toEqual([]);
});
