import type { TreeData } from '@poe2-toolkit/tree-core';
import { expect, test } from 'vitest';
import { emptyAllocation } from '@/lib/planner';
import { phaseEquipment } from './phaseEquipment';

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
