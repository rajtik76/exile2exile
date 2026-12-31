import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import { expect, test, vi } from 'vitest';
import type { Item } from '@/components/build/ItemDisplay';
import {
    ITEM_TOOLTIP_DATA,
    NO_STAT_DESCRIPTIONS,
} from '@/components/build/itemTooltipData.fixture';
import {
    emptyItem,
    referenceToDisplayItem,
    toDisplayItem,
} from '@/components/planner/equipment/displayItem';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { drawTooltip } from '@/lib/drawTooltip';
import { UNKNOWN_ITEM } from '@/lib/itemTooltip';
import type { ModInfo } from '@/lib/modLines';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { EQUIPMENT_SLOTS } from '@/types/planner';
import type { ItemPlan } from '@/types/planner';

const slot = EQUIPMENT_SLOTS.find((s) => s.key === 'body')!;

/** The tooltip's lines of one group: a text line as written, a rolled mod as id + values. */
function lines(
    display: Item,
    group: 'implicits' | 'explicits',
): Array<string | { id: string; values?: readonly number[] }> {
    return (display.tooltip[group] ?? []).map((entry) =>
        typeof entry === 'string'
            ? entry.startsWith('text:')
                ? display.tooltip.mods[entry].stats.join('\n')
                : entry
            : 'text' in entry
              ? entry.text
              : { id: entry.id, values: entry.values },
    );
}

const life: ModInfo = {
    id: 'Life1',
    name: 'Hale',
    group: 'IncreasedLife',
    type: 'prefix',
    tier: 1,
    level: 1,
    stats: ['+(10-19) to maximum Life'],
    rolls: [{ stat: 'base_maximum_life', min: 10, max: 19 }],
    families: ['IncreasedLife'],
};

function item(overrides: Partial<ItemPlan> = {}): ItemPlan {
    return {
        rarity: 'unique',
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

const VIPER_CAP = baseReference('Viper Cap', {
    itemClass: 'Helmet',
    inventoryType: 'Helm',
}).item!;

const CONSTRICTING_MODS: PlanReference['uniqueMods'] = {
    UniqueIncreasedLife1: {
        name: null,
        generationType: 'Unique',
        level: 1,
        stats: ['+(80-120) to maximum Life'],
        rolls: [{ stat: 'base_maximum_life', min: 80, max: 120 }],
    },
    UniqueLifeRegeneration1: {
        name: null,
        generationType: 'Unique',
        level: 1,
        stats: ['(8-12) Life Regeneration per second'],
        rolls: [
            {
                stat: 'base_life_regeneration_rate_per_minute',
                min: 480,
                max: 720,
                displayMin: 8,
                displayMax: 12,
            },
        ],
    },
};

function uniqueRef(overrides: Partial<PlanReference> = {}): PlanReference {
    return {
        type: 'unique',
        id: 'Constricting Command',
        name: 'Constricting Command',
        icon: '/icons/poe2/uniques/constricting-command.png',
        baseType: 'Viper Cap',
        baseId: 'Viper Cap',
        flavour: 'A serpent coils tighter the more it is provoked.',
        implicits: [],
        tooltip: null,
        item: VIPER_CAP,
        baseItems: { 'Viper Cap': VIPER_CAP },
        uniqueItem: { ...VIPER_CAP, rarity: 'unique', flavourText: null },
        definition: {
            unique: 'Constricting Command',
            base: 'Viper Cap',
            explicits: [
                { id: 'UniqueIncreasedLife1' },
                { id: 'UniqueLifeRegeneration1' },
            ],
        },
        uniqueMods: CONSTRICTING_MODS,
        ...overrides,
    };
}

test('referenceToDisplayItem adapts a bare unique reference to the same Item shape an equipped one gets', () => {
    const display = referenceToDisplayItem(uniqueRef());

    expect(display.rarity).toBe('unique');
    expect(display.name).toBe('Constricting Command');
    expect(display.baseType).toBe('Viper Cap');
    expect(display.icon).toBe('/icons/poe2/uniques/constricting-command.png');
    // By the ids of its base and its own, whose entry has its name and flavour.
    expect(display.tooltip).toMatchObject({
        base: 'Viper Cap',
        unique: 'Constricting Command',
    });
    expect(display.tooltip.items['Constricting Command']).toMatchObject({
        name: 'Constricting Command',
        flavourText: ['A serpent coils tighter the more it is provoked.'],
    });
    // No planned item: each mod shows its range.
    expect(lines(display, 'explicits')).toEqual([
        'UniqueIncreasedLife1',
        'UniqueLifeRegeneration1',
    ]);
    expect(display.runes).toEqual([]);
    expect(display.tooltip.corrupted).toBeUndefined();
});

test('referenceToDisplayItem falls back to the unique name when no base type is synced', () => {
    const display = referenceToDisplayItem(
        uniqueRef({ baseType: null, baseId: null, definition: null }),
    );

    expect(display.baseType).toBe('Constricting Command');
});

test('a unique item shows its base, distinct from its own name', () => {
    const plan = item({ base: { type: 'unique', id: 'Constricting Command' } });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef(),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(display.name).toBe('Constricting Command');
    expect(display.baseType).toBe('Viper Cap');
});

test('a unique with no base type falls back to its own name (no false subtitle)', () => {
    const plan = item({ base: { type: 'unique', id: 'Constricting Command' } });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            baseType: null,
            baseId: null,
            definition: null,
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(display.baseType).toBe('Constricting Command');
});

test('a unique item has its mods at their planned raw values, the top of the range where it plans none', () => {
    const plan = item({
        base: { type: 'unique', id: 'Constricting Command' },
        uniqueMods: [{ id: 'UniqueIncreasedLife1', values: [110] }],
    });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef(),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([
        { id: 'UniqueIncreasedLife1', values: [110] },
        { id: 'UniqueLifeRegeneration1', values: [720] },
    ]);
});

test('a line its definition lacks keeps its mark on a unique', () => {
    const text = 'Recover 2% of maximum Life on Kill';
    const plan = item({
        base: { type: 'unique', id: 'Constricting Command' },
        stats: [
            {
                modId: null,
                text,
                name: null,
                type: null,
                family: null,
                tier: null,
                rolls: null,
                values: [2],
                desecrated: true,
            },
        ],
    });

    for (const reference of [uniqueRef(), uniqueRef({ definition: null })]) {
        const display = toDisplayItem(
            slot,
            plan,
            { [refKey('unique', 'Constricting Command')]: reference },
            {},
        );

        expect(display.tooltip.explicits).toContainEqual({
            text,
            desecrated: true,
        });
    }
});

test('a unique without a definition still renders, just without mods', () => {
    const plan = item({ base: { type: 'unique', id: 'Constricting Command' } });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            definition: null,
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([]);
    expect(display.name).toBe('Constricting Command');
});

test('a unique has the mods of its options picked', () => {
    const plan = item({
        base: { type: 'unique', id: 'Constricting Command' },
        picks: { variant: '2' },
    });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            definition: {
                unique: 'Constricting Command',
                base: 'Viper Cap',
                explicits: [
                    { id: 'UniqueIncreasedLife1', when: { variant: ['1'] } },
                    { id: 'UniqueLifeRegeneration1', when: { variant: ['2'] } },
                ],
                choices: [
                    {
                        id: 'variant',
                        label: 'Variant',
                        options: [
                            { id: '1', label: 'Life' },
                            { id: '2', label: 'Regeneration' },
                        ],
                    },
                ],
            },
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([
        { id: 'UniqueLifeRegeneration1', values: [720] },
    ]);
});

test("a rare item shows its stats' own frozen text, unaffected by the unique path", () => {
    const plan = item({
        rarity: 'rare',
        base: { type: 'base', id: 'Viper Cap' },
        stats: [
            {
                modId: 'Life1',
                text: '+15 to maximum Life',
                name: null,
                type: 'prefix',
                family: 'IncreasedLife',
                tier: 1,
                rolls: [{ stat: 'base_maximum_life', min: 10, max: 19 }],
                values: [15],
            },
        ],
    });
    const map: ReferenceMap = {
        [refKey('base', 'Viper Cap')]: {
            type: 'base',
            id: 'Viper Cap',
            name: 'Viper Cap',
        },
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual(['+15 to maximum Life']);
});

test('an unmatched (plain-text) stat still shows its own text', () => {
    const plan = item({
        rarity: 'rare',
        base: { type: 'base', id: 'Viper Cap' },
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
    });
    const map: ReferenceMap = {
        [refKey('base', 'Viper Cap')]: {
            type: 'base',
            id: 'Viper Cap',
            name: 'Viper Cap',
        },
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([
        'Some custom or dead-affix line',
    ]);
});

test('a rare item keeps its catalogue mods at the numbers their lines show, named over its base', () => {
    const plan = item({
        rarity: 'rare',
        name: 'Doom Shell',
        corrupted: true,
        props: {
            quality: 20,
            armour: 0,
            evasion: 0,
            energyShield: 0,
            block: 0,
        },
        base: { type: 'base', id: 'Viper Cap' },
        stats: [
            {
                modId: 'Life1',
                text: '+15 to maximum Life',
                name: 'Hale',
                type: 'prefix',
                family: 'IncreasedLife',
                tier: 1,
                rolls: life.rolls,
                values: [15],
            },
        ],
    });
    const map: ReferenceMap = {
        [refKey('base', 'Viper Cap')]: {
            type: 'base',
            id: 'Viper Cap',
            name: 'Viper Cap',
            implicits: [],
        },
    };

    const display = toDisplayItem(slot, plan, map, { Life1: life });

    // The raw values are read back once the stat descriptions load (withRawValues).
    expect(lines(display, 'explicits')).toEqual(['Life1']);
    expect(display.tooltip.shownValues).toEqual({
        Life1: { values: [15], text: '+15 to maximum Life' },
    });
    expect(display.tooltip.base).toBe('Viper Cap');
    expect(display.tooltip.title).toBe('Doom Shell');
    expect(display.tooltip.quality).toBe(20);
    expect(display.tooltip.corrupted).toBe(true);
});

test("a base's implicits are its implicit mods, or an era's lines without them", () => {
    const plan = item({
        rarity: 'normal',
        base: { type: 'base', id: 'Ruby Ring' },
    });
    const ring: PlanReference = {
        type: 'base',
        id: 'Ruby Ring',
        name: 'Ruby Ring',
        implicits: ['+(20-30)% to Fire Resistance'],
        item: {
            name: 'Ruby Ring',
            rarity: 'normal',
            req: { str: 0, dex: 0, int: 0 },
            armour: null,
            weapon: null,
            spirit: 0,
            dropLevel: 1,
            flavourText: null,
            implicits: ['FireResistImplicitRing1'],
        },
        implicitMods: {
            FireResistImplicitRing1: {
                name: null,
                generationType: 'Unique',
                level: 1,
                stats: ['+(20-30)% to Fire Resistance'],
                rolls: [
                    { stat: 'base_fire_damage_resistance_%', min: 20, max: 30 },
                ],
            },
        },
    };

    const display = toDisplayItem(
        slot,
        plan,
        { [refKey('base', 'Ruby Ring')]: ring },
        {},
    );
    const era = toDisplayItem(
        slot,
        plan,
        { [refKey('base', 'Ruby Ring')]: { ...ring, implicitMods: {} } },
        {},
    );

    expect(lines(display, 'implicits')).toEqual(['FireResistImplicitRing1']);
    expect(lines(era, 'implicits')).toEqual(['+(20-30)% to Fire Resistance']);
});

test("a unique's skill lines are its granted skills, in place of its base's", () => {
    const sceptre = {
        ...VIPER_CAP,
        spirit: 100,
        grantedSkills: [
            {
                gem: 'SkillGemPurityOfFire',
                name: 'Purity of Fire',
                icon: null,
                maxLevel: 20,
            },
        ],
    };
    const display = referenceToDisplayItem(
        uniqueRef({
            baseType: 'Shrine Sceptre',
            item: sceptre,
            baseItems: { 'Shrine Sceptre': sceptre },
            uniqueItem: null,
            gems: {
                SkillGemPurityOfIce: {
                    name: 'Purity of Ice',
                    skillName: 'Purity of Ice',
                    icon: 'Skills/PurityOfIce.png',
                    maxLevel: 20,
                },
            },
            definition: {
                unique: 'Constricting Command',
                base: 'Shrine Sceptre',
                implicits: [{ skill: 'SkillGemPurityOfIce' }],
                explicits: [],
            },
        }),
    );

    expect(display.tooltip.grantedSkills).toEqual([
        { gem: 'SkillGemPurityOfIce' },
    ]);
    expect(display.tooltip.gems).toHaveProperty('SkillGemPurityOfIce');
    expect(lines(display, 'implicits')).toEqual([]);
});

test("a unique's Grants Skill line no gem has stays its line of text", () => {
    const display = referenceToDisplayItem(
        uniqueRef({
            baseType: 'Viper Cap',
            item: VIPER_CAP,
            baseItems: { 'Viper Cap': VIPER_CAP },
            uniqueItem: null,
            definition: {
                unique: 'Constricting Command',
                base: 'Viper Cap',
                implicits: [{ text: 'Grants Skill: Level 15 Raise Shield' }],
                explicits: [],
            },
        }),
    );

    expect(lines(display, 'implicits')).toEqual([
        'Grants Skill: Level 15 Raise Shield',
    ]);
});

test("a rune not resolved adds no slots: the others' lines still show for the item's", () => {
    const rune = (id: string): PlanReference => ({
        type: 'rune',
        id,
        name: id,
        augment: {
            name: id,
            levelRequirement: null,
            effects: ['Armour: +10% to Fire Resistance'],
            bonded: [],
            type: 'Rune',
            limit: null,
            stackSize: 10,
            description: null,
            flavourText: null,
            socketBound: false,
            canSocketInUniqueItems: true,
            canSocketInJewellery: false,
            canSocketInCorruptedSanctified: true,
            slotClasses: { Armour: [] },
            slotFlags: { Armour: 'ARMOUR' },
        },
    });
    const plan = item({
        rarity: 'rare',
        base: { type: 'base', id: 'Strider Vest' },
        sockets: [
            { type: 'rune', id: 'Desert Rune' },
            { type: 'rune', id: 'Gone Rune' },
        ],
    });
    const map: ReferenceMap = {
        [refKey('base', 'Strider Vest')]: {
            type: 'base',
            id: 'Strider Vest',
            name: 'Strider Vest',
            itemClass: 'Body Armour',
            item: {
                ...UNKNOWN_ITEM,
                itemClass: 'Body Armour',
                classFlags: ['ARMOUR'],
                inventoryType: 'BodyArmour',
            },
        },
        [refKey('rune', 'Desert Rune')]: rune('Desert Rune'),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(display.tooltip.augmentSlots).toEqual(['Armour']);
    // The one the data lacks goes along, for the tooltip to say so.
    expect(display.tooltip.augments).toEqual([
        { id: 'Desert Rune' },
        { id: 'Gone Rune' },
    ]);
    expect(Object.keys(display.tooltip.augmentData ?? {})).toEqual([
        'Desert Rune',
    ]);
});

test('what the data does not know is said in the tooltip, not left out', () => {
    const known = uniqueRef();
    const plan = item({
        base: { type: 'unique', id: 'Constricting Command' },
        uniqueMods: [{ id: 'GoneMod', values: [1] }],
        sockets: [{ type: 'rune', id: 'Gone Rune' }],
        stats: [
            {
                modId: null,
                text: 'An odd line',
                name: null,
                type: null,
                family: null,
                tier: null,
                rolls: null,
                values: [],
            },
        ],
    });
    const { tooltip } = toDisplayItem(
        slot,
        plan,
        { [refKey('unique', known.id)]: known },
        {},
    );
    const drawn = drawTooltip(
        {
            kind: 'item',
            ...tooltip,
            descriptions: NO_STAT_DESCRIPTIONS,
        },
        ITEM_TOOLTIP_DATA,
        known.name,
    ).sections.flat();
    const text = drawn.map((line) => line.map((span) => span.text).join(''));

    expect(text).toContain('Unknown mod: GoneMod');
    expect(text).toContain('Unknown augment: Gone Rune');
    // Marked by tooltip-react, which goes by the flag.
    expect(drawn[text.indexOf('An odd line')]).toContainEqual(
        expect.objectContaining({ unrecognised: true }),
    );
});

test('a tooltip that cannot be drawn says why, after what is known of it', () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {});
    const tooltip = drawTooltip(
        { kind: 'gem', id: 'GoneGem', gemData: { gems: {} } },
        ITEM_TOOLTIP_DATA,
        'Gone Gem',
        'Strikes twice',
    );

    expect(tooltip.title[0].text).toBe('Gone Gem');
    expect(
        tooltip.sections.flat().map((line) => line.map(({ text }) => text)),
    ).toEqual([
        ['Strikes twice'],
        ['This tooltip cannot be drawn.'],
        ['Not in the game data: GoneGem'],
    ]);
    error.mockRestore();
});

test('an item shows its enchantments, its catalyst and how it was made', () => {
    const source = toDisplayItem(
        EQUIPMENT_SLOTS[0],
        {
            ...emptyItem(),
            mirrored: true,
            qualityType: 'JewelleryQualityMana',
            enchants: [
                { id: 'CorruptionMana', values: [22] },
                { id: 'GrantedPassive', values: [7] },
                { id: 'NotInTheData', values: [1] },
            ],
        },
        {
            'enchant:CorruptionMana': {
                type: 'enchant',
                id: 'CorruptionMana',
                name: '',
                enchant: {
                    name: null,
                    generationType: 'Corrupted',
                    level: 1,
                    stats: ['+(20-25) to maximum Mana'],
                    rolls: [{ stat: 'mana', min: 20, max: 25 }],
                },
            },
            'enchant:GrantedPassive': {
                type: 'enchant',
                id: 'GrantedPassive',
                name: '',
                enchant: {
                    name: null,
                    generationType: 'Unique',
                    level: 1,
                    stats: [],
                    rolls: [{ stat: 'passive', min: 0, max: 0 }],
                },
            },
            'passive:7': { type: 'passive', id: '7', name: 'Beef' },
        },
        {},
    ).tooltip;

    expect(source).toMatchObject({
        mirrored: true,
        qualityKey: 'JewelleryQualityMana',
        enchants: [
            { id: 'CorruptionMana', values: [22] },
            { id: 'GrantedPassive', values: [7] },
            // One the data lacks goes along, for the tooltip to say so.
            { id: 'NotInTheData', values: [1] },
        ],
        passives: { 7: { name: 'Beef' } },
    });
    expect(source.mods.CorruptionMana).toBeDefined();
});

test('a unique whose option picks a roll reads by that option where nothing rolled it', () => {
    const reference = uniqueRef({
        uniqueMods: {
            Seeded: {
                name: null,
                generationType: 'Unique',
                level: 1,
                stats: ['8000 deeds of Olroth'],
                rolls: [
                    { stat: 'seed', min: 100, max: 8000 },
                    { stat: 'conqueror', min: 1, max: 3 },
                ],
            },
        },
        definition: {
            unique: 'Constricting Command',
            base: 'Viper Cap',
            explicits: [
                {
                    id: 'Seeded',
                    rolls: [
                        [100, 8000],
                        [1, 1],
                    ],
                    shown: '(100-8000) deeds of Vorana',
                    when: { variant: ['1'] },
                } as never,
            ],
            choices: [
                {
                    id: 'variant',
                    label: 'Variant',
                    options: [{ id: '1', label: 'Vorana' }],
                },
            ],
        },
    });

    // An inline reference has no stat descriptions to write a rolled value by.
    const tooltip = buildTooltip(
        { kind: 'item', ...referenceToDisplayItem(reference).tooltip },
        ITEM_TOOLTIP_DATA,
    );

    expect(
        tooltip.sections.flatMap((section) =>
            section.map((line) => line.map((span) => span.text).join('')),
        ),
    ).toContain('(100-8000) deeds of Vorana');
});
