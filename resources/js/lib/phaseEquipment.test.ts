import type { TreeData } from '@poe2-toolkit/tree-core';
import { renderHook } from '@testing-library/react';
import { expect, test } from 'vitest';
import { emptyAllocation } from '@/lib/planner';
import { phaseEquipment, usePhaseEquipment } from './phaseEquipment';

const treeData = {
    nodes: {
        1: { skill: 1, name: 'Talisman', stats: ['+1 Charm Slot'] },
    },
    questRewards: [
        { skill: 20, name: 'Relics', stats: [] },
        { skill: 21, name: 'Kabala', stats: ['+1 Charm Slot'], choiceOf: 20 },
        { skill: 22, name: 'Head', stats: ['+10% to Cold Resistance'] },
    ],
} as unknown as TreeData;

test("a phase's charm slots are its passives' and its quest rewards'", () => {
    const allocation = { ...emptyAllocation(), allocated: [1] };

    expect(phaseEquipment(treeData, { allocation }).charmSlots).toBe(1);
    expect(
        phaseEquipment(treeData, { allocation, questRewards: [21, 22] })
            .charmSlots,
    ).toBe(2);
    expect(phaseEquipment(treeData, { questRewards: [21] }).charmSlots).toBe(1);
    expect(phaseEquipment(treeData, { questRewards: [20] }).charmSlots).toBe(0);
});

test('a keystone a jewel gives counts only from an allocated socket', () => {
    const tree = {
        nodes: {
            5: { skill: 5, name: 'Socket', stats: [] },
            6: {
                skill: 6,
                name: "Giant's Blood",
                stats: [],
                statIds: ['keystone_giants_blood'],
                isKeystone: true,
            },
        },
    } as unknown as TreeData;
    const rules = (allocated: number[]) =>
        phaseEquipment(tree, {
            allocation: {
                ...emptyAllocation(),
                allocated,
                jewels: {
                    5: { mods: ['20% less Damage', "Giant's Blood"] } as never,
                },
            },
        }).offHandRules;

    expect(rules([5])).toEqual(['giantsBlood']);
    expect(rules([])).toEqual([]);
});

test("a change to the phase's notes keeps what its gear may use the same object", () => {
    const group = { notes: '', allocation: emptyAllocation() };
    const { result, rerender } = renderHook(
        (tree: typeof group) => usePhaseEquipment(treeData, tree, null),
        { initialProps: group },
    );
    const before = result.current;

    rerender({ ...group, notes: 'typed' });
    expect(result.current).toBe(before);

    rerender({
        ...group,
        allocation: { ...emptyAllocation(), allocated: [1] },
    });
    expect(result.current?.charmSlots).toBe(1);
});
