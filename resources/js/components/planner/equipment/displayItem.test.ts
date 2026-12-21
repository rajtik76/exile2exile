import { expect, test } from 'vitest';
import type { Item } from '@/components/build/ItemDisplay';
import {
    referenceToDisplayItem,
    toDisplayItem,
} from '@/components/planner/equipment/displayItem';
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

function uniqueRef(overrides: Partial<PlanReference> = {}): PlanReference {
    return {
        type: 'unique',
        id: 'Constricting Command',
        name: 'Constricting Command',
        implicits: [],
        implicitLines: [],
        modLines: [],
        tooltip: null,
        ...overrides,
    };
}

test('referenceToDisplayItem adapts a bare unique reference to the same Item shape an equipped one gets', () => {
    const reference = uniqueRef({
        icon: '/icons/poe2/uniques/constricting-command.png',
        baseType: 'Viper Cap',
        flavour: 'A serpent coils tighter the more it is provoked.',
        implicitLines: [],
        modLines: [
            {
                key: '+# to maximum Life',
                template: '+(80-120) to maximum Life',
                rolls: [{ min: 80, max: 120 }],
            },
        ],
    });

    const display = referenceToDisplayItem(reference);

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
    // No ItemPlan context (no props/sockets/corrupted) - and no rolled value to
    // substitute, so a ranged mod line falls back to its range placeholder, same as
    // an equipped-but-unsynced unique would.
    expect(lines(display, 'explicits')).toEqual(['+(80-120) to maximum Life']);
    expect(display.runes).toEqual([]);
    expect(display.tooltip.corrupted).toBeUndefined();
});

test('referenceToDisplayItem falls back to the unique name when no base type is synced', () => {
    const display = referenceToDisplayItem(uniqueRef({ baseType: null }));

    expect(display.baseType).toBe('Constricting Command');
});

test('a unique item shows its synced base type, distinct from its own name', () => {
    const plan = item({ base: { type: 'unique', id: 'Constricting Command' } });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            baseType: 'Viper Cap',
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(display.name).toBe('Constricting Command');
    expect(display.baseType).toBe('Viper Cap');
});

test('a unique with no synced base type falls back to its own name (no false subtitle)', () => {
    const plan = item({ base: { type: 'unique', id: 'Constricting Command' } });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            baseType: null,
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(display.baseType).toBe('Constricting Command');
});

test('a unique item with no stored value shows its synced mod lines as ranges', () => {
    const plan = item({
        base: { type: 'unique', id: 'Constricting Command' },
        stats: [],
    });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            modLines: [
                {
                    key: '+# to maximum Life',
                    template: '+(80-120) to maximum Life',
                    rolls: [{ min: 80, max: 120 }],
                },
                {
                    key: '# Life Regeneration per second',
                    template: '(8-12) Life Regeneration per second',
                    rolls: [{ min: 8, max: 12 }],
                },
            ],
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([
        '+(80-120) to maximum Life',
        '(8-12) Life Regeneration per second',
    ]);
});

test('a unique item substitutes its stored rolled value into the matching mod line', () => {
    const plan = item({
        base: { type: 'unique', id: 'Constricting Command' },
        uniqueMods: [
            { key: '+# to maximum Life', values: [110] },
            { key: '# Life Regeneration per second', values: [11.9] },
        ],
    });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef({
            modLines: [
                {
                    key: '+# to maximum Life',
                    template: '+(80-120) to maximum Life',
                    rolls: [{ min: 80, max: 120 }],
                },
                {
                    key: '# Life Regeneration per second',
                    template: '(8-12) Life Regeneration per second',
                    rolls: [{ min: 8, max: 12 }],
                },
            ],
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([
        '+110 to maximum Life',
        '11.9 Life Regeneration per second',
    ]);
});

test('a unique whose sync has no mods yet still renders, just without them', () => {
    const plan = item({ base: { type: 'unique', id: 'Constricting Command' } });
    const map: ReferenceMap = {
        [refKey('unique', 'Constricting Command')]: uniqueRef(),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'explicits')).toEqual([]);
    expect(display.name).toBe('Constricting Command');
});

test('a unique carries its synced implicit lines as implicitMods, substituted the same way', () => {
    const plan = item({
        base: { type: 'unique', id: 'The Anvil' },
        uniqueMods: [{ key: '+# to maximum Life', values: [35] }],
    });
    const map: ReferenceMap = {
        [refKey('unique', 'The Anvil')]: uniqueRef({
            id: 'The Anvil',
            name: 'The Anvil',
            implicitLines: [
                {
                    key: '+# to maximum Life',
                    template: '+(30-40) to maximum Life',
                    rolls: [{ min: 30, max: 40 }],
                },
            ],
            modLines: [
                {
                    key: '10% reduced Movement Speed',
                    template: '10% reduced Movement Speed',
                    rolls: [],
                },
            ],
        }),
    };

    const display = toDisplayItem(slot, plan, map, {});

    expect(lines(display, 'implicits')).toEqual(['+35 to maximum Life']);
    expect(lines(display, 'explicits')).toEqual(['10% reduced Movement Speed']);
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

test("a unique's granted skills are its own lines, in place of its base's", () => {
    const display = referenceToDisplayItem(
        uniqueRef({
            baseType: 'Shrine Sceptre',
            item: {
                rarity: 'normal',
                req: { str: 0, dex: 0, int: 0 },
                armour: null,
                weapon: null,
                spirit: 100,
                dropLevel: 1,
                flavourText: null,
                grantedSkills: [
                    {
                        gem: 'SkillGemPurityOfFire',
                        name: 'Purity of Fire',
                        icon: null,
                        maxLevel: 20,
                    },
                ],
            },
            modLines: [
                {
                    key: 'Grants Skill: Level # Purity of Ice',
                    template: 'Grants Skill: Level (1-20) Purity of Ice',
                    rolls: [{ min: 1, max: 20 }],
                },
            ],
        }),
    );

    expect(display.tooltip.grantedSkills).toEqual([{ name: 'Purity of Ice' }]);
    expect(lines(display, 'explicits')).toEqual([]);
});

test("a unique's base numbers stay out: its own mods are text, which changes none", () => {
    const display = referenceToDisplayItem(
        uniqueRef({
            baseType: 'Strider Vest',
            item: {
                rarity: 'normal',
                req: { str: 0, dex: 0, int: 0 },
                armour: {
                    armour: 0,
                    evasion: 366,
                    energyShield: 0,
                    ward: 0,
                    block: 0,
                },
                weapon: null,
                spirit: 0,
                dropLevel: 1,
                flavourText: null,
            },
        }),
    );

    expect(display.tooltip.item.armour).toBeNull();
    expect(display.tooltip.item.weapon).toBeNull();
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
