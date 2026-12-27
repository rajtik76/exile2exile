import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { CARESS } from '@/components/planner/transformedGloves.fixture';
import type { PlanReference } from '@/lib/planReferences';
import {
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

    expect(transformedBases(CARESS)).toEqual(['Fists of Stone']);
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
