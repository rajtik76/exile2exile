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
    rawModValues,
    textSources,
    UNKNOWN_ITEM,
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

test('a stat shown on the raw scale keeps its value', () => {
    const life = mod({
        rolls: [{ stat: 'base_maximum_life', min: 10, max: 19 }],
    });

    expect(rawModValues(life, [15])).toEqual([15]);
});

test('a divided stat goes back to its raw scale', () => {
    const leech = mod({
        rolls: [{ stat: 'leech_permyriad', min: 7, max: 8 }],
        rawRolls: [{ stat: 'leech_permyriad', min: 700, max: 800 }],
    });
    const charges = mod({
        rolls: [{ stat: 'charges_per_minute', min: 0.13, max: 0.27 }],
        rawRolls: [{ stat: 'charges_per_minute', min: 8, max: 16 }],
    });

    expect(rawModValues(leech, [7.5])).toEqual([750]);
    expect(rawModValues(charges, [0.2])).toEqual([12]);
});

test('a "reduced" stat goes back to its negative raw value', () => {
    const duration = mod({
        rolls: [{ stat: 'self_bleed_duration_+%', min: 36, max: 40 }],
        rawRolls: [{ stat: 'self_bleed_duration_+%', min: -40, max: -36 }],
    });

    expect(rawModValues(duration, [38])).toEqual([-38]);
});

test('a fixed roll whose scales differ takes its raw value', () => {
    const reflect = mod({
        rolls: [
            { stat: 'damage_per_poison', min: 20, max: 35 },
            { stat: 'poison_reflected_to_self', min: 75, max: 75 },
        ],
        rawRolls: [
            { stat: 'damage_per_poison', min: 20, max: 35 },
            { stat: 'poison_reflected_to_self', min: 1, max: 1 },
        ],
    });

    expect(rawModValues(reflect, [30, 75])).toEqual([30, 1]);
});

test('a ranged roll whose scales are not one factor apart gives no values', () => {
    const empower = mod({
        rolls: [{ stat: 'warcry_empowers', min: 2, max: 2 }],
        rawRolls: [{ stat: 'warcry_empowers', min: 1, max: 2 }],
    });

    expect(rawModValues(empower, [2])).toBeNull();
    expect(
        rawModValues(mod({ rolls: [{ stat: 'a', min: 1, max: 2 }] }), []),
    ).toBeNull();
});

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

test('a mod whose raw scale is unknown, or does not convert, shows its stored text', () => {
    const leech = mod({
        id: 'LifeLeech1',
        stats: ['Leech (7-8)% of Physical Attack Damage as Life'],
        rolls: [{ stat: 'leech_permyriad', min: 7, max: 8 }],
        rawRolls: null,
    });
    const stat = {
        modId: 'LifeLeech1',
        text: 'Leech 7.5% of Physical Attack Damage as Life',
        name: null,
        type: 'suffix' as const,
        family: null,
        tier: 1,
        rolls: leech.rolls,
        values: [7.5],
    };

    expect(planModSources([stat], { LifeLeech1: leech })).toEqual([
        { text: 'Leech 7.5% of Physical Attack Damage as Life' },
    ]);
    expect(
        planModSources([{ ...stat, values: [] }], {
            LifeLeech1: { ...leech, rawRolls: undefined },
        }),
    ).toEqual([{ text: 'Leech 7.5% of Physical Attack Damage as Life' }]);
});
