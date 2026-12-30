import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { useMemo } from 'react';
import { toDisplayItem } from '@/components/planner/equipment/displayItem';
import { attempt } from '@/lib/brokenParts';
import { itemInput } from '@/lib/itemTooltip';
import type { QualityTypes } from '@/lib/itemTooltip';
import type { ModMap } from '@/lib/modLines';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import {
    countedItems,
    hasOwnLevel,
    jewelLines,
    passiveLevelLines,
    skillLevelBonuses,
    tooltipLines,
} from '@/lib/skillLevels';
import type { SkillLevelBonus, SkillLevelPassive } from '@/lib/skillLevels';
import {
    useQualityTypes,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';
import { EQUIPMENT_SLOTS } from '@/types/planner';
import type { ItemPlan, PlanSection, WeaponSetNumber } from '@/types/planner';

const NO_ITEMS: readonly ItemPlan[] = [];

/**
 * What an item adds, read off its tooltip, which has its lines as the game shows them: its
 * runes and enchantments with them, its rolls raised by its quality and its other mods.
 * What it names and the page does not have, not loaded yet or unknown to the data, adds none.
 */
export function itemLevelBonuses(
    item: ItemPlan,
    references: ReferenceMap,
    mods: ModMap,
    {
        tooltipData,
        descriptions,
        qualityTypes,
    }: {
        tooltipData: TooltipData;
        descriptions: readonly StatDescriptions[];
        qualityTypes: QualityTypes | null;
    },
): SkillLevelBonus[] {
    // The slot only labels an item without a base.
    const { tooltip } = toDisplayItem(
        EQUIPMENT_SLOTS[0],
        item,
        references,
        mods,
    );

    return skillLevelBonuses(
        tooltipLines(
            buildTooltip(
                {
                    kind: 'item',
                    ...itemInput(tooltip, descriptions, qualityTypes, null),
                },
                tooltipData,
            ),
        ),
    );
}

/**
 * What the phase's items, jewels and passives add to the levels of its skills with the
 * weapon set shown: a weapon of another adds nothing, not even to its own skill. The
 * tooltips' data loads only for a phase with a gem whose level is known: given, or the
 * character's for a skill an ascendancy grants.
 */
export function usePhaseSkillLevels(
    { items: { slots }, gems: { groups }, tree }: PlanSection,
    references: ReferenceMap,
    mods: ModMap,
    passives: readonly SkillLevelPassive[],
    weaponSet: WeaponSetNumber,
): readonly SkillLevelBonus[] {
    const enabled = (groups ?? []).some(
        (group) =>
            hasOwnLevel(group) ||
            group.gems.some(
                ({ id }) =>
                    // An older era's data has no such field.
                    (references[refKey('gem', id)]?.gem?.ascendancies ?? [])
                        .length > 0,
            ),
    );
    const items = useMemo(
        () => (enabled ? countedItems(slots ?? {}, weaponSet) : NO_ITEMS),
        [enabled, slots, weaponSet],
    );
    const tooltipData = useTooltipData(items.length > 0);
    const descriptions = useStatDescriptions(items.length > 0);
    const qualityTypes = useQualityTypes(
        items.some(({ qualityType }) => Boolean(qualityType)),
    );
    const itemBonuses = useMemo(
        () =>
            tooltipData === null || descriptions === null
                ? []
                : items.flatMap((item) =>
                      attempt(
                          () =>
                              itemLevelBonuses(item, references, mods, {
                                  tooltipData,
                                  descriptions,
                                  qualityTypes,
                              }),
                          [],
                      ),
                  ),
        [items, references, mods, tooltipData, descriptions, qualityTypes],
    );
    const treeBonuses = useMemo(
        () =>
            attempt(
                () =>
                    skillLevelBonuses([
                        ...passiveLevelLines(passives, tree, items, weaponSet),
                        ...jewelLines(tree, weaponSet),
                    ]),
                [],
            ),
        [passives, tree, items, weaponSet],
    );

    return useMemo(
        () => [...itemBonuses, ...treeBonuses],
        [itemBonuses, treeBonuses],
    );
}
