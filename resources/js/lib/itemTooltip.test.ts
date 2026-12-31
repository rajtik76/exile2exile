import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import { expect, test } from 'vitest';
import {
    ITEM_TOOLTIP_DATA,
    NO_STAT_DESCRIPTIONS,
} from '@/components/build/itemTooltipData.fixture';
import {
    itemTooltipSource,
    planModSources,
    skillLines,
    textSources,
    UNKNOWN_ITEM,
    wearerOf,
    withQualityType,
    withRawValues,
} from '@/lib/itemTooltip';
import type { ItemModSource } from '@/lib/itemTooltip';
import type { ModInfo } from '@/lib/modLines';

function mod(overrides: Partial<ModInfo>): ModInfo {
    return {
        id: 'Mod1',
        name: '',
        group: null,
        type: 'suffix',
        tier: 1,
        level: 1,
        stats: [],
        rolls: [],
        families: [],
        ...overrides,
    };
}

test('a line known only as text shows as written in the tooltip', () => {
    const tooltip = buildTooltip(
        {
            kind: 'item',
            ...itemTooltipSource({
                id: 'Staunching Charm',
                item: {
                    ...UNKNOWN_ITEM,
                    name: 'Staunching Charm',
                    rarity: 'unique',
                },
                rarity: 'unique',
                implicits: textSources([
                    { text: 'Used when you start Bleeding' },
                ]),
                explicits: textSources([
                    { text: 'Creates Consecrated Ground on use' },
                ]),
            }),
            descriptions: NO_STAT_DESCRIPTIONS,
        },
        ITEM_TOOLTIP_DATA,
    );
    const text = tooltip.sections.flatMap((section) =>
        section.map((line) => line.map((span) => span.text).join('')),
    );

    expect(text).toContain('Used when you start Bleeding');
    expect(text).toContain('Creates Consecrated Ground on use');
});

/** The description blocks of three stats: one as is, one "reduced" when negative, one per minute shown per second. */
const DESCRIPTIONS: readonly StatDescriptions[] = [
    {
        blocks: [
            {
                stats: ['base_maximum_life'],
                lines: ['# "{0:+d} to maximum Life"'],
                order: 1,
            },
            {
                stats: ['self_bleed_duration_+%'],
                lines: [
                    '1|# "{0}% increased Duration of Bleeding on You"',
                    '#|-1 "{0}% reduced Duration of Bleeding on You" negate 1',
                ],
                order: 2,
            },
            {
                stats: ['generate_x_charges_for_any_flask_per_minute'],
                lines: [
                    '# "Flasks gain {0} charges per Second" per_minute_to_per_second_2dp_if_required 1',
                ],
                order: 3,
            },
        ],
        stats: {
            base_maximum_life: 0,
            'self_bleed_duration_+%': 1,
            generate_x_charges_for_any_flask_per_minute: 2,
        },
    },
] as unknown as readonly StatDescriptions[];

/** A planned stat of `modInfo` at the numbers its line shows. */
function planned(modInfo: ModInfo, text: string, values: number[]) {
    return {
        modId: modInfo.id,
        text,
        name: null,
        type: modInfo.type,
        family: null,
        tier: 1,
        rolls: modInfo.rolls,
        values,
    };
}

const life = mod({
    id: 'Life1',
    rolls: [{ stat: 'base_maximum_life', min: 10, max: 19 }],
});
const bleed = mod({
    id: 'Bleed1',
    rolls: [{ stat: 'self_bleed_duration_+%', min: 36, max: 40 }],
    rawRolls: [{ stat: 'self_bleed_duration_+%', min: -40, max: -36 }],
});
const charges = mod({
    id: 'Charges1',
    rolls: [
        {
            stat: 'generate_x_charges_for_any_flask_per_minute',
            min: 0.13,
            max: 0.27,
        },
    ],
    rawRolls: [
        {
            stat: 'generate_x_charges_for_any_flask_per_minute',
            min: 8,
            max: 16,
        },
    ],
});

/** The tooltip input of an item with these planned stats, its mods at raw values. */
function rawInput(
    stats: ReturnType<typeof planned>[],
    descriptions: readonly StatDescriptions[] | null = DESCRIPTIONS,
) {
    return withRawValues(
        itemTooltipSource({
            id: 'Vaal Cuirass',
            item: { ...UNKNOWN_ITEM, name: 'Vaal Cuirass' },
            rarity: 'rare',
            implicits: [],
            explicits: planModSources(stats, {
                Life1: life,
                Bleed1: bleed,
                Charges1: charges,
            }),
        }),
        descriptions,
    );
}

test("a planned mod's shown numbers become its raw values through the stat descriptions", () => {
    expect(
        rawInput([
            planned(life, '+15 to maximum Life', [15]),
            planned(bleed, '38% reduced Duration of Bleeding on You', [38]),
            planned(charges, 'Flasks gain 0.2 charges per Second', [0.2]),
        ]).explicits,
    ).toEqual([
        { id: 'Life1', values: [15] },
        { id: 'Bleed1', values: [-38] },
        { id: 'Charges1', values: [12] },
    ]);
});

test('a planned mod whose numbers no value of its range shows reads as its stored line', () => {
    const input = rawInput([planned(life, '+99 to maximum Life', [99])]);

    expect(input.explicits).toEqual(['text:Life1']);
    expect(input.mods['text:Life1'].stats).toEqual(['+99 to maximum Life']);
});

test('before the stat descriptions load, a planned mod shows its whole range', () => {
    expect(
        rawInput([planned(life, '+15 to maximum Life', [15])], null).explicits,
    ).toEqual(['Life1']);
});

test('a mod whose raw scale the catalogue does not know shows its stored text', () => {
    expect(
        planModSources([planned(life, '+15 to maximum Life', [15])], {
            Life1: { ...life, rawRolls: null },
        }),
    ).toEqual([{ text: '+15 to maximum Life', isCertain: true }]);
});

test('the skill lines are those the tooltip draws, none before its data loads', () => {
    const source = {
        gems: {
            SkillGemRaiseHusk: {
                name: 'Raise Husk',
                skillName: null,
                icon: null,
                maxLevel: 20,
            },
        },
        ...itemTooltipSource({
            id: 'Grasp',
            item: { ...UNKNOWN_ITEM, name: 'Grasp', rarity: 'unique' },
            rarity: 'unique',
            implicits: [],
            explicits: [],
            grantedSkills: [{ gem: 'SkillGemRaiseHusk', level: 5 }],
        }),
    };
    const data = {
        ...ITEM_TOOLTIP_DATA,
        strings: {
            ItemDisplayGrantedSkill: 'Grants Skill: Level {1} {0}',
            ItemDisplayGrantedSkillNoScaling: 'Grants Skill: {0}',
        },
    } as typeof ITEM_TOOLTIP_DATA;

    expect(
        skillLines(source, data).map((line) =>
            line.map((span) => span.text).join(''),
        ),
    ).toEqual(['Grants Skill: Level 5 Raise Husk']);
    expect(skillLines(source, null)).toEqual([]);
});

test("a catalyst's quality raises the mods of its tags, a line known only as text as it is", () => {
    const source = {
        base: 'Gold Amulet',
        items: { 'Gold Amulet': UNKNOWN_ITEM },
        mods: {
            'text:Odd line': {
                name: null,
                generationType: 'Unique',
                level: 0,
                stats: ['Odd line'],
                rolls: [],
            },
        },
        quality: 20,
        qualityKey: 'JewelleryQualityMana',
    };
    const type = {
        name: 'Quality (Mana Modifiers)',
        catalyst: 'Neural Catalyst',
        itemClasses: ['Amulet'],
        tags: ['mana'],
        implicits: true,
        explicits: true,
    };

    expect(withQualityType(source, null)).not.toHaveProperty('qualityType');
    expect(
        withQualityType(source, { JewelleryQualityMana: type }),
    ).toMatchObject({
        qualityType: type,
        mods: { 'text:Odd line': { tagIds: [] } },
    });
});

test('a mark goes with its modifier, matched or known as text', () => {
    const marked = {
        ...planned(life, '+15 to maximum Life', [15]),
        fractured: true,
    };
    const text = {
        ...planned(life, 'A line of its own', []),
        modId: null as unknown as string,
        crafted: true,
    };

    expect(rawInput([marked, text]).explicits).toEqual([
        { id: 'Life1', values: [15], fractured: true },
        { text: 'A line of its own', type: 'Suffix', tier: 1, crafted: true },
    ]);
    // One past its range reads as its line, its mark kept.
    expect(
        rawInput([{ ...marked, text: '+99 to maximum Life', values: [99] }])
            .explicits,
    ).toEqual([{ id: 'text:Life1', fractured: true }]);
});

/** The bands the usual view draws behind the lines of a rare item's mods, in the item's order of mods. */
function bandsOf(mods: ModInfo[], shown: number) {
    const tooltip = buildTooltip(
        {
            kind: 'item',
            ...withRawValues(
                itemTooltipSource({
                    id: 'Vaal Cuirass',
                    item: { ...UNKNOWN_ITEM, name: 'Vaal Cuirass' },
                    rarity: 'rare',
                    implicits: [],
                    explicits: planModSources(
                        mods.map((mod) =>
                            planned(mod, `+${shown} to maximum Life`, [shown]),
                        ),
                        Object.fromEntries(mods.map((mod) => [mod.id, mod])),
                    ),
                }),
                DESCRIPTIONS,
            ),
            descriptions: DESCRIPTIONS,
        },
        {
            ...ITEM_TOOLTIP_DATA,
            art: {
                ...ITEM_TOOLTIP_DATA.art,
                item: {
                    desecratedSymbol: 'Gem',
                    desecratedBand: 'Green',
                    breachBand: 'Purple',
                    modBand: 'Dark',
                    vaalSymbol: 'Mask',
                    hinekorasLock: 'Eye',
                },
            },
        },
    );

    return {
        symbol: tooltip.symbol,
        bands: tooltip.sections
            .flat(2)
            .flatMap((span) => (span.band ? [span.band] : [])),
    };
}

const DESECRATED: ModInfo = { ...life, id: 'Life2', domain: 'Unveiled' };
const OF_GENESIS_TREE: ModInfo = {
    ...life,
    id: 'Life3',
    domain: 'Unveiled',
    spawnWeights: [{ tag: 'breach_desecration', weight: 1 }],
};

// 99 is past the range: the mod reads as its stored line, still on its band.
test.each([15, 99])(
    'a desecrated mod is marked by its pool, picked without a mark of its own (+%i)',
    (shown) => {
        const ordinary = { ...life, domain: 'Item' };

        expect(bandsOf([ordinary], shown)).toEqual({ bands: [] });
        expect(bandsOf([DESECRATED], shown)).toEqual({
            symbol: 'Gem',
            bands: ['Green'],
        });
        expect(bandsOf([OF_GENESIS_TREE], shown)).toEqual({
            symbol: 'Gem',
            bands: ['Purple'],
        });
    },
);

test('lines that read the same keep their own desecrated mark', () => {
    const ordinary = { ...life, domain: 'Item' };

    for (const mods of [
        [ordinary, DESECRATED, OF_GENESIS_TREE],
        [OF_GENESIS_TREE, DESECRATED, ordinary],
    ]) {
        expect(bandsOf(mods, 99).bands).toEqual(['Purple', 'Green']);
    }
});

test('the advanced view labels a mod shown as text by its own type, a line no mod is known of by none', () => {
    const labelsOf = (rarity: 'rare' | 'unique', explicits: ItemModSource[]) =>
        buildTooltip(
            {
                kind: 'item',
                ...withRawValues(
                    itemTooltipSource({
                        id: 'Vaal Cuirass',
                        item: {
                            ...UNKNOWN_ITEM,
                            name: 'Vaal Cuirass',
                            rarity: rarity === 'unique' ? 'unique' : 'normal',
                        },
                        rarity,
                        implicits: [],
                        explicits,
                    }),
                    DESCRIPTIONS,
                ),
                descriptions: DESCRIPTIONS,
                advanced: true,
            },
            {
                ...ITEM_TOOLTIP_DATA,
                strings: {
                    ...ITEM_TOOLTIP_DATA.strings,
                    UnifiedCraftingCategoryImplicit: 'Implicit',
                    UnifiedCraftingCategoryPrefix: 'Prefix',
                    UnifiedCraftingCategorySuffix: 'Suffix',
                    ItemDisplayStringUnique: 'Unique',
                },
            },
        )
            .sections.flat(2)
            .flatMap((span) => (span.edge && span.text ? [span.text] : []));
    const pastRange = planModSources(
        [planned(life, '+99 to maximum Life', [99])],
        { Life1: life },
    );

    expect(labelsOf('rare', pastRange)).toEqual([
        life.type === 'prefix' ? 'Prefix' : 'Suffix',
    ]);
    expect(labelsOf('rare', textSources([{ text: 'Odd line' }]))).toEqual([]);
    expect(labelsOf('unique', textSources([{ text: 'Odd line' }]))).toEqual([]);
});

test('only Fists of Stone go by the level of who wears them', () => {
    const fists = {
        base: 'Fists',
        items: { Fists: { ...UNKNOWN_ITEM, unmodifiable: true } },
    };

    expect(wearerOf(fists, 90)).toEqual({
        character: { level: 90, str: 0, dex: 0, int: 0 },
    });
    expect(wearerOf(fists, null)).toEqual({});
    expect(
        wearerOf({ base: 'Ring', items: { Ring: UNKNOWN_ITEM } }, 90),
    ).toEqual({});
});
