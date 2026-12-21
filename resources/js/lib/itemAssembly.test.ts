import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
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
        itemProblems(vest('magic', [stat('Life1')]), MAP, MODS, null),
    ).toEqual([]);
});

test('a magic item with a second prefix is past what it takes, said of that mod', () => {
    const problems = itemProblems(
        vest('magic', [stat('Life1'), stat('Mana1')]),
        MAP,
        MODS,
        null,
    );

    expect(problems).toEqual([
        { part: 'explicit', index: 1, id: 'Mana1', problem: 'limit' },
    ]);
    expect(problemMessages(problems ?? [], MODS)).toEqual([
        'Modifier "+(10-19) to Mana" is past what the item takes.',
    ]);
});

test('an item whose mods do not say where they roll cannot be checked', () => {
    const { domain, ...old } = MODS.Life1;

    expect(domain).toBe('Item');
    expect(
        itemProblems(vest('magic', [stat('Life1')]), MAP, { Life1: old }, null),
    ).toBeNull();
});

test('a desecrated mod goes on a rare item, one unless it is corrupted', () => {
    // A bone desecrates a rare item only, of any count of mods.
    expect(
        itemProblems(vest('rare', [stat('Bone1')]), MAP, MODS, null),
    ).toEqual([]);
    expect(
        itemProblems(vest('magic', [stat('Bone1')]), MAP, MODS, null),
    ).toEqual([expect.objectContaining({ id: 'Bone1' })]);

    const two = vest('rare', [stat('Bone1'), stat('Bone2')]);

    expect(itemProblems(two, MAP, MODS, null)).toEqual([
        expect.objectContaining({ id: 'Bone2', problem: 'limit' }),
    ]);
    expect(itemProblems({ ...two, corrupted: true }, MAP, MODS, null)).toEqual(
        [],
    );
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
        itemProblems(vest('magic', [stat('Map1')]), map, mods, null),
    ).toEqual([]);
    expect(
        itemProblems(vest('magic', [stat('Life1')]), map, mods, null),
    ).toEqual([expect.objectContaining({ id: 'Life1' })]);
});
