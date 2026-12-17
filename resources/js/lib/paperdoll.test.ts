import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { equipmentData, itemInstance, itemLimits } from '@/lib/paperdoll';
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
        icon: '/icons/poe2/Greymake.png',
    },
    [refKey('rune', 'Iron Rune')]: {
        type: 'rune',
        id: 'Iron Rune',
        name: 'Iron Rune',
        augment: {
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

test('a planned item becomes an item-core item: its base, quality, corruption and runes by name', () => {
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

test("an item's limits are item-core's, an Exceptional base counted; a unique may fill its cells", () => {
    expect(itemLimits(item({}), map, {})).toEqual({
        sockets: 2,
        quality: 30,
        rarities: ['normal', 'magic', 'rare', 'unique'],
    });
    expect(
        itemLimits(
            item({
                rarity: 'unique',
                base: { type: 'unique', id: 'Greymake' },
            }),
            map,
            {},
        )?.sockets,
    ).toBe(4);
});
