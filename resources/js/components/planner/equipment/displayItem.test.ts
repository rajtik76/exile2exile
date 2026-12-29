import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import { expect, test } from 'vitest';
import type { Item } from '@/components/build/ItemDisplay';
import { ITEM_TOOLTIP_DATA } from '@/components/build/itemTooltipData.fixture';
import {
    emptyItem,
    referenceToDisplayItem,
    toDisplayItem,
} from '@/components/planner/equipment/displayItem';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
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
    expect(display.tooltip.flavourText).toEqual([
        'A serpent coils tighter the more it is provoked.',
    ]);
    // Drawn over its base, its own name as the title.
    expect(display.tooltip.name).toBe('Viper Cap');
    expect(display.tooltip.title).toBe('Constricting Command');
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
        uniqueRef({ baseType: null, definition: null }),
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
            id: `text:${text}`,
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
    expect(display.tooltip.name).toBe('Viper Cap');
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

test("a unique's Grants Skill line no gem has is its skill named alone", () => {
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

    expect(display.tooltip.grantedSkills).toEqual([
        { name: 'Raise Shield', level: 15 },
    ]);
    expect(lines(display, 'implicits')).toEqual([]);
});

test("a rune not resolved adds no slots: the others' lines still show for the item's", () => {
    const rune = (id: string): PlanReference => ({
        type: 'rune',
        id,
        name: id,
        augment: {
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
    expect(display.tooltip.augments).toHaveLength(1);
});

test("an item on a row of its base's name is read as that row: its implicits", () => {
    const ring = baseReference('Two-Stone Ring', {
        itemClass: 'Ring',
        inventoryType: 'Ring',
    });
    const reference: PlanReference = {
        ...ring,
        item: {
            ...ring.item!,
            implicits: ['FireCold1'],
            baseVariants: [
                { ...ring.item!, id: 'FourRing13a', implicits: ['FireCold1'] },
                {
                    ...ring.item!,
                    id: 'FourRing13b',
                    implicits: ['FireLightning1'],
                },
            ] as unknown as NonNullable<PlanReference['item']>['baseVariants'],
        },
        implicitMods: {
            FireCold1: {
                name: null,
                generationType: 'Unique',
                level: 1,
                stats: ['+(12-16)% to Fire and Cold Resistances'],
                rolls: [],
            },
            FireLightning1: {
                name: null,
                generationType: 'Unique',
                level: 1,
                stats: ['+(12-16)% to Fire and Lightning Resistances'],
                rolls: [],
            },
        },
    };
    const plan = item({
        rarity: 'normal',
        base: { type: 'base', id: 'Two-Stone Ring' },
        baseVariant: 'FourRing13b',
    });

    const display = toDisplayItem(
        slot,
        plan,
        { [refKey('base', 'Two-Stone Ring')]: reference },
        {},
    );

    expect(lines(display, 'implicits')).toEqual(['FireLightning1']);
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
