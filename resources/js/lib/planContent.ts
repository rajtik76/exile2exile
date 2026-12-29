import { isEmptyItem } from '@/components/planner/equipment/displayItem';
import { activeSectionKey, sectionFor } from '@/lib/planner';
import type { PlanData, PlanSection } from '@/types/planner';

function hasSectionContent({ items, gems, tree }: PlanSection): boolean {
    const { allocated = [], jewels = {} } = tree.allocation ?? {};

    return (
        Object.values(items.slots ?? {}).some((item) => !isEmptyItem(item)) ||
        (gems.groups ?? []).some((group) => group.gems.length > 0) ||
        allocated.length > 0 ||
        Object.keys(jewels).length > 0 ||
        (tree.questRewards ?? []).length > 0 ||
        [items, gems, tree].some(
            (group) => group.notes.trim() !== '' || group.entries.length > 0,
        )
    );
}

/** Whether any phase the plan shows holds something: an item, a skill, a passive, a quest reward or a text. */
export function hasPlannedContent(plan: PlanData): boolean {
    const keys =
        plan.mode === 'single'
            ? [activeSectionKey('single', '')]
            : plan.tabs.map((tab) => tab.id);

    return keys.some((key) => hasSectionContent(sectionFor(plan, key)));
}
