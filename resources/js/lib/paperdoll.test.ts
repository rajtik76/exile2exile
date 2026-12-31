import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import type { ModInfo } from '@/lib/modLines';
import {
    equipmentData,
    itemInstance,
    itemLimits,
    slotLimits,
} from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

const helmet = baseReference('Test Helmet', {
    itemClass: 'Helmet',
    inventoryType: 'Helm',
    classFlags: ['ARMOUR'],
    maxSockets: 1,
    socketCap: 3,
});

const map: ReferenceMap = {
    [refKey('base', 'Test Helmet')]: helmet,
    [refKey('unique', 'Greymake')]: {
        ...helmet,
        type: 'unique',
        id: 'Greymake',
        name: 'Greymake',
        baseType: 'Test Helmet',
        baseId: 'Test Helmet',
        icon: '/icons/poe2/Greymake.png',
    },
    [refKey('rune', 'Iron Rune')]: {
        type: 'rune',
        id: 'Iron Rune',
        name: 'Iron Rune',
        augment: {
            name: 'Iron Rune',
            levelRequirement: null,
            effects: [],
            bonded: [],
            type: 'Rune',
            limit: null,
            stackSize: 10,
            description: null,
            flavourText: null,
            socketBound: false,
            socketArtShown: 'RuneSocketFilled',
        },
    },
};

function item(overrides: Partial<ItemPlan>): ItemPlan {
    return {
        rarity: 'rare',
        base: { type: 'base', id: 'Test Helmet' },
        name: '',
        corrupted: false,
        itemLevel: null,
        props: { quality: 0, armour: 0, evasion: 0, energyShield: 0, block: 0 },
        stats: [],
        uniqueMods: [],
        sockets: [],
        priority: null,
        ...overrides,
    };
}

test('a planned item becomes an item-core item: its base, quality, corruption and runes by id', () => {
    expect(
        itemInstance(
            item({
                corrupted: true,
                props: {
                    quality: 20,
                    armour: 0,
                    evasion: 0,
                    energyShield: 0,
                    block: 0,
                },
                sockets: [{ type: 'rune', id: 'Iron Rune' }, null],
            }),
            map,
            {},
        ),
    ).toEqual({
        base: 'Test Helmet',
        rarity: 'rare',
        quality: 20,
        corrupted: true,
        sockets: ['Iron Rune', null],
    });
});

test('a unique is given by its base, its own art under its own name', () => {
    const unique = item({
        rarity: 'unique',
        base: { type: 'unique', id: 'Greymake' },
    });

    expect(itemInstance(unique, map, {})).toMatchObject({
        base: 'Test Helmet',
        unique: 'Greymake',
    });
    expect(equipmentData([unique], map, {}).items).toMatchObject({
        'Test Helmet': { icon: null },
        Greymake: { icon: '/icons/poe2/Greymake.png' },
    });
});

test('a unique Path of Building has no base for stands as its own base', () => {
    const unique = item({
        rarity: 'unique',
        base: { type: 'unique', id: 'Screamcatcher' },
    });
    const withoutBase: ReferenceMap = {
        [refKey('unique', 'Screamcatcher')]: {
            ...helmet,
            type: 'unique',
            id: 'Screamcatcher',
            name: 'Screamcatcher',
            icon: '/icons/poe2/Screamcatcher.png',
        },
    };

    expect(itemInstance(unique, withoutBase, {})).toMatchObject({
        base: 'Screamcatcher',
        unique: 'Screamcatcher',
    });
    expect(equipmentData([unique], withoutBase, {}).items).toMatchObject({
        Screamcatcher: {
            inventoryType: 'Helm',
            icon: '/icons/poe2/Screamcatcher.png',
        },
    });
});

test('an item without a known base is no item-core item', () => {
    expect(itemInstance(item({ base: null }), map, {})).toBeNull();
    expect(
        itemInstance(
            item({ base: { type: 'unique', id: 'Unsynced' } }),
            map,
            {},
        ),
    ).toBeNull();
});

test("an item's limits are item-core's, an Exceptional base counted; a unique may fill its cells up to six", () => {
    expect(itemLimits('helmet', item({}), map, {})).toEqual({
        sockets: 2,
        jewels: 0,
        quality: 30,
        rarities: ['normal', 'magic', 'rare', 'unique'],
        affixes: { prefixes: 3, suffixes: 3 },
        magicAffixes: { prefixes: 1, suffixes: 1 },
    });
    expect(
        itemLimits(
            'helmet',
            item({
                rarity: 'unique',
                base: { type: 'unique', id: 'Greymake' },
            }),
            map,
            {},
        ).sockets,
    ).toBe(4);

    const bigHelmet = baseReference('Test Helmet', {
        itemClass: 'Helmet',
        inventoryType: 'Helm',
        width: 2,
        height: 4,
    });

    expect(
        itemLimits(
            'helmet',
            item({
                rarity: 'unique',
                base: { type: 'unique', id: 'Greymake' },
            }),
            {
                ...map,
                [refKey('unique', 'Greymake')]: {
                    ...bigHelmet,
                    type: 'unique',
                    id: 'Greymake',
                    name: 'Greymake',
                    baseType: 'Test Helmet',
                },
            },
            {},
        ).sockets,
    ).toBe(6);
});

test("an item whose base is not known takes its slot's limits", () => {
    expect(itemLimits('amulet', item({ base: null }), map, {})).toEqual(
        slotLimits('amulet'),
    );
    expect(slotLimits('amulet').sockets).toBe(0);
    expect(slotLimits('body')).toEqual({
        sockets: 6,
        jewels: 0,
        quality: 100,
        rarities: null,
        affixes: { prefixes: 3, suffixes: 3 },
        magicAffixes: { prefixes: 1, suffixes: 1 },
    });
    expect(slotLimits('flask1').affixes).toEqual({ prefixes: 1, suffixes: 1 });
});

test('a mod whose values do not read back counts at the top of its range', () => {
    const life: ModInfo = {
        id: 'Life1',
        name: '',
        group: null,
        type: 'prefix',
        tier: 1,
        level: 1,
        stats: ['+(10-19) to maximum Life'],
        rolls: [{ stat: 'base_maximum_life', min: 10, max: 19 }],
        families: [],
    };
    const planned = item({
        stats: [
            {
                modId: 'Life1',
                text: '+15 to maximum Life',
                name: null,
                type: 'prefix',
                family: null,
                tier: 1,
                rolls: life.rolls,
                values: [15],
            },
        ],
    });

    // No stat descriptions yet: nothing reads the 15 back.
    expect(itemInstance(planned, map, { Life1: life })?.explicits).toEqual([
        { id: 'Life1', values: [19] },
    ]);
});

test("a Bejewelled base's jewel socket and its implicit's affixes are item-core's", () => {
    const sword = baseReference('Test Longsword', {
        itemClass: 'Two Hand Sword',
        inventoryType: 'Weapon',
        classFlags: ['WEAPON'],
        maxSockets: 1,
        socketCap: 1,
        jewelSockets: 1,
    });
    const amulet = {
        ...baseReference('Test Amulet', {
            itemClass: 'Amulet',
            inventoryType: 'Amulet',
            maxSockets: 0,
            socketCap: 0,
        }),
        implicitMods: {
            AmuletImplicitPrefixSuffixAllowed1: {
                name: null,
                generationType: 'Unique',
                level: 1,
                stats: [],
                rolls: [
                    {
                        stat: 'local_maximum_prefixes_allowed_+',
                        min: 1,
                        max: 1,
                    },
                    {
                        stat: 'local_maximum_suffixes_allowed_+',
                        min: -1,
                        max: -1,
                    },
                ],
            },
        },
    };
    amulet.item = {
        ...amulet.item!,
        implicits: ['AmuletImplicitPrefixSuffixAllowed1'],
    };
    const local: ReferenceMap = {
        [refKey('base', 'Test Longsword')]: sword,
        [refKey('base', 'Test Amulet')]: amulet,
    };
    const longsword = item({
        base: { type: 'base', id: 'Test Longsword' },
    });

    expect(itemLimits('weapon1', longsword, local, {}).jewels).toBe(1);
    expect(itemInstance(longsword, local, {})?.jewels).toEqual([null]);
    expect(
        itemLimits(
            'amulet',
            item({ base: { type: 'base', id: 'Test Amulet' } }),
            local,
            {},
        ).affixes,
    ).toEqual({ prefixes: 4, suffixes: 2 });
    expect(
        itemLimits(
            'amulet',
            item({ base: { type: 'base', id: 'Test Amulet' } }),
            local,
            {},
        ).magicAffixes,
    ).toEqual({ prefixes: 2, suffixes: 0 });
});
