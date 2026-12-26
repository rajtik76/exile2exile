import { expect, test } from 'vitest';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import type { PlanReference } from '@/lib/planReferences';
import { uniqueRows } from '@/lib/uniqueItems';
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

function lineAt(values: number[]): string {
    const item: ItemPlan = {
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

    return uniqueRows(item, FIXED)[0].line.template;
}

test('a fixed mod is written at the value the item has', () => {
    expect(lineAt([36])).toBe('+36% to Fire Resistance');
    expect(lineAt([-5])).toBe('-5% to Fire Resistance');
    expect(lineAt([40])).toBe('+40% to Fire Resistance');
});
