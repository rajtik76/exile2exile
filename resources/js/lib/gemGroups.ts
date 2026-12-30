import type { GemGroup, ItemPlan, ItemSlot } from '@/types/planner';

/**
 * Pure transforms behind the gems panel: every edit of the `GemGroup[]` plan
 * shape lives here (set/remove a gem, the skills a picker leaves out), so the panel component only wires
 * events to these.
 */

/** A new gem group's id, the client's own. */
export function gemGroupId(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? `gg-${crypto.randomUUID().slice(0, 8)}`
        : `gg-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * The group with other gems. Which of its skills is the main one is a place among them all,
 * so it holds only while the gems that were there stay.
 */
export function withGems(group: GemGroup, gems: ItemSlot[]): GemGroup {
    const isKept = group.gems.every(({ id }, index) => gems[index]?.id === id);

    return {
        ...group,
        gems,
        ...(!isKept && { mainSkill: undefined, calcsMainSkill: undefined }),
    };
}

/**
 * The group with another skill in place of its own: what granted that one does not grant
 * this. The same group where the skill stays.
 */
export function withSkill(group: GemGroup, skill: ItemSlot): GemGroup {
    const { source, ...rest } = withGems(group, [
        skill,
        ...group.gems.slice(1),
    ]);
    const isSame = group.gems[0]?.id === skill.id;

    return { ...rest, ...(isSame && source && { source }) };
}

/**
 * The groups with one gem slot set: replacing the gem at `gemIndex`, or
 * appending when the index is past the group's end (the "add support" case).
 */
export function withGemSet(
    groups: GemGroup[],
    groupIndex: number,
    gemIndex: number,
    slot: ItemSlot,
): GemGroup[] {
    return groups.map((group, index) =>
        index !== groupIndex
            ? group
            : gemIndex === 0
              ? withSkill(group, slot)
              : withGems(
                    group,
                    gemIndex < group.gems.length
                        ? group.gems.map((gem, position) =>
                              position === gemIndex ? slot : gem,
                          )
                        : [...group.gems, slot],
                ),
    );
}

/** The base or unique in a slot. */
function itemIn(
    slots: Readonly<Record<string, ItemPlan>>,
    slot: string,
): string | null | undefined {
    const base = slots[slot]?.base;

    return base && `${base.type}:${base.id}`;
}

/**
 * The groups after a change of the equipped items: a skill is no longer from a slot that
 * has another item. The same array where nothing changes.
 */
export function withItemsChanged(
    groups: GemGroup[],
    before: Readonly<Record<string, ItemPlan>>,
    after: Readonly<Record<string, ItemPlan>>,
): GemGroup[] {
    const isLost = ({ source }: GemGroup): boolean =>
        source?.type === 'item' &&
        itemIn(before, source.slot) !== itemIn(after, source.slot);

    return groups.some(isLost)
        ? groups.map((group) =>
              isLost(group) ? { ...group, source: undefined } : group,
          )
        : groups;
}

/**
 * The slots whose flask or charm is off after a change of the equipped items: another one
 * put in such a slot is on.
 */
export function offSlotsAfter(
    offSlots: string[] | undefined,
    before: Readonly<Record<string, ItemPlan>>,
    after: Readonly<Record<string, ItemPlan>>,
): string[] | undefined {
    const kept = offSlots?.filter(
        (slot) => after[slot] && itemIn(before, slot) === itemIn(after, slot),
    );

    return kept?.length ? kept : undefined;
}

/** The groups with one gem removed (later gems close the gap). */
export function withGemRemoved(
    groups: GemGroup[],
    groupIndex: number,
    gemIndex: number,
): GemGroup[] {
    return groups.map((group, index) =>
        index !== groupIndex
            ? group
            : withGems(
                  group,
                  group.gems.filter((_, position) => position !== gemIndex),
              ),
    );
}

/**
 * The skills that lead a group other than the one at `target`: a skill can lead only one,
 * so a skill slot's picker leaves them out.
 */
export function excludedSkillIds(
    groups: readonly GemGroup[],
    target: number,
): string[] {
    return groups
        .filter((_, index) => index !== target)
        .map((group) => group.gems[0]?.id)
        .filter((id): id is string => Boolean(id));
}
