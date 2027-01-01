import { expect, test } from 'vitest';
import type { PlanReference } from '@/lib/planReferences';
import {
    countedItems,
    firstWeaponSet,
    jewelLines,
    levelFromGlobalModifiers,
    passiveLevelLines,
    skillLevelBonuses,
} from '@/lib/skillLevels';
import type { ItemPlan, ItemSlot, PlanGroup } from '@/types/planner';

const gem = (
    values: Partial<NonNullable<PlanReference['gem']>>,
    levels = 40,
): PlanReference =>
    ({
        type: 'gem',
        id: 'Comet',
        name: 'Comet',
        gem: {
            name: 'Comet',
            kind: 'active',
            tags: ['Spell', 'Cold'],
            req: { str: 0, dex: 0, int: 100 },
            ...values,
        },
        scaling: {
            levels: Array.from({ length: levels }, (_, index) => ({
                level: levels === 1 ? 20 : index + 1,
            })),
        },
    }) as unknown as PlanReference;

const slot = (values: Partial<ItemSlot> = {}): ItemSlot => ({
    type: 'gem',
    id: 'Comet',
    level: 20,
    ...values,
});

const added = (
    lines: string[],
    values?: Partial<ItemSlot>,
    reference = gem({}),
) =>
    levelFromGlobalModifiers(slot(values), reference, skillLevelBonuses(lines));

test.each([
    ['+2 to Level of all Skills', 2],
    ['+3 to Level of all Spell Skills', 3],
    ['+4 to Level of all [Cold|Cold] [Spell|Spell] Skills', 4],
    ['+1 to Level of all Elemental Skills', 1],
    ['+3 to Level of all Comet Skills', 3],
    ['+4 to Level of Comet Skills', 4],
    ['+2 to Level of all Skills with an Intelligence requirement', 2],
    ['+2 to Level of all Skills with a Strength requirement', 0],
    ['+5 to Level of all Fire Spell Skills', 0],
    ['+1 to Level of all Warcry Skill Gems', 0],
    ['+1 to Level of all Corrupted Skill Gems', 0],
    ['+(1-3) to Level of all Spell Skills', 0],
    ['Wand or Staff: +1 to Level of all Spell Skills', 0],
    ['+5% to Quality of all Skills', 0],
])('%s adds %i to a cold spell', (line, levels) => {
    expect(added([line])).toBe(levels);
});

test('levels add up, those of a line of several stats with them', () => {
    expect(
        added([
            '+3 to Level of all Spell Skills',
            '+1 to Level of all Fire Skills\n+2 to Level of all Cold Skills',
        ]),
    ).toBe(5);
});

test('only a corrupted gem gets the levels of corrupted ones', () => {
    const lines = ['+1 to Level of all Corrupted Spell Skill Gems'];

    expect(added(lines)).toBe(0);
    expect(added(lines, { corrupted: true })).toBe(1);
});

test('nothing is added past the levels the skill has', () => {
    const lines = ['+30 to Level of all Skills'];

    expect(added(lines)).toBe(20);
    expect(added(lines, { corrupted: true, levelFromCorruption: 1 })).toBe(19);
    expect(added(['-30 to Level of all Skills'])).toBe(-19);
});

test('a gem of one fixed level gets them all, where the data calls it fixed', () => {
    const lines = ['+3 to Level of all Skills'];
    const limits = { minLevel: 20, maxLevel: 20 };

    expect(added(lines, {}, gem(limits, 1))).toBe(3);
    expect(added(lines, {}, gem({}, 1))).toBe(0);
});

test('a support, a gem without a level and one without data of any get none', () => {
    const lines = ['+3 to Level of all Skills'];

    expect(added(lines, {}, gem({ kind: 'support' }))).toBe(0);
    expect(added(lines, { level: undefined })).toBe(0);
    expect(added(lines, {}, gem({}, 0))).toBe(0);
});

const item = (values: Partial<ItemPlan> = {}) =>
    ({ stats: [], ...values }) as unknown as ItemPlan;

test('the first set with a weapon is shown, the weapons of the others do not', () => {
    const [wand, bow, ring] = [item(), item(), item()];

    expect(firstWeaponSet({ ring1: ring })).toBe(1);
    expect(firstWeaponSet({ weapon1: wand, weapon1swap: bow })).toBe(1);
    expect(firstWeaponSet({ weapon1swap: bow })).toBe(2);
    expect(
        countedItems({ weapon1: wand, weapon1swap: bow, ring1: ring }, 1),
    ).toEqual([wand, ring]);
});

const allocation = (
    values: Partial<NonNullable<PlanGroup['allocation']>>,
): Pick<PlanGroup, 'allocation'> => ({
    allocation: {
        allocated: [],
        attributeChoices: {},
        weaponSets: {},
        jewels: {},
        treeVersion: null,
        ...values,
    },
});

const PASSIVES = [
    { skill: 1, name: 'Blizzard', stats: ['cold'], options: [] },
    {
        skill: 2,
        name: 'Implants',
        stats: [],
        options: [
            { effect: 20, stats: ['strength'] },
            { effect: 21, stats: ['dexterity'] },
        ],
    },
];

test('a passive counts once, a variant one by its pick', () => {
    const amulet = item({ enchants: [{ id: 'GrantedPassive', values: [1] }] });

    expect(
        passiveLevelLines(
            PASSIVES,
            allocation({ allocated: [1, 2] }),
            [amulet],
            1,
        ),
    ).toEqual(['cold', 'strength']);
    expect(
        passiveLevelLines(
            PASSIVES,
            allocation({ allocated: [2], variantChoices: { 2: 21 } }),
            [amulet],
            1,
        ),
    ).toEqual(['cold', 'dexterity']);
});

test.each([
    [
        'the second one instilled',
        {
            enchants: [
                { id: 'GrantedPassive', values: [7] },
                { id: 'GrantedPassive2', values: [1] },
            ],
        },
    ],
    [
        'one instilled an older plan has as text',
        { stats: [{ text: 'Allocates Blizzard' }] as ItemPlan['stats'] },
    ],
])('a passive counts from an amulet: %s', (_, values) => {
    expect(
        passiveLevelLines(PASSIVES, allocation({}), [item(values)], 1),
    ).toEqual(['cold']);
});

test('what the other weapon set or an empty socket holds does not count', () => {
    const jewel = {
        name: 'Prism',
        rarity: 'UNIQUE',
        base: 'Diamond',
        baseType: 'Diamond',
        mods: ['Allocates Blizzard'],
    };
    const tree = (allocated: number[], weaponSets = {}) =>
        allocation({ allocated, weaponSets, jewels: { 9: jewel } });

    expect(passiveLevelLines(PASSIVES, tree([1], { 1: 2 }), [], 1)).toEqual([]);
    expect(passiveLevelLines(PASSIVES, tree([1], { 1: 2 }), [], 2)).toEqual([
        'cold',
    ]);
    expect(jewelLines(tree([]), 1)).toEqual([]);
    expect(passiveLevelLines(PASSIVES, tree([9]), [], 1)).toEqual(['cold']);
});
