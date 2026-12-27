import { expect, test } from 'vitest';
import { itemErrors } from '@/lib/itemRules';
import { slotLimits } from '@/lib/paperdoll';
import type { ItemLimits } from '@/lib/paperdoll';
import { MAX_ITEM_NAME_LENGTH } from '@/types/planner';
import type { ItemMod, ItemPlan } from '@/types/planner';

function item(overrides: Partial<ItemPlan> = {}): ItemPlan {
    return {
        rarity: 'rare',
        base: null,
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

/** A body armour's limits, as item-core gives them: four sockets once corrupted, 30% quality. */
const BODY_ARMOUR: ItemLimits = {
    sockets: 4,
    jewels: 0,
    quality: 30,
    rarities: ['normal', 'magic', 'rare', 'unique'],
    affixes: { prefixes: 3, suffixes: 3 },
    magicAffixes: { prefixes: 1, suffixes: 1 },
};

/** The item's errors against its base's limits, a body armour's by default. */
function errorsOf(plan: ItemPlan, limits: ItemLimits = BODY_ARMOUR) {
    return itemErrors(plan, limits);
}

/** A matched stat, defaulting to a single-range life prefix. */
function stat(overrides: Partial<ItemMod> = {}): ItemMod {
    return {
        modId: 'IncreasedLife1',
        text: '+15 to maximum Life',
        name: null,
        type: 'prefix',
        family: 'IncreasedLife',
        tier: 1,
        rolls: [{ stat: 'base_maximum_life', min: 10, max: 19 }],
        values: [15],
        ...overrides,
    };
}

const fireResist = (overrides: Partial<ItemMod> = {}) =>
    stat({
        modId: 'FireResist1',
        text: '+8% to Fire Resistance',
        type: 'suffix',
        family: 'FireResistance',
        rolls: [{ stat: 'base_maximum_mana', min: 6, max: 10 }],
        values: [8],
        ...overrides,
    });

test('a legal item has no errors', () => {
    expect(
        errorsOf(
            item({
                stats: [fireResist()],
                sockets: [{ type: 'rune', id: 'RuneA' }],
            }),
        ),
    ).toEqual([]);
});

test('a rarity the base does not take is an error', () => {
    const flask: ItemLimits = {
        sockets: 0,
        jewels: 0,
        quality: 20,
        rarities: ['normal', 'magic', 'unique'],
        affixes: { prefixes: 1, suffixes: 1 },
        magicAffixes: { prefixes: 1, suffixes: 1 },
    };

    expect(errorsOf(item({ rarity: 'rare' }), flask)).toContain(
        'This item cannot be rare.',
    );
    expect(errorsOf(item({ rarity: 'magic' }), flask)).toEqual([]);
    expect(errorsOf(item({ rarity: 'rare' }))).toEqual([]);
});

test('an item name above the max length is an error', () => {
    const over = item({
        name: 'x'.repeat(MAX_ITEM_NAME_LENGTH + 1),
    });

    expect(errorsOf(over)).toContain(
        `Item name cannot exceed ${MAX_ITEM_NAME_LENGTH} characters.`,
    );
    expect(errorsOf(item({ name: 'x'.repeat(MAX_ITEM_NAME_LENGTH) }))).toEqual(
        [],
    );
});

test('a value outside its tier range is an error', () => {
    const errors = errorsOf(item({ stats: [fireResist({ values: [99] })] }));

    expect(errors).toContain("A modifier's value is outside its tier's range.");
});

test('an unmatched (plain-text) stat is never an error', () => {
    const errors = errorsOf(
        item({
            stats: [
                {
                    modId: null,
                    text: 'Some custom or dead-affix line',
                    name: null,
                    type: null,
                    family: null,
                    tier: null,
                    rolls: null,
                    values: [],
                },
            ],
        }),
    );

    expect(errors).toEqual([]);
});

test('a normal item with any modifier is an error', () => {
    const errors = errorsOf(
        item({
            rarity: 'normal',
            stats: [fireResist()],
        }),
    );

    expect(errors).toContain('A normal item cannot carry modifiers.');
});

test('a normal item may carry a line kept as text, an anointment', () => {
    const anointment = stat({
        modId: null,
        text: 'Allocates Beef',
        type: null,
        family: null,
        tier: null,
        rolls: null,
        values: [],
    });

    expect(errorsOf(item({ rarity: 'normal', stats: [anointment] }))).toEqual(
        [],
    );
});

test('a magic item carries at most one prefix', () => {
    const errors = errorsOf(
        item({
            rarity: 'magic',
            stats: [
                stat({
                    modId: 'IncreasedLife1',
                    family: 'IncreasedLife1',
                }),
                stat({
                    modId: 'IncreasedLife2',
                    family: 'IncreasedLife2',
                    rolls: [{ stat: 'base_maximum_life', min: 20, max: 29 }],
                    values: [25],
                }),
            ],
        }),
    );

    expect(errors).toContain('Magic items carry at most 1 prefix modifier.');
});

test('two modifiers from the same family are an error', () => {
    const errors = errorsOf(
        item({
            stats: [
                stat({ modId: 'IncreasedLife1', family: 'IncreasedLife' }),
                stat({
                    modId: 'IncreasedLife2',
                    family: 'IncreasedLife',
                    rolls: [{ stat: 'base_maximum_life', min: 20, max: 29 }],
                    values: [25],
                }),
            ],
        }),
    );

    expect(errors).toContain('Two modifiers share a mutual-exclusion group.');
});

test('more sockets than the item takes is an error', () => {
    const sockets = [
        { type: 'rune' as const, id: 'A' },
        { type: 'rune' as const, id: 'B' },
        { type: 'rune' as const, id: 'C' },
        { type: 'rune' as const, id: 'D' },
    ];
    const helmet: ItemLimits = { ...BODY_ARMOUR, sockets: 3 };

    expect(errorsOf(item({ sockets: sockets.slice(0, 3) }), helmet)).toEqual(
        [],
    );
    expect(errorsOf(item({ sockets }), helmet)).toContain(
        'This item holds at most 3 rune sockets.',
    );
});

test('any socket on an item that takes none is an error', () => {
    const ring: ItemLimits = { ...BODY_ARMOUR, sockets: 0, quality: 0 };

    expect(
        errorsOf(item({ sockets: [{ type: 'rune', id: 'A' }] }), ring),
    ).toContain('This item cannot hold rune sockets.');
});

test("an item whose base is unknown is held to its slot's loose limits", () => {
    const rune = { type: 'rune' as const, id: 'A' };

    expect(
        errorsOf(
            item({
                sockets: [rune],
                props: {
                    quality: 50,
                    armour: 0,
                    evasion: 0,
                    energyShield: 0,
                    block: 0,
                },
            }),
            slotLimits('helmet'),
        ),
    ).toEqual([]);
    expect(errorsOf(item({ sockets: [rune] }), slotLimits('amulet'))).toContain(
        'This item cannot hold rune sockets.',
    );
    expect(errorsOf(item({ rarity: 'rare' }), slotLimits('flask1'))).toContain(
        'This item cannot be rare.',
    );
});

test('a unique with author modifiers is an error, but its properties are allowed', () => {
    const withMod = errorsOf(
        item({
            rarity: 'unique',
            stats: [stat({ values: [100] })],
        }),
    );
    // A unique's defences are the only way to record them, so they're legal.
    const withProps = errorsOf(
        item({
            rarity: 'unique',
            name: 'Constricting Command',
            props: {
                quality: 20,
                armour: 500,
                evasion: 0,
                energyShield: 0,
                block: 0,
            },
        }),
    );

    expect(withMod).toContain(
        'A unique item carries its own modifiers and cannot add more.',
    );
    expect(withProps).toEqual([]);
});

test("quality above the item's limit is an error", () => {
    const quality = (value: number) =>
        item({
            props: {
                quality: value,
                armour: 0,
                evasion: 0,
                energyShield: 0,
                block: 0,
            },
        });

    expect(errorsOf(quality(31))).toContain('Quality cannot exceed 30%.');
    expect(errorsOf(quality(30))).toEqual([]);
    expect(
        errorsOf(quality(5), { ...BODY_ARMOUR, sockets: 0, quality: 0 }),
    ).toContain('This item cannot have quality.');
});

test('all three defence types at once are legal (triple-hybrid bases exist)', () => {
    const errors = errorsOf(
        item({
            props: {
                quality: 0,
                armour: 100,
                evasion: 100,
                energyShield: 100,
                block: 0,
            },
        }),
    );

    expect(errors).toEqual([]);
});

test('a hybrid item with two defence types is legal', () => {
    const errors = errorsOf(
        item({
            props: {
                quality: 20,
                armour: 100,
                evasion: 100,
                energyShield: 0,
                block: 0,
            },
        }),
    );

    expect(errors).toEqual([]);
});

test('a clean unique is legal', () => {
    expect(
        errorsOf(
            item({
                rarity: 'unique',
                base: { type: 'unique', id: 'Bramblejack' },
            }),
        ),
    ).toEqual([]);
});

test('affixes are held to the limits of the item, not of its rarity alone', () => {
    const affixes = (prefixes: number, suffixes: number) =>
        [
            ...Array.from({ length: prefixes }, () => 'prefix' as const),
            ...Array.from({ length: suffixes }, () => 'suffix' as const),
        ].map((type, index) => stat({ type, family: `Family${index}` }));
    const jewel = { ...BODY_ARMOUR, affixes: { prefixes: 2, suffixes: 2 } };
    const corrupted = {
        ...BODY_ARMOUR,
        affixes: { prefixes: 3, suffixes: 3, total: 5 },
    };

    expect(errorsOf(item({ stats: affixes(3, 2) }), jewel)).toEqual([
        'Rare items carry at most 2 prefix modifiers.',
    ]);
    expect(errorsOf(item({ stats: affixes(3, 2) }), corrupted)).toEqual([]);
    expect(errorsOf(item({ stats: affixes(3, 3) }), corrupted)).toEqual([
        'This item carries at most 5 modifiers.',
    ]);
});
