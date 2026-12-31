import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { expect, test } from 'vitest';
import { ITEM_TOOLTIP_DATA } from '@/components/build/itemTooltipData.fixture';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { loadingErrors, treeJewel } from '@/lib/treeJewels';
import type { JewelTexts } from '@/lib/treeJewels';
import type { ItemPlan } from '@/types/planner';

const jewelBase = (name: string): PlanReference =>
    baseReference(name, {
        itemClass: 'Jewel',
        inventoryType: 'passivejewels',
        modDomain: 'Atlas',
    });
const itemOf = (name: string) => jewelBase(name).item;

/** A timeless jewel: one mod, its conqueror a roll its variant picks. */
const HEROIC_TRAGEDY = {
    type: 'unique',
    id: 'Heroic Tragedy',
    name: 'Heroic Tragedy',
    baseType: 'Timeless Jewel',
    item: itemOf('Timeless Jewel'),
    baseItems: { 'Timeless Jewel': itemOf('Timeless Jewel') },
    uniqueMods: {
        Kalguur: {
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: [
                'Remembrancing 8000 songworthy deeds by the line of Olroth',
            ],
            rolls: [
                { stat: 'seed', min: 100, max: 8000 },
                { stat: 'conqueror', min: 1, max: 3 },
                {
                    stat: 'local_jewel_effect_base_radius',
                    min: 1500,
                    max: 1500,
                    described: false,
                },
            ],
        },
    },
    definition: {
        unique: 'Heroic Tragedy',
        base: 'Timeless Jewel',
        explicits: ['Vorana', 'Medved', 'Olroth'].map((name, index) => ({
            id: 'Kalguur',
            rolls: [
                [100, 8000],
                [index + 1, index + 1],
                [1500, 1500],
            ],
            shown: `Remembrancing (100-8000) songworthy deeds by the line of ${name}`,
            when: { variant: [String(index + 1)] },
        })),
        choices: [
            {
                id: 'variant',
                label: 'Variant',
                options: ['1', '2', '3'].map((id) => ({ id, label: id })),
            },
        ],
    },
} as unknown as PlanReference;

const GRAND_SPECTRUM = {
    type: 'unique',
    id: 'Grand Spectrum',
    name: 'Grand Spectrum',
    baseType: 'Ruby',
    baseId: 'Ruby',
    item: itemOf('Ruby'),
    baseItems: { Ruby: itemOf('Ruby'), Emerald: itemOf('Emerald') },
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
                    { id: 'Emerald', label: 'Emerald', base: 'Emerald' },
                ],
            },
        ],
    },
} as unknown as PlanReference;

const map: ReferenceMap = {
    [refKey('base', 'Ruby')]: jewelBase('Ruby'),
    [refKey('unique', 'Heroic Tragedy')]: HEROIC_TRAGEDY,
    [refKey('unique', 'Grand Spectrum')]: GRAND_SPECTRUM,
};

const texts: JewelTexts = {
    tooltips: {
        ...ITEM_TOOLTIP_DATA,
        jewelRadii: { 1500: 'Very Large' },
    } as TooltipData,
    descriptions: [
        {
            blocks: [
                {
                    stats: ['seed', 'conqueror'],
                    lines: [
                        '# 1 "Remembrancing {0} songworthy deeds by the line of Vorana"',
                        '# 2 "Remembrancing {0} songworthy deeds by the line of Medved"',
                        '# 3 "Remembrancing {0} songworthy deeds by the line of Olroth"',
                    ],
                    order: 1,
                },
            ],
            stats: { seed: 0, conqueror: 0 },
        } as unknown as StatDescriptions,
    ],
    qualityTypes: null,
};

const uniqueItem = (id: string, item: Partial<ItemPlan> = {}): ItemPlan => ({
    ...emptyItem(),
    rarity: 'unique',
    base: { type: 'unique', id },
    ...item,
});

test('a jewel on a base shows its text lines, its own name and its art, and keeps its item', () => {
    const item: ItemPlan = {
        ...emptyItem(),
        name: 'Dread Shine',
        rarity: 'rare',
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

    expect(treeJewel(item, map, {}, texts)).toEqual({
        name: 'Dread Shine',
        rarity: 'RARE',
        base: 'Ruby',
        baseType: 'Ruby',
        mods: ['7% increased Armour', '5% increased Damage'],
        icon: '/icons/poe2/Ruby.png',
        item,
    });
});

test('a timeless jewel shows what it rolled, the conqueror picked, and has its radius', () => {
    const jewel = treeJewel(
        uniqueItem('Heroic Tragedy', {
            picks: { variant: '2' },
            uniqueMods: [{ id: 'Kalguur', values: [4521, 2, 1500] }],
        }),
        map,
        {},
        texts,
    );

    expect(jewel).toMatchObject({
        name: 'Heroic Tragedy',
        rarity: 'UNIQUE',
        baseType: 'Timeless Jewel',
        radius: 'Very Large',
        mods: ['Remembrancing 4521 songworthy deeds by the line of Medved'],
    });
});

test('another option picked takes its own roll, the author keeps the other', () => {
    const jewel = treeJewel(
        uniqueItem('Heroic Tragedy', {
            picks: { variant: '3' },
            uniqueMods: [{ id: 'Kalguur', values: [4521, 2, 1500] }],
        }),
        map,
        {},
        texts,
    );

    expect(jewel?.mods).toEqual([
        'Remembrancing 4521 songworthy deeds by the line of Olroth',
    ]);
});

test('an item on no base is no jewel', () => {
    expect(treeJewel(emptyItem(), map, {}, texts)).toBeNull();
});

test('a unique jewel is on the base its option puts it on', () => {
    expect(
        treeJewel(
            uniqueItem('Grand Spectrum', { picks: { base: 'Emerald' } }),
            map,
            {},
            texts,
        ),
    ).toMatchObject({ base: 'Emerald', baseType: 'Emerald' });
});

test('an item whose data has not loaded is not made a jewel', () => {
    const item = uniqueItem('Heroic Tragedy');

    expect(treeJewel(item, {}, {}, texts)).toBeNull();
    expect(loadingErrors(item, {}, texts)).toHaveLength(1);
    expect(loadingErrors(item, map, texts)).toEqual([]);
    expect(loadingErrors(item, map, { ...texts, tooltips: null })).toHaveLength(
        1,
    );
    // Its Catalyst's kind of quality, which raises its values.
    expect(
        loadingErrors({ ...item, qualityType: 'Fire' }, map, texts),
    ).toHaveLength(1);
});
