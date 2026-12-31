import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { CARESS } from '@/components/planner/transformedGloves.fixture';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import {
    itemReference,
    rawValues,
    shownValues,
    transformedBases,
    uniqueData,
    uniqueInstance,
    uniqueRows,
    wornDefinition,
} from '@/lib/uniqueItems';
import type { ItemPlan } from '@/types/planner';

const VEST = baseReference('Strider Vest', {
    itemClass: 'Body Armour',
    inventoryType: 'BodyArmour',
}).item!;

/** A unique whose one mod is fixed, "+40% to Fire Resistance". */
const FIXED: PlanReference = {
    type: 'unique',
    id: 'Fixed Vest',
    name: 'Fixed Vest',
    category: 'Unique Body Armour',
    implicits: [],
    baseType: 'Strider Vest',
    item: VEST,
    baseItems: { 'Strider Vest': VEST },
    uniqueItem: null,
    definition: {
        unique: 'Fixed Vest',
        base: 'Strider Vest',
        explicits: [{ id: 'FireResist' }],
    },
    uniqueMods: {
        FireResist: {
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: ['+40% to Fire Resistance'],
            rolls: [{ stat: 'fire', min: 40, max: 40 }],
        },
    },
};

function fixedVest(values: number[]): ItemPlan {
    return {
        rarity: 'unique',
        base: { type: 'unique', id: 'Fixed Vest' },
        name: '',
        corrupted: false,
        itemLevel: null,
        props: { quality: 0, armour: 0, evasion: 0, energyShield: 0, block: 0 },
        stats: [],
        uniqueMods: [{ id: 'FireResist', values }],
        sockets: [],
        priority: null,
    };
}

function lineAt(values: number[]): string {
    return uniqueRows(fixedVest(values), FIXED)[0].line.template;
}

test('a fixed mod is written at the value the item has', () => {
    expect(lineAt([36])).toBe('+36% to Fire Resistance');
    expect(lineAt([-5])).toBe('-5% to Fire Resistance');
    expect(lineAt([40])).toBe('+40% to Fire Resistance');
});

test('a unique keeps the runes past the sockets it comes with', () => {
    const runes = ['Iron Rune', 'Body Rune', 'Mind Rune'];

    expect(
        uniqueInstance(fixedVest([40]), uniqueData(FIXED)!, runes)?.sockets,
    ).toEqual(runes);
});

test('a modifier that takes away shows its lowest roll as the highest number', () => {
    const reference = {
        ...FIXED,
        uniqueMods: {
            FireResist: {
                name: null,
                generationType: 'Unique',
                level: 1,
                stats: ['(10-20)% less Damage'],
                rolls: [
                    {
                        stat: 'damage',
                        min: -20,
                        max: -10,
                        displayMin: 10,
                        displayMax: 20,
                    },
                ],
            },
        },
    } as PlanReference;
    const [row] = uniqueRows(fixedVest([-19]), reference);

    expect(row.shown).toEqual([19]);
    expect(row.raw([12])).toEqual([-12]);
    expect(row.line.rolls).toEqual([{ min: 10, max: 20 }]);
});

test('gloves worn as Fists of Stone have their transformed mods', () => {
    const data = uniqueData(CARESS)!;
    const worn = {
        ...fixedVest([]),
        base: { type: 'unique' as const, id: 'Caress' },
        wornAs: 'Fists of Stone',
        uniqueMods: [{ id: 'HandWrapsSpeed', values: [7] }],
    };

    expect(transformedBases(CARESS)).toEqual([
        { id: 'Fists of Stone', name: 'Fists of Stone' },
    ]);
    expect(transformedBases(FIXED)).toEqual([]);
    expect(wornDefinition(worn, data)).toMatchObject({
        base: 'Fists of Stone',
        explicits: [{ id: 'HandWrapsSpeed' }],
    });
    expect(uniqueInstance(worn, data)).toMatchObject({
        unique: 'Caress',
        base: 'Fists of Stone',
        explicits: [{ id: 'HandWrapsSpeed', values: [7] }],
    });
    expect(uniqueRows(worn, CARESS)).toContainEqual(
        expect.objectContaining({ id: 'HandWrapsSpeed', shown: [7] }),
    );
});

test('gloves not worn as Fists of Stone keep their own definition', () => {
    const data = uniqueData(CARESS)!;

    expect(wornDefinition({}, data)).toBe(data.uniques[0]);
});

test('each roll goes with the number of its own line where the lines list them in another order', () => {
    const roll = { min: 2, max: 6 };
    const record = {
        name: null,
        generationType: 'Unique',
        level: 1,
        stats: ['gain (2-6) Cold Surges or (2-6) Fire Surges'],
        rolls: [
            { stat: 'fire', ...roll },
            { stat: 'cold', ...roll },
        ],
        rollOrder: [1, 0],
    };

    expect(shownValues(record, [3, 5])).toEqual([5, 3]);
    expect(rawValues(record, [3, 5], [6, 2])).toEqual([2, 6]);
});

test('a unique is without the lines of its definition the item lacks', () => {
    const item = { ...fixedVest([40]), absentLines: ['FireResist'] };

    expect(uniqueRows(fixedVest([40]), FIXED)).toHaveLength(1);
    expect(uniqueRows(item, FIXED)).toEqual([]);
});

/** A mod of one roll, as the server resolves it for a unique. */
function rolled(text: string, min: number, max: number, tagIds: string[] = []) {
    return {
        name: null,
        generationType: 'Unique',
        level: 1,
        stats: [text],
        rolls: [{ stat: text, min, max }],
        tagIds,
    };
}

/** A Vaal unique of three modifiers, and what a Vaal Cultivation Orb may put on it. */
const TETHER: PlanReference = {
    ...FIXED,
    id: 'Tether',
    name: 'Tether',
    definition: {
        unique: 'Tether',
        base: 'Strider Vest',
        explicits: [{ id: 'Life' }, { id: 'Mana' }, { id: 'Spirit' }],
    },
    uniqueMods: {
        Life: rolled('+(10-20) to maximum Life', 10, 20),
        Mana: rolled('+(10-20) to maximum Mana', 10, 20),
        Spirit: rolled('+(10-20) to Spirit', 10, 20),
    },
};
const TETHER_MAP = {
    [refKey('unique', 'Tether')]: TETHER,
    ...Object.fromEntries(
        ['UniqueMutatedVaalArmour', 'UniqueMutatedVaalEvasion'].map((id) => [
            refKey('vaalMod', id),
            {
                type: 'vaalMod' as const,
                id,
                name: id,
                vaalMod: rolled(`+(50-60) to ${id}`, 50, 60, [
                    'mutatedunique_vaal',
                ]),
            },
        ]),
    ),
};

function tether(ids: string[], absentLines: string[]): ItemPlan {
    return {
        ...fixedVest([]),
        base: { type: 'unique', id: 'Tether' },
        corrupted: true,
        absentLines,
        uniqueMods: ids.map((id) => ({
            id,
            values: [id.includes('Vaal') ? 55 : 15],
        })),
    };
}

test.each([
    [['UniqueMutatedVaalArmour', 'Mana', 'Spirit'], ['Life']],
    [['Life', 'UniqueMutatedVaalArmour', 'Spirit'], ['Mana']],
    [
        ['UniqueMutatedVaalArmour', 'UniqueMutatedVaalEvasion', 'Spirit'],
        ['Life', 'Mana'],
    ],
])('Vaal modifiers are where the item has them: %j', (ids, absentLines) => {
    const item = tether(ids, absentLines);
    const reference = itemReference(item, TETHER_MAP);
    const instance = uniqueInstance(item, uniqueData(reference, {}, item)!);

    expect(instance?.explicits).toEqual(item.uniqueMods);
    expect(uniqueRows(item, reference).map((row) => row.id)).toEqual(ids);
});

test('a Vaal modifier of transformed gloves is after the modifier it follows', () => {
    const id = 'HandWrapsUniqueMutatedVaalMana';
    const item = {
        ...fixedVest([]),
        base: { type: 'unique' as const, id: 'Caress' },
        wornAs: 'Fists of Stone',
        corrupted: true,
        uniqueMods: [
            { id: 'HandWrapsSpeed', values: [7] },
            { id, values: [20] },
        ],
    };
    const gloves = itemReference(item, {
        [refKey('unique', 'Caress')]: CARESS,
        [refKey('vaalMod', id)]: {
            type: 'vaalMod',
            id,
            name: id,
            vaalMod: rolled('(15-35)% increased Attack Damage', 15, 35, [
                'mutatedunique_vaal',
            ]),
        } as PlanReference,
    });

    expect(
        uniqueInstance(item, uniqueData(gloves, {}, item)!)?.explicits,
    ).toEqual(item.uniqueMods);
});

test('a Vaal modifier not loaded yet leaves the rest of its unique', () => {
    const item = tether(
        ['UniqueMutatedVaalArmour', 'Mana', 'Spirit'],
        ['Life'],
    );

    expect(
        uniqueInstance(item, uniqueData(TETHER, {}, item)!)?.explicits?.map(
            ({ id }) => id,
        ),
    ).toEqual(['Mana', 'Spirit']);
});
