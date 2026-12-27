import { equipmentOptions } from '@poe2-toolkit/tree-core';
import type { EquipmentOptions, TreeData } from '@poe2-toolkit/tree-core';
import type { PlanGroup } from '@/types/planner';
import type { TreeAllocation } from '@/types/tree';

/** What the server says of a phase's stored tree and rewards, for before the tree has loaded. */
export type StoredPhaseEquipment = Record<
    string,
    Pick<EquipmentOptions, 'charmSlots' | 'offHandRules'>
>;

/**
 * What a phase's tree and quest rewards let its gear use (tree-core's `equipmentOptions`).
 * The plan keeps the rewards beside the allocation, tree-core reads them among it, and a
 * keystone a jewel gives as one allocated.
 */
export function phaseEquipment(
    treeData: TreeData,
    {
        allocation,
        questRewards,
    }: Pick<PlanGroup, 'allocation' | 'questRewards'>,
): EquipmentOptions {
    return equipmentOptions(treeData, {
        allocated: [
            ...(allocation?.allocated ?? []),
            ...jewelKeystones(treeData, allocation),
            ...(questRewards ?? []),
        ],
        variantChoices: allocation?.variantChoices,
    });
}

/** The keystones the jewels in allocated sockets give, as Flesh Crucible gives Giant's Blood: a line of the keystone's name. */
function jewelKeystones(
    treeData: TreeData,
    allocation: TreeAllocation | undefined,
): number[] {
    const lines = new Set(
        (allocation?.allocated ?? []).flatMap(
            (socket) => allocation?.jewels[socket]?.mods ?? [],
        ),
    );

    return lines.size === 0
        ? []
        : Object.values(treeData.nodes).flatMap(
              ({ skill, name, isKeystone }) =>
                  isKeystone && lines.has(name) ? [skill] : [],
          );
}
