import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import { expect, test } from 'vitest';
import {
    ITEM_TOOLTIP_DATA,
    NO_STAT_DESCRIPTIONS,
} from '@/components/build/itemTooltipData.fixture';
import {
    grantedSkillSources,
    itemTooltipSource,
    planModSources,
    textSources,
    UNKNOWN_ITEM,
    withRawValues,
} from '@/lib/itemTooltip';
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
                name: 'Staunching Charm',
                item: UNKNOWN_ITEM,
                rarity: 'unique',
                implicits: textSources(['Used when you start Bleeding']),
                explicits: textSources(['Creates Consecrated Ground on use']),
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

test("a unique's Grants Skill lines become its granted skills, its base's by their gem", () => {
    const base = [
        {
            gem: 'SkillGemPurityOfFire',
            name: 'Purity of Fire',
            icon: null,
            maxLevel: 20,
        },
    ];

    expect(
        grantedSkillSources(
            [
                'Grants Skill: Level 15 Purity of Fire',
                'Grants Skill: Level (1-20) Purity of Ice',
                'Grants Skill: Raise Shield',
                '+40 to Spirit',
            ],
            base,
        ),
    ).toEqual({
        lines: ['+40 to Spirit'],
        skills: [
            { gem: 'SkillGemPurityOfFire', level: 15 },
            { name: 'Purity of Ice' },
            { name: 'Raise Shield' },
        ],
    });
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
            name: 'Vaal Cuirass',
            item: UNKNOWN_ITEM,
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

    expect(input.explicits).toEqual(['text:+99 to maximum Life']);
    expect(input.mods['text:+99 to maximum Life'].stats).toEqual([
        '+99 to maximum Life',
    ]);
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
    ).toEqual([{ text: '+15 to maximum Life' }]);
});
