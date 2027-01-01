import type { Bone } from '@poe2-toolkit/mod-core';
import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { CARESS } from '@/components/planner/transformedGloves.fixture';
import { itemProblems, problemMessages } from '@/lib/itemAssembly';
import type { ModInfo, ModMap } from '@/lib/modLines';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemMod, ItemPlan } from '@/types/planner';

function prefix(id: string, family: string): ModInfo {
    return {
        id,
        name: id,
        group: family,
        type: 'prefix',
        tier: 1,
        level: 1,
        stats: [`+(10-19) to ${family}`],
        rolls: [{ stat: family, min: 10, max: 19 }],
        rawRolls: null,
        families: [family],
        domain: 'Item',
        spawnWeights: [{ tag: 'default', weight: 1 }],
    };
}

const MODS: ModMap = {
    Life1: { ...prefix('Life1', 'Life'), rawRolls: undefined },
    Mana1: { ...prefix('Mana1', 'Mana'), rawRolls: undefined },
    Bone1: {
        ...prefix('Bone1', 'Bone'),
        rawRolls: undefined,
        domain: 'Unveiled',
    },
    Bone2: {
        ...prefix('Bone2', 'Marrow'),
        rawRolls: undefined,
        domain: 'Unveiled',
        type: 'suffix',
    },
};

const RIB: Bone = {
    id: 'Rib',
    name: 'Preserved Rib',
    itemClasses: ['Body Armour'],
    maxItemLevel: null,
    minModLevel: null,
    tag: null,
};
const BONES: readonly Bone[] = [RIB];

const VEST = baseReference('Plate Vest', {
    itemClass: 'Body Armour',
    inventoryType: 'BodyArmour',
    modDomain: 'Item',
});

const MAP: ReferenceMap = {
    [refKey('base', 'Plate Vest')]: {
        ...VEST,
        item: { ...VEST.item!, tags: ['default'] },
    },
};

function stat(id: string): ItemMod {
    return {
        modId: id,
        text: '',
        name: null,
        type: 'prefix',
        family: null,
        tier: null,
        rolls: null,
        values: [],
    };
}

function vest(rarity: ItemPlan['rarity'], stats: ItemMod[]): ItemPlan {
    return {
        rarity,
        base: { type: 'base', id: 'Plate Vest' },
        name: '',
        corrupted: false,
        itemLevel: null,
        props: { quality: 0, armour: 0, evasion: 0, energyShield: 0, block: 0 },
        stats,
        uniqueMods: [],
        sockets: [],
        priority: null,
    };
}

test('an item the game can have has no problems', () => {
    expect(
        itemProblems(vest('magic', [stat('Life1')]), MAP, MODS, null, BONES),
    ).toEqual([]);
});

test('a magic item with a second prefix is past what it takes, said of that mod', () => {
    const problems = itemProblems(
        vest('magic', [stat('Life1'), stat('Mana1')]),
        MAP,
        MODS,
        null,
        BONES,
    );

    expect(problems).toEqual([
        { part: 'explicit', index: 1, id: 'Mana1', problem: 'limit' },
    ]);
    expect(problemMessages(problems ?? [], MODS)).toEqual([
        'Modifier "+(10-19) to Mana" is past what the item takes.',
    ]);
});

test('a desecrated mod marked as crafted is said to be both', () => {
    const problems = itemProblems(
        vest('rare', [{ ...stat('Bone1'), crafted: true }]),
        MAP,
        MODS,
        null,
        BONES,
    );

    expect(problemMessages(problems ?? [], MODS)).toEqual([
        'Modifier "+(10-19) to Bone" cannot be both crafted and desecrated.',
    ]);
});

test('an item whose mods do not say where they roll cannot be checked', () => {
    const { domain, ...old } = MODS.Life1;

    expect(domain).toBe('Item');
    expect(
        itemProblems(
            vest('magic', [stat('Life1')]),
            MAP,
            { Life1: old },
            null,
            BONES,
        ),
    ).toBeNull();
});

test('a desecrated mod goes on a rare item, one unless it is corrupted', () => {
    // A bone desecrates a rare item only, of any count of mods.
    expect(
        itemProblems(vest('rare', [stat('Bone1')]), MAP, MODS, null, BONES),
    ).toEqual([]);
    expect(
        itemProblems(vest('magic', [stat('Bone1')]), MAP, MODS, null, BONES),
    ).toEqual([expect.objectContaining({ id: 'Bone1' })]);

    const two = vest('rare', [stat('Bone1'), stat('Bone2')]);

    expect(itemProblems(two, MAP, MODS, null, BONES)).toEqual([
        expect.objectContaining({ id: 'Bone2', problem: 'limit' }),
    ]);
    expect(
        itemProblems({ ...two, corrupted: true }, MAP, MODS, null, BONES),
    ).toEqual([]);
});

test('a mod of Fists of Stone counts as desecrated where the one it was on the gloves is', () => {
    const turned = (id: string, family: string, from: string): ModInfo => ({
        ...prefix(id, family),
        rawRolls: undefined,
        transformedFrom: { id: from, domain: 'Unveiled', domainId: null },
    });
    const mods: ModMap = {
        Turned1: turned('Turned1', 'Bone', 'Bone1'),
        Turned2: turned('Turned2', 'Marrow', 'Bone2'),
    };
    const two = vest('rare', [stat('Turned1'), stat('Turned2')]);

    expect(
        itemProblems(vest('rare', [stat('Turned1')]), MAP, mods, null, BONES),
    ).toEqual([]);
    expect(itemProblems(two, MAP, mods, null, BONES)).toEqual([
        expect.objectContaining({ id: 'Turned2', problem: 'limit' }),
    ]);
    expect(
        itemProblems({ ...two, corrupted: true }, MAP, mods, null, BONES),
    ).toEqual([]);
    expect(itemProblems(two, MAP, mods, null, null)).toBeNull();
});

test('a mod joins its base by domain number where both have one, not by name', () => {
    // A domain dat-schema leaves unnamed has no name to join by: the base's is null.
    const map: ReferenceMap = {
        [refKey('base', 'Plate Vest')]: {
            ...MAP[refKey('base', 'Plate Vest')],
            item: {
                ...MAP[refKey('base', 'Plate Vest')].item!,
                modDomain: null,
                modDomainId: 6,
            },
        },
    };
    const mods: ModMap = {
        Map1: { ...MODS.Life1, id: 'Map1', domain: '6', domainId: 6 },
        Life1: { ...MODS.Life1, domainId: 1 },
    };

    expect(
        itemProblems(vest('magic', [stat('Map1')]), map, mods, null, BONES),
    ).toEqual([]);
    expect(
        itemProblems(vest('magic', [stat('Life1')]), map, mods, null, BONES),
    ).toEqual([expect.objectContaining({ id: 'Life1' })]);
});

test('a desecrated mod goes on by the tag a bone gives, and is not checked before the bones load', () => {
    const mods: ModMap = {
        Breach1: {
            ...MODS.Bone1,
            id: 'Breach1',
            spawnWeights: [
                { tag: 'breach_desecration', weight: 1 },
                { tag: 'default', weight: 0 },
            ],
        },
    };
    const item = vest('rare', [stat('Breach1')]);

    expect(itemProblems(item, MAP, mods, null, null)).toBeNull();
    expect(itemProblems(item, MAP, mods, null, BONES)).toEqual([
        expect.objectContaining({ id: 'Breach1', problem: 'not-on-base' }),
    ]);
    expect(
        itemProblems(item, MAP, mods, null, [
            { ...RIB, tag: 'breach_desecration' },
        ]),
    ).toEqual([]);
});

test('corruption on a base that takes none and Sanctified off a rare item are named', () => {
    const key = refKey('base', 'Plate Vest');
    const map: ReferenceMap = {
        [key]: {
            ...MAP[key],
            item: { ...MAP[key].item!, canBeCorrupted: false },
        },
    };
    const problems = itemProblems(
        { ...vest('magic', []), corrupted: true, sanctified: true },
        map,
        MODS,
        null,
        BONES,
    );

    expect(problemMessages(problems ?? [], MODS)).toEqual([
        'Corruption does not roll on this item.',
        'Sanctification needs a rare item.',
    ]);
});

test('an item with a socket more than its base rolls is an Exceptional one', () => {
    const problems = (sockets: number) =>
        itemProblems(
            {
                ...vest('magic', [stat('Life1')]),
                sockets: Array.from({ length: sockets }, () => null),
            },
            MAP,
            MODS,
            null,
            BONES,
        );

    expect(problems(2)).toEqual([]);
    expect(problems(3)).toMatchObject([{ part: 'socket', problem: 'limit' }]);
});

test('a modifier without a line of its own is named by its id', () => {
    expect(
        problemMessages(
            [
                {
                    part: 'explicit',
                    index: 0,
                    id: 'NotableOverride1',
                    problem: 'not-rare',
                },
            ],
            { NotableOverride1: { stats: [] } },
        ),
    ).toEqual(['Modifier "NotableOverride1" needs a rare item.']);
});

test('gloves on Fists of Stone are checked by their transformed mods', () => {
    const gloves = (mod: string, wornAs?: string) =>
        itemProblems(
            {
                ...vest('unique', []),
                base: { type: 'unique', id: 'Caress' },
                uniqueMods: [{ id: mod, values: [7] }],
                wornAs,
            },
            { [refKey('unique', 'Caress')]: CARESS },
            {},
            null,
            null,
        );

    expect(gloves('HandWrapsSpeed', 'Fists of Stone')).toEqual([]);
    expect(gloves('Speed')).toEqual([]);
});

test.each([
    ['one on a corrupted Vaal unique', 'Vaal', true, ['Life'], []],
    [
        'one on an item not corrupted',
        'Vaal',
        false,
        ['Life'],
        ['not-corrupted'],
    ],
    [
        'one on a unique of another origin',
        'Ezomyte',
        true,
        ['Life'],
        ['not-in-definition'],
    ],
    // A real item from before a change of its unique.
    ['one with two of its own gone', 'Vaal', true, ['Life', 'Mana'], []],
])(
    'a Vaal modifier is checked by the game: %s',
    (_, origin, corrupted, absentLines, problems) => {
        const mod = (stat: string, tagIds: string[] = []) => ({
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: [`+(10-20) to ${stat}`],
            rolls: [{ stat, min: 10, max: 20 }],
            tagIds,
        });
        const base = { ...VEST.item!, tags: ['default'] };
        const own = ['Life', 'Mana', 'Spirit'];
        const map: ReferenceMap = {
            [refKey('unique', 'Tether')]: {
                ...VEST,
                type: 'unique',
                id: 'Tether',
                name: 'Tether',
                baseType: 'Plate Vest',
                baseItems: { 'Plate Vest': base },
                uniqueItem: {
                    ...base,
                    origin: { id: origin, format: `${origin} {0}` },
                },
                definition: {
                    unique: 'Tether',
                    base: 'Plate Vest',
                    explicits: own.map((id) => ({ id })),
                },
                uniqueMods: Object.fromEntries(own.map((id) => [id, mod(id)])),
            },
            [refKey('vaalMod', 'UniqueMutatedVaalArmour')]: {
                type: 'vaalMod',
                id: 'UniqueMutatedVaalArmour',
                name: '',
                vaalMod: mod('Armour', ['mutatedunique_vaal']),
            },
        };

        expect(
            itemProblems(
                {
                    ...vest('unique', []),
                    base: { type: 'unique', id: 'Tether' },
                    corrupted,
                    absentLines,
                    uniqueMods: [
                        { id: 'UniqueMutatedVaalArmour', values: [15] },
                        ...own
                            .filter((id) => !absentLines.includes(id))
                            .map((id) => ({ id, values: [15] })),
                    ],
                },
                map,
                {},
                null,
                null,
            )?.map(({ problem }) => problem),
        ).toEqual(problems);
    },
);
