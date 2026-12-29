import { expect, test } from 'vitest';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { itemReferences, namedByPhase } from '@/lib/planItems';
import { emptySection } from '@/lib/planner';
import type { PlanSection } from '@/types/planner';

test('a phase names its own items, gems and notes, and the description', () => {
    const section: PlanSection = {
        ...emptySection(),
        items: {
            ...emptySection().items,
            notes: 'Socket {{rune:Iron|Iron Rune}}',
            slots: {
                ring1: {
                    ...emptyItem(),
                    base: { type: 'base', id: 'Ring' },
                    stats: [
                        {
                            modId: 'Strength1',
                            text: '+5 to Strength',
                            name: null,
                            type: null,
                            family: null,
                            tier: null,
                            rolls: null,
                            values: [5],
                        },
                    ],
                },
            },
        },
        gems: {
            ...emptySection().gems,
            groups: [{ id: 'g-1', gems: [{ type: 'gem', id: 'Spark' }] }],
        },
    };

    const named = namedByPhase('Get {{unique:Headhunter|Headhunter}}', section);

    expect(named.modIds).toEqual(['Strength1']);
    expect(named.references.map(({ type, id }) => `${type}:${id}`)).toEqual([
        'unique:Headhunter',
        'rune:Iron',
        'base:Ring',
        'gem:Spark',
    ]);
});

test('an item names its Vaal modifiers, not the own ones of its unique', () => {
    expect(
        itemReferences({
            ...emptyItem(),
            base: { type: 'unique', id: 'Soul Tether' },
            uniqueMods: [
                { id: 'UniqueLife1', values: [80] },
                { id: 'UniqueMutatedVaalChaosResistance', values: [30] },
            ],
        }),
    ).toEqual([
        { type: 'unique', id: 'Soul Tether' },
        { type: 'vaalMod', id: 'UniqueMutatedVaalChaosResistance' },
    ]);
});
