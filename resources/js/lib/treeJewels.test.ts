import { expect, test } from 'vitest';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { loadingErrors, treeJewel } from '@/lib/treeJewels';
import type { ItemPlan } from '@/types/planner';

const base = {
    rarity: 'normal',
    itemClass: 'Jewel',
    req: { str: 0, dex: 0, int: 0 },
    armour: null,
    weapon: null,
    spirit: 0,
    dropLevel: 1,
    flavourText: null,
};

/** A Timeless jewel: its lines are known as text alone, its variant a choice. */
const map = {
    [refKey('base', 'Ruby')]: { type: 'base', id: 'Ruby', name: 'Ruby' },
    [refKey('unique', 'Heroic Tragedy')]: {
        type: 'unique',
        id: 'Heroic Tragedy',
        name: 'Heroic Tragedy',
        baseType: 'Timeless Jewel',
        baseItems: { 'Timeless Jewel': base },
        definition: {
            unique: 'Heroic Tragedy',
            base: 'Timeless Jewel',
            radius: 'Very Large',
            explicits: [
                {
                    text: 'Remembrancing (100-8000) songworthy deeds by the line of Vorana',
                    when: { variant: ['1'] },
                },
                {
                    text: 'Remembrancing (100-8000) songworthy deeds by the line of Olroth',
                    when: { variant: ['3'] },
                },
                { text: 'Passives in radius are Conquered by the Kalguur' },
            ],
            choices: [
                {
                    id: 'variant',
                    label: 'Variant',
                    options: [
                        { id: '1', label: 'Vorana' },
                        { id: '3', label: 'Olroth' },
                    ],
                },
            ],
        },
    } as unknown as PlanReference,
} as ReferenceMap;

test('a jewel on a base shows its modifiers, line by line, and keeps its item', () => {
    const item: ItemPlan = {
        ...emptyItem(),
        rarity: 'magic',
        base: { type: 'base', id: 'Ruby' },
        stats: [
            {
                modId: null,
                text: '7% increased Armour\n5% increased Damage',
                name: null,
                type: null,
                family: null,
                tier: null,
                rolls: null,
                values: [],
            },
        ],
    };

    expect(treeJewel(item, map, {})).toEqual({
        name: 'Ruby',
        rarity: 'MAGIC',
        baseType: 'Ruby',
        mods: ['7% increased Armour', '5% increased Damage'],
        item,
    });
});

test('a unique jewel shows the lines of its option picked and has its radius', () => {
    const jewel = treeJewel(
        {
            ...emptyItem(),
            rarity: 'unique',
            base: { type: 'unique', id: 'Heroic Tragedy' },
            picks: { variant: '3' },
        },
        map,
        {},
    );

    expect(jewel).toMatchObject({
        name: 'Heroic Tragedy',
        rarity: 'UNIQUE',
        baseType: 'Timeless Jewel',
        radius: 'Very Large',
        mods: [
            'Remembrancing (100-8000) songworthy deeds by the line of Olroth',
            'Passives in radius are Conquered by the Kalguur',
        ],
    });
});

test('an item on no base is no jewel', () => {
    expect(treeJewel(emptyItem(), map, {})).toBeNull();
});

test('a unique jewel is on the base its option puts it on', () => {
    const grandSpectrum = {
        [refKey('unique', 'Grand Spectrum')]: {
            type: 'unique',
            id: 'Grand Spectrum',
            name: 'Grand Spectrum',
            baseType: 'Ruby',
            baseItems: { Ruby: base, Emerald: base },
            definition: {
                unique: 'Grand Spectrum',
                base: 'Ruby',
                explicits: [{ text: 'A line' }],
                choices: [
                    {
                        id: 'base',
                        label: 'Base',
                        options: [
                            { id: 'Ruby', label: 'Ruby', base: 'Ruby' },
                            {
                                id: 'Emerald',
                                label: 'Emerald',
                                base: 'Emerald',
                            },
                        ],
                    },
                ],
            },
        } as unknown as PlanReference,
    } as ReferenceMap;

    expect(
        treeJewel(
            {
                ...emptyItem(),
                rarity: 'unique',
                base: { type: 'unique', id: 'Grand Spectrum' },
                picks: { base: 'Emerald' },
            },
            grandSpectrum,
            {},
        )?.baseType,
    ).toBe('Emerald');
});

test('an item whose data has not loaded is not made a jewel', () => {
    const item: ItemPlan = {
        ...emptyItem(),
        rarity: 'unique',
        base: { type: 'unique', id: 'Heroic Tragedy' },
    };

    expect(treeJewel(item, {}, {})).toBeNull();
    expect(loadingErrors(item, {})).toHaveLength(1);
    expect(loadingErrors(item, map)).toEqual([]);
});
