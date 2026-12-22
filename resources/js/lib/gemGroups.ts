import type { GemGroup, ItemSlot } from '@/types/planner';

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
            : {
                  ...group,
                  gems:
                      gemIndex < group.gems.length
                          ? group.gems.map((gem, position) =>
                                position === gemIndex ? slot : gem,
                            )
                          : [...group.gems, slot],
              },
    );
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
            : {
                  ...group,
                  gems: group.gems.filter(
                      (_, position) => position !== gemIndex,
                  ),
              },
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
