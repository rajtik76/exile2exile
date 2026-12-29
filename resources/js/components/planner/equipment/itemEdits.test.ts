import { expect, test } from 'vitest';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { CARESS } from '@/components/planner/transformedGloves.fixture';
import { UNKNOWN_ITEM } from '@/lib/itemTooltip';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import type { ItemMod, ItemPlan } from '@/types/planner';
import {
    clampedProp,
    countModTypes,
    familiesInUse,
    fullTypesInUse,
    normalizeItem,
    withBasePicked,
    withModMark,
    withModReplaced,
    withUniqueModValues,
    itemAsJewel,
    jewelAsItem,
    withJewel,
    withPicks,
    withWornAs,
} from './itemEdits';

function item(overrides: Partial<ItemPlan> = {}): ItemPlan {
    return {
        rarity: 'rare',
        base: { type: 'base', id: 'Gilded Circlet' },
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

function reference(overrides: Partial<PlanReference> = {}): PlanReference {
    return {
        type: 'base',
        id: 'Gilded Circlet',
        name: 'Gilded Circlet',
        icon: null,
        ...overrides,
    } as PlanReference;
}

/** A matched stat with a given id, type and mutual-exclusion family. */
function stat(
    id: string,
    type: 'prefix' | 'suffix' | null,
    family: string | null = id,
): ItemMod {
    return {
        modId: type ? id : null,
        text: id,
        name: null,
        type,
        family: type ? family : null,
        tier: null,
        rolls: null,
        values: [],
    };
}

test('normalizeItem groups prefixes first (stable) and raises the rarity to what the mods need', function () {
    const normalized = normalizeItem(
        item({
            rarity: 'normal',
            stats: [
                stat('FireSuffix', 'suffix', 'FireResist'),
                stat('LifePrefix', 'prefix', 'Life'),
                stat('ColdSuffix', 'suffix', 'ColdResist'),
            ],
        }),
    );

    expect(normalized.stats.map((s) => s.modId)).toEqual([
        'LifePrefix',
        'FireSuffix',
        'ColdSuffix',
    ]);
    // One prefix + two suffixes is past the magic cap.
    expect(normalized.rarity).toBe('rare');

    const light = (rarity: ItemPlan['rarity']) =>
        normalizeItem(
            item({ rarity, stats: [stat('LifePrefix', 'prefix', 'Life')] }),
        ).rarity;

    expect(light('normal')).toBe('magic');
    // A rare picked for one mod stays rare: a bone desecrates a rare of any count.
    expect(light('rare')).toBe('rare');
    expect(normalizeItem(item({ rarity: 'normal', stats: [] })).rarity).toBe(
        'normal',
    );
});

test('normalizeItem sorts a still-unmatched mod after the known affixes', function () {
    const normalized = normalizeItem(
        item({
            stats: [
                stat('Unresolved', null),
                stat('FireSuffix', 'suffix', 'FireResist'),
                stat('LifePrefix', 'prefix', 'Life'),
            ],
        }),
    );

    expect(normalized.stats.map((s) => s.modId)).toEqual([
        'LifePrefix',
        'FireSuffix',
        null,
    ]);
});

test('picking a unique drops author mods and stale rolled values', function () {
    const next = withBasePicked(
        item({
            stats: [stat('LifePrefix', 'prefix', 'Life')],
            uniqueMods: [{ id: 'UniqueOldLine1', values: [80] }],
        }),
        reference({ type: 'unique', id: 'Thornguard' }),
    );

    expect(next.base).toEqual({ type: 'unique', id: 'Thornguard' });
    expect(next.stats).toEqual([]);
    expect(next.uniqueMods).toEqual([]);
});

test("picking a base clears defence values the new base doesn't have", function () {
    const before = item({
        props: {
            quality: 20,
            armour: 500,
            evasion: 300,
            energyShield: 100,
            block: 25,
        },
    });

    const next = withBasePicked(
        before,
        reference({
            armour: {
                armour: 0,
                evasion: 366,
                energyShield: 0,
                ward: 0,
                block: 0,
            },
        }),
    );

    // A pure-evasion base: armour/ES/block cleared, evasion and quality kept.
    expect(next.props).toEqual({
        quality: 20,
        armour: 0,
        evasion: 300,
        energyShield: 0,
        block: 0,
    });

    // An unresolved pick (no armour data) leaves every value as-is.
    expect(withBasePicked(before, reference()).props).toEqual(before.props);

    // A triple-hybrid base (all defences nonzero) keeps every typed value.
    expect(
        withBasePicked(
            before,
            reference({
                armour: {
                    armour: 100,
                    evasion: 100,
                    energyShield: 100,
                    ward: 0,
                    block: 20,
                },
            }),
        ).props,
    ).toEqual(before.props);
});

test('setting a unique-mod value replaces its prior roll only', function () {
    const next = withUniqueModValues(
        item({
            uniqueMods: [
                { id: 'UniqueLife1', values: [80] },
                { id: 'UniqueMana1', values: [40] },
            ],
        }),
        'UniqueLife1',
        [95],
    );

    expect(next.uniqueMods).toEqual([
        { id: 'UniqueLife1', values: [95] },
        { id: 'UniqueMana1', values: [40] },
    ]);
});

test('a Vaal modifier stays with any option of its unique', function () {
    const reference = {
        type: 'unique',
        id: 'Flesh',
        name: 'Flesh',
        baseType: 'Diamond',
        item: UNKNOWN_ITEM,
        baseItems: { Diamond: UNKNOWN_ITEM },
        definition: {
            unique: 'Flesh',
            base: 'Diamond',
            explicits: [
                { id: 'Red', when: { colour: ['red'] } },
                { id: 'Blue', when: { colour: ['blue'] } },
            ],
            choices: [
                {
                    id: 'colour',
                    label: 'Colour',
                    options: [
                        { id: 'red', label: 'Red' },
                        { id: 'blue', label: 'Blue' },
                    ],
                },
            ],
        },
    } as unknown as PlanReference;
    const next = withPicks(
        item({
            uniqueMods: [
                { id: 'Red', values: [1] },
                { id: 'UniqueMutatedVaalPrice', values: [2] },
            ],
        }),
        { colour: 'blue' },
        reference,
    );

    expect(next.uniqueMods).toEqual([
        { id: 'UniqueMutatedVaalPrice', values: [2] },
    ]);
});

test("clamps quality to the item's limit and floors every property at zero", function () {
    expect(clampedProp('quality', 80, 30)).toBe(30);
    expect(clampedProp('quality', -5, 30)).toBe(0);
    expect(clampedProp('armour', -10, 30)).toBe(0);
    expect(clampedProp('armour', 5000, 30)).toBe(5000);
});

test('lists the mutual-exclusion families in use, skipping the row being changed', function () {
    const stats = [
        stat('LifePrefix', 'prefix', 'Life'),
        stat('FireSuffix', 'suffix', 'FireResist'),
        stat('Unresolved', null),
    ];

    expect(familiesInUse(stats)).toEqual(['Life', 'FireResist']);
    expect(familiesInUse(stats, 0)).toEqual(['FireResist']);
});

test('reports the generation types at their cap, freeing the row being swapped', function () {
    const stats = [
        stat('LifePrefix', 'prefix', 'Life'),
        stat('FireSuffix', 'suffix', 'FireResist'),
        stat('ColdSuffix', 'suffix', 'ColdResist'),
    ];

    expect(countModTypes(stats)).toEqual({ prefix: 1, suffix: 2 });
    const magic = { prefixes: 1, suffixes: 1 };

    // Magic caps (1 + 1): both types full.
    expect(fullTypesInUse(stats, magic)).toEqual(['prefix', 'suffix']);
    // Swapping the lone prefix frees its type (the two suffixes stay full).
    expect(fullTypesInUse(stats, magic, 0)).toEqual(['suffix']);
    // Rare caps (3 + 3): nothing full.
    expect(fullTypesInUse(stats, { prefixes: 3, suffixes: 3 })).toEqual([]);
    // Each type by its own cap: a Dusk Amulet's 4 prefixes and 2 suffixes.
    expect(fullTypesInUse(stats, { prefixes: 4, suffixes: 2 })).toEqual([
        'suffix',
    ]);
    // A corrupted jewel's most of both together closes both, but for the row being changed.
    const corrupted = { prefixes: 3, suffixes: 3, total: 3 };
    expect(fullTypesInUse(stats, corrupted)).toEqual(['prefix', 'suffix']);
    expect(fullTypesInUse(stats, corrupted, 0)).toEqual([]);
});

test('picking another option keeps only the values of the mods it still brings', () => {
    const guidingPalm = reference({
        type: 'unique',
        id: 'Guiding Palm',
        definition: {
            unique: 'Guiding Palm',
            base: 'Shrine Sceptre',
            explicits: [
                { id: 'UniqueAlliesFire1', when: { variant: ['1'] } },
                { id: 'UniqueAlliesCold1', when: { variant: ['2'] } },
                { id: 'UniqueAllAttributes1' },
            ],
            choices: [
                {
                    id: 'variant',
                    label: 'Variant',
                    options: [
                        { id: '1', label: 'Fire' },
                        { id: '2', label: 'Cold' },
                    ],
                },
            ],
        },
    });
    const picked = withPicks(
        item({
            rarity: 'unique',
            base: { type: 'unique', id: 'Guiding Palm' },
            picks: { variant: '1' },
            uniqueMods: [
                { id: 'UniqueAlliesFire1', values: [20, 30] },
                { id: 'UniqueAllAttributes1', values: [8] },
            ],
        }),
        { variant: '2', other: 'x' },
        guidingPalm,
    );

    expect(picked.picks).toEqual({ variant: '2' });
    expect(picked.uniqueMods).toEqual([
        { id: 'UniqueAllAttributes1', values: [8] },
    ]);
});

test('picking a new base starts on its first options', () => {
    const picked = withBasePicked(
        item({ picks: { variant: '1' } }),
        reference({ type: 'unique', id: 'Guiding Palm' }),
    );

    expect(picked.picks).toEqual({});
});

test('gloves turned into Fists of Stone and back start on the mods they have there', () => {
    const own = item({
        rarity: 'unique',
        base: { type: 'unique', id: 'Caress' },
        uniqueMods: [{ id: 'Speed', values: [12] }],
    });
    const worn = withWornAs(own, 'Fists of Stone', CARESS, {});

    expect(worn).toMatchObject({ wornAs: 'Fists of Stone', uniqueMods: [] });
    expect(
        withWornAs(
            { ...worn, uniqueMods: [{ id: 'HandWrapsSpeed', values: [7] }] },
            undefined,
            CARESS,
            {},
        ),
    ).toMatchObject({ wornAs: undefined, uniqueMods: [] });
    // Another item is worn as it is.
    expect(withBasePicked(worn, reference()).wornAs).toBeUndefined();
});

test('Vaal modifiers turn with their gloves, each in its place', () => {
    const vaal = (id: string, vaalTwin: PlanReference['vaalTwin']) => ({
        [refKey('vaalMod', id)]: reference({ type: 'vaalMod', id, vaalTwin }),
    });
    const map = {
        ...vaal('UniqueMutatedVaalMana', {
            id: 'HandWrapsUniqueMutatedVaalMana',
            values: [35],
        }),
        ...vaal('HandWrapsUniqueMutatedVaalMana', {
            id: 'UniqueMutatedVaalMana',
            values: [60],
        }),
        ...vaal('UniqueMutatedVaalLife', null),
    };
    const own = item({
        rarity: 'unique',
        base: { type: 'unique', id: 'Caress' },
        absentLines: ['Life', 'Mana'],
        uniqueMods: [
            { id: 'UniqueMutatedVaalLife', values: [5] },
            { id: 'Speed', values: [12] },
            { id: 'UniqueMutatedVaalMana', values: [50] },
        ],
    });
    const worn = withWornAs(own, 'Fists of Stone', CARESS, map);

    expect(worn).toMatchObject({
        absentLines: own.absentLines,
        uniqueMods: [
            { id: 'UniqueMutatedVaalLife', values: [5] },
            { id: 'HandWrapsSpeed', values: [8] },
            { id: 'HandWrapsUniqueMutatedVaalMana', values: [35] },
        ],
    });
    expect(withWornAs(worn, undefined, CARESS, map).uniqueMods).toEqual([
        { id: 'UniqueMutatedVaalLife', values: [5] },
        { id: 'Speed', values: [15] },
        { id: 'UniqueMutatedVaalMana', values: [60] },
    ]);
});

test('a jewel goes in its socket by index, and taking out the last drops the trailing empty sockets', () => {
    const ruby = {
        base: { type: 'base' as const, id: 'Ruby' },
        rarity: 'magic' as const,
        stats: [],
    };
    const socketed = withJewel(item(), 2, ruby);

    expect(socketed.jewels).toEqual([null, null, ruby]);
    expect(withJewel(socketed, 2, null).jewels).toEqual([]);
});

test('an edited jewel is the jewel on its base; a unique is none', () => {
    const ruby = {
        base: { type: 'base' as const, id: 'Ruby' },
        rarity: 'normal' as const,
        stats: [],
    };

    expect(itemAsJewel(jewelAsItem(ruby))).toEqual(ruby);
    expect(itemAsJewel(jewelAsItem({ ...ruby, corrupted: true }))).toEqual({
        ...ruby,
        corrupted: true,
    });
    expect(
        itemAsJewel(item({ base: { type: 'unique', id: 'Megalomaniac' } })),
    ).toBeNull();
});

test('an item that is no longer rare loses Sanctified, a rare one keeps it', () => {
    const sanctified = item({ sanctified: true });

    expect(normalizeItem(sanctified).sanctified).toBe(true);
    expect(normalizeItem({ ...sanctified, rarity: 'magic' }).sanctified).toBe(
        false,
    );
});

test('another base takes the name of the old one away, the first pick keeps a typed one', () => {
    const imported = {
        ...emptyItem(),
        name: 'Megalomaniac',
        base: { type: 'unique' as const, id: 'Megalomaniac' },
    };

    expect(withBasePicked(imported, reference()).name).toBe('');
    expect(
        withBasePicked({ ...emptyItem(), name: 'My Vest' }, reference()).name,
    ).toBe('My Vest');
});

test('a mark is set on one modifier and taken off it', () => {
    const life = item({
        stats: [stat('Life', 'prefix'), stat('Mana', 'prefix')],
    });
    const marked = withModMark(life, 1, 'fractured', true);

    expect(marked.stats.map((mod) => mod.fractured)).toEqual([undefined, true]);
    expect(withModMark(marked, 1, 'fractured', false)).toEqual(life);
});

test('another tier of a modifier keeps its marks, another modifier does not', () => {
    const marked = item({
        stats: [{ ...stat('Life1', 'prefix', 'Life'), fractured: true }],
    });

    expect(
        withModReplaced(marked, 0, stat('Life2', 'prefix', 'Life')).stats[0],
    ).toMatchObject({ modId: 'Life2', fractured: true });
    expect(
        withModReplaced(marked, 0, stat('Mana', 'prefix')).stats[0],
    ).not.toHaveProperty('fractured');
});

test("a unique's modifier keeps its mark with a new value", () => {
    const unique = item({
        uniqueMods: [{ id: 'Heart', values: [1], desecrated: true }],
    });

    expect(withUniqueModValues(unique, 'Heart', [2]).uniqueMods).toEqual([
        { id: 'Heart', values: [2], desecrated: true },
    ]);
});

test('keeps the levels of granted skills on the same base alone', () => {
    const levels = { SkillGemStaffUnleash: 19 };
    const picked = withBasePicked(emptyItem(), reference());

    expect(picked.grantedLevels).toEqual([]);
    expect(
        withBasePicked({ ...picked, grantedLevels: levels }, reference())
            .grantedLevels,
    ).toEqual(levels);
});
