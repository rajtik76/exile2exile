import type { TreeData } from '@poe2-toolkit/tree-core';
import { expect, test } from 'vitest';
import {
    baseReference,
    PAPERDOLL_LAYOUT,
} from '@/components/planner/paperdollLayout.fixture';
import { certainAttributes, phaseStats } from '@/lib/characterStats';
import type { CharacterStats, CharacterStatsData } from '@/lib/characterStats';
import { refKey } from '@/lib/planReferences';
import type { ItemPlan, PlanBuild, PlanSection } from '@/types/planner';

const BUILD: PlanBuild = { className: 'Witch', ascendId: null };

const passive = (skill: number, stat: string, value: number) => ({
    skill,
    name: `Passive ${skill}`,
    stats: [],
    icon: '',
    connections: [],
    statIds: [stat],
    statValues: [value],
});

const TREE = {
    nodes: {
        1: passive(1, 'base_strength', 5),
        2: passive(2, 'base_strength', 10),
        3: passive(3, 'dexterity_+%', 50),
        4: { ...passive(4, 'none', 0), isJewelSocket: true },
        5: {
            ...passive(5, 'display_passive_attribute_text', 1),
            isAttribute: true,
            options: [
                {
                    id: 50,
                    name: 'Strength',
                    icon: '',
                    stats: [],
                    statIds: ['base_strength'],
                    statValues: [5],
                },
            ],
        },
    },
    classes: [
        {
            id: 0,
            name: 'Witch',
            baseStr: 7,
            baseDex: 6,
            baseInt: 15,
            ascendancies: [],
        },
    ],
    questRewards: [
        {
            skill: 40,
            name: 'Reward',
            stats: [],
            statIds: ['base_intelligence'],
            statValues: [3],
        },
    ],
} as unknown as TreeData;

const mod = (rolls: object[]) => ({
    name: null,
    generationType: 'Unique',
    level: 1,
    stats: [],
    rolls,
});

const TEST_HELMET = baseReference('Test Helmet', {
    itemClass: 'Helmet',
    inventoryType: 'Helm',
});

const ROLLED_HELMET = baseReference('Rolled Helmet', {
    itemClass: 'Helmet',
    inventoryType: 'Helm',
});

const DATA: CharacterStatsData = {
    tree: TREE,
    layout: PAPERDOLL_LAYOUT,
    descriptions: [],
    qualityTypes: {},
    references: {
        [refKey('base', 'Test Helmet')]: TEST_HELMET,
        [refKey('base', 'Rolled Helmet')]: {
            ...ROLLED_HELMET,
            item: {
                ...ROLLED_HELMET.item,
                implicits: ['ImplicitStrength', 'ImplicitLife'],
            },
            implicitMods: {
                ImplicitStrength: mod([
                    { stat: 'additional_strength', min: 10, max: 15 },
                ]),
                ImplicitLife: mod([
                    { stat: 'base_maximum_life', min: 10, max: 15 },
                ]),
            },
        },
        [refKey('unique', 'Text Boots')]: {
            type: 'unique',
            id: 'Text Boots',
            name: 'Text Boots',
            baseType: 'Test Helmet',
            item: TEST_HELMET.item,
            baseItems: { 'Test Helmet': TEST_HELMET.item },
            uniqueItem: TEST_HELMET.item,
            uniqueMods: {},
            definition: {
                unique: 'Text Boots',
                base: 'Test Helmet',
                explicits: [{ text: '+(10-15) to Dexterity' }],
            },
        },
        [refKey('base', 'Ruby')]: baseReference('Ruby', {
            itemClass: 'Jewel',
            inventoryType: 'PassiveJewels',
        }),
        [refKey('enchant', 'Dexterity')]: {
            type: 'enchant',
            id: 'Dexterity',
            name: '',
            enchant: mod([{ stat: 'additional_dexterity', min: 4, max: 6 }]),
        },
        [refKey('enchant', 'GrantedPassive')]: {
            type: 'enchant',
            id: 'GrantedPassive',
            name: '',
            enchant: mod([
                {
                    stat: 'mod_granted_passive_hash',
                    min: 0,
                    max: 0,
                    passive: true,
                },
            ]),
        },
        [refKey('passive', '2')]: {
            type: 'passive',
            id: '2',
            name: 'Passive 2',
        },
        [refKey('passive', '4')]: {
            type: 'passive',
            id: '4',
            name: "Zarokh's Gift",
        },
    } as unknown as CharacterStatsData['references'],
    mods: {},
};

const item = (id: string, overrides: Partial<ItemPlan> = {}): ItemPlan => ({
    rarity: 'rare',
    base: { type: 'base', id },
    name: '',
    corrupted: false,
    itemLevel: null,
    props: { quality: 0, armour: 0, evasion: 0, energyShield: 0, block: 0 },
    stats: [],
    uniqueMods: [],
    sockets: [],
    priority: null,
    ...overrides,
});

const textLine = (text: string): ItemPlan['stats'][number] => ({
    modId: null,
    text,
    name: null,
    type: null,
    family: null,
    tier: null,
    rolls: null,
    values: [],
});

function phase(
    allocation: object,
    slots: Record<string, ItemPlan> = {},
    questRewards: number[] = [],
): Pick<PlanSection, 'tree' | 'items'> {
    return {
        tree: { notes: '', entries: [], allocation, questRewards },
        items: { notes: '', entries: [], slots },
    } as unknown as Pick<PlanSection, 'tree' | 'items'>;
}

const attributesOf = (
    section: ReturnType<typeof phase>,
    weaponSet: 1 | 2 = 1,
) =>
    certainAttributes(TREE, BUILD, phaseStats(DATA, BUILD, section, weaponSet));

test('attributes come from the class, the passives of the set in hand, the quests and the gear', () => {
    const section = phase(
        { allocated: [1, 2, 3], weaponSets: { 2: 2 } },
        {
            helmet: item('Test Helmet', {
                enchants: [{ id: 'Dexterity', values: [4] }],
            }),
        },
        [40],
    );

    expect(attributesOf(section, 1)).toEqual({ str: 12, dex: 15, int: 18 });
    expect(attributesOf(section, 2)).toEqual({ str: 22, dex: 15, int: 18 });
});

test('an item the paper doll has no slot for counts too', () => {
    const section = phase(
        { allocated: [] },
        {
            coin1: item('Test Helmet', {
                enchants: [{ id: 'Dexterity', values: [4] }],
            }),
        },
    );

    expect(attributesOf(section)).toEqual({ str: 7, dex: 10, int: 15 });
});

test('a jewel counts in an allocated socket and in one an item opens', () => {
    const jewels = {
        4: {
            name: '',
            rarity: 'RARE',
            baseType: 'Ruby',
            mods: ['+6 to Dexterity'],
            item: item('Ruby', {
                enchants: [{ id: 'Dexterity', values: [6] }],
            }),
        },
    };
    const opening = {
        helmet: item('Test Helmet', {
            enchants: [{ id: 'GrantedPassive', values: [4] }],
        }),
    };

    expect(attributesOf(phase({ allocated: [4], jewels }))?.dex).toBe(12);
    expect(attributesOf(phase({ allocated: [1], jewels }, opening))?.dex).toBe(
        12,
    );
    // Nothing known opens the socket, so whether it counts is not certain.
    expect(attributesOf(phase({ allocated: [1], jewels }))).toBeNull();
});

test('a passive an item grants counts in every weapon set, and once', () => {
    const instilled = {
        helmet: item('Test Helmet', {
            enchants: [{ id: 'GrantedPassive', values: [2] }],
        }),
    };
    const forSecondSet = phase(
        { allocated: [2], weaponSets: { 2: 2 } },
        instilled,
    );

    expect(attributesOf(forSecondSet, 1)?.str).toBe(17);
    expect(attributesOf(forSecondSet, 2)?.str).toBe(17);
});

test('a line known only as text leaves the attributes uncertain where it names one', () => {
    const withLine = (text: string) =>
        attributesOf(
            phase(
                { allocated: [1] },
                { helmet: item('Test Helmet', { stats: [textLine(text)] }) },
            ),
        );

    expect(withLine('Freezes targets with Opening Blows')).not.toBeNull();
    expect(withLine('+5 to all Attributes')).toBeNull();
    // These raise what other mods and passives give, attributes among it.
    expect(
        withLine('20% increased bonuses gained from Equipped Rings'),
    ).toBeNull();
    expect(
        withLine('25% increased Effect of Small Passive Skills in Radius'),
    ).toBeNull();
    expect(withLine('53% increased Effect of Suffixes')).toBeNull();
});

test('an attribute passive without a pick leaves them uncertain', () => {
    expect(attributesOf(phase({ allocated: [5] }))).toBeNull();
    expect(
        attributesOf(phase({ allocated: [5], attributeChoices: { 5: 'str' } }))
            ?.str,
    ).toBe(12);
    // The set that does not have it in hand is not touched by it.
    expect(
        attributesOf(phase({ allocated: [5], weaponSets: { 5: 2 } }), 1),
    ).not.toBeNull();
});

test('an implicit attribute without a value leaves them uncertain', () => {
    const withImplicits = (implicits: ItemPlan['implicits']) =>
        attributesOf(
            phase(
                { allocated: [1] },
                { helmet: item('Rolled Helmet', { implicits }) },
            ),
        );

    expect(withImplicits([])).toBeNull();
    // The life beside it has none either, and changes no attribute.
    expect(withImplicits([{ id: 'ImplicitStrength', values: [11] }])?.str).toBe(
        23,
    );
});

test("a unique's line its definition has as text leaves them uncertain", () => {
    const worn = item('Text Boots', {
        base: { type: 'unique', id: 'Text Boots' },
        rarity: 'unique',
        name: 'Text Boots',
    });

    const section = phase({ allocated: [1] }, { helmet: worn });

    expect(phaseStats(DATA, BUILD, section, 1).unread).toEqual([
        '+(10-15) to Dexterity',
    ]);
    expect(attributesOf(section)).toBeNull();

    // A Vaal Cultivation Orb replaced it: the item is without the line.
    const without = { ...worn, absentLines: ['+(10-15) to Dexterity'] };
    expect(
        attributesOf(phase({ allocated: [1] }, { helmet: without })),
    ).toEqual({ str: 12, dex: 6, int: 15 });
});

test('a stored mod the data no longer has leaves them uncertain', () => {
    const withEnchant = (id: string, values: number[]) =>
        attributesOf(
            phase(
                { allocated: [1] },
                { helmet: item('Test Helmet', { enchants: [{ id, values }] }) },
            ),
        );

    expect(withEnchant('Dexterity', [4])).not.toBeNull();
    expect(withEnchant('Dexterity', [4, 4])).toBeNull();
    expect(withEnchant('Gone', [4])).toBeNull();
});

test('a stat the toolkit does not apply leaves them uncertain', () => {
    const stats = (stat: string): CharacterStats => ({
        stats: [
            {
                stat,
                value: 20,
                source: { kind: 'passive', skill: 1, name: '' },
            },
        ],
        unread: [],
        unrolled: [],
        unknown: [],
    });

    expect(
        certainAttributes(TREE, BUILD, stats('small_passives_effect_+%')),
    ).toBeNull();
    expect(certainAttributes(TREE, BUILD, stats('base_maximum_life'))).toEqual({
        str: 7,
        dex: 6,
        int: 15,
    });
    expect(
        certainAttributes(
            TREE,
            { className: null, ascendId: null },
            stats('base_maximum_life'),
        ),
    ).toBeNull();
});
