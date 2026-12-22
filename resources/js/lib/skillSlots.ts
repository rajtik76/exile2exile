import {
    characterSupportProblem,
    moveProblem,
    moveSkill,
    skillMoveProblem,
    socketedSkillProblem,
    swapSocketedSkill,
} from '@poe2-toolkit/gem-core';
import type {
    GemCoreData,
    SkillInstance,
    SkillMoveProblem,
    SkillSlot,
    SkillSource,
    SocketedSkillProblem,
    SupportPlace,
    SupportProblem,
} from '@poe2-toolkit/gem-core';
import type { PanelGem } from '@poe2-toolkit/skillpanel-scene';
import { gemGroupId } from '@/lib/gemGroups';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { MAX_GEM_GROUPS, MAX_GEMS_PER_GROUP } from '@/types/planner';
import type { GemGroup } from '@/types/planner';

/**
 * A phase's gem groups as gem-core's skills, and what gem-core's rules say of them: why
 * a support does not go in a socket, and what a support or a skill dragged elsewhere
 * leaves behind. A plan stores a group as its skill and its supports without gaps, so a
 * support moved to an empty socket ends up in the first free one.
 */

export type KalguuranLimits = GemCoreData['kalguuranSupportLimits'];

/** The gems and rules as gem-core and the skills window read them. */
export interface SkillSlotData extends GemCoreData {
    gems: Readonly<Record<string, PanelGem>>;
    /** The gems whose data says what they support or take: an older era's may not. */
    ruled: ReadonlySet<string>;
}

/** Support sockets a skill has at most. */
const MAX_SUPPORTS = MAX_GEMS_PER_GROUP - 1;

/** Nothing is over a limit that is not loaded. */
const NO_LIMITS: KalguuranLimits = [{ level: 1, count: Infinity }];

/**
 * A plan stores no level, so its supports are held to the limits of the highest one: only
 * what no character may socket is refused.
 */
export const CHARACTER = {
    level: 100,
    attributes: { str: 0, dex: 0, int: 0 },
};

/** What gives a skill that no player cuts from a gem, where the data names one way only. */
const GRANTED_BY: Readonly<Record<string, SkillSource>> = {
    itemMod: 'item',
    itemBase: 'item',
    passive: 'passive',
    weapon: 'weapon',
};

/** The gems of the groups, with any `extra` reference (a gem not socketed yet), and the rules' data. */
export function skillSlotData(
    groups: readonly GemGroup[],
    map: ReferenceMap,
    limits: KalguuranLimits | null,
    extra?: PlanReference,
): SkillSlotData {
    const references = [
        ...groups.flatMap((group) =>
            group.gems.map(({ id }) => map[refKey('gem', id)]),
        ),
        extra,
    ].filter((reference) => reference?.gem);

    return {
        gems: Object.fromEntries(
            references.map((reference) => [
                reference!.id,
                panelGem(reference!.gem!),
            ]),
        ),
        scaling: Object.fromEntries(
            references.map((reference) => [
                reference!.id,
                {
                    grantedSkills: (
                        reference!.scaling?.grantedSkills ?? []
                    ).map((granted) => ({
                        ...granted,
                        // Older data lacks them, and gem-core reads them unasked.
                        skillTypes: granted.skillTypes ?? null,
                        supportRule: granted.supportRule ?? null,
                    })),
                },
            ]),
        ),
        kalguuranSupportLimits: limits ?? NO_LIMITS,
        ruled: new Set(
            references.flatMap((reference) =>
                isRuled(reference!) ? [reference!.id] : [],
            ),
        ),
    };
}

/** Whether the gem's data has the rules gem-core reads: a support's, a skill's types, and what a meta gem takes. */
function isRuled({ gem, scaling }: PlanReference): boolean {
    if (!gem) {
        return false;
    }

    const { type, kind, supportRule, skillTypes }: Partial<typeof gem> = gem;

    if (kind === 'support') {
        return Boolean(supportRule);
    }

    return (
        Boolean(skillTypes) &&
        (type !== 'meta' ||
            (scaling?.grantedSkills ?? []).some(
                (granted) => 'supportRule' in granted,
            ))
    );
}

/** A problem with what the sockets of these skills hold, or null where the data cannot tell. */
export function judged<T extends string>(
    data: SkillSlotData,
    keys: readonly (string | null | undefined)[],
    problem: T | null,
): T | null {
    return keys.every((key) => !key || data.ruled.has(key)) ? problem : null;
}

/** The gem with the fields data from before gem-extractor 2.14 lacks. */
function panelGem(gem: NonNullable<PlanReference['gem']>): PanelGem {
    const partial: Partial<typeof gem> = gem;

    return {
        name: gem.name,
        type: partial.type ?? gem.kind,
        icon: partial.icon ?? null,
        // A support without its item art would leave its socket looking empty: the icon
        // stands in. A skill has its icon on the row already.
        itemArt:
            partial.itemArt ??
            (gem.kind === 'support' ? (partial.icon ?? null) : null),
        socketArt: partial.socketArt ?? null,
        skillTypes: partial.skillTypes ?? null,
        supportRule: partial.supportRule ?? null,
        supportRequirement: partial.supportRequirement ?? null,
        families: partial.families ?? [],
        lineage: partial.lineage ?? false,
        origins: partial.origins ?? [],
        maxSupportSockets:
            partial.maxSupportSockets ??
            (gem.kind === 'support' ? 0 : MAX_SUPPORTS),
    };
}

/** What gives the skill, known only where every way to get it is of one kind. */
function sourceOf(gem: PanelGem | undefined): SkillSource | undefined {
    const sources = new Set(gem?.origins.map((origin) => GRANTED_BY[origin]));

    return sources.size === 1 ? [...sources][0] : undefined;
}

/**
 * Each group as gem-core's skill, its free sockets with it; a group without gems is an
 * empty slot. A plan stores no gem level, so none is given.
 */
export function skillSlots(
    groups: readonly GemGroup[],
    data: SkillSlotData,
): SkillSlot[] {
    return groups.map(({ gems: [skill, ...supports] }) => {
        if (!skill) {
            return null;
        }

        const gem = Object.hasOwn(data.gems, skill.id)
            ? data.gems[skill.id]
            : undefined;
        const source = sourceOf(gem);
        const sockets = Math.max(
            gem?.maxSupportSockets ?? MAX_SUPPORTS,
            supports.length,
        );
        const instance: SkillInstance = {
            gem: skill.id,
            ...(source && { source }),
            supports: Array.from(
                { length: sockets },
                (_, index) => supports[index]?.id ?? null,
            ),
        };

        return instance;
    });
}

/** Why the gem does not go in the socket, by gem-core's rules; null where it does. */
export function socketProblem(
    data: SkillSlotData,
    slots: readonly SkillSlot[],
    { skill, index }: SupportPlace,
    gem: string,
): SupportProblem | null {
    return judged(
        data,
        [slots[skill]?.gem, gem],
        characterSupportProblem(data, CHARACTER, slots, skill, index, gem),
    );
}

/** Why the support at `from` cannot go to the socket at `to`, the one there in its place; null when it can. */
export function supportMoveProblem(
    data: SkillSlotData,
    slots: readonly SkillSlot[],
    from: SupportPlace,
    to: SupportPlace,
): SupportProblem | null {
    return judged(
        data,
        [from, to].flatMap(({ skill, index }) => [
            slots[skill]?.gem,
            slots[skill]?.supports[index],
        ]),
        moveProblem(data, CHARACTER, slots, from, to),
    );
}

/** The groups with what the two sockets hold changed over, each group's gaps closed. */
export function withSupportsSwapped(
    groups: GemGroup[],
    from: SupportPlace,
    to: SupportPlace,
): GemGroup[] {
    const moved = groups[from.skill]?.gems[from.index + 1];
    const other = groups[to.skill]?.gems[to.index + 1];

    if (!moved) {
        return groups;
    }

    return groups.map((group, skill) => {
        if (skill !== from.skill && skill !== to.skill) {
            return group;
        }

        const sockets = Array.from(
            { length: Math.max(group.gems.length - 1, MAX_SUPPORTS) },
            (_, index) => {
                if (skill === to.skill && index === to.index) {
                    return moved;
                }

                return skill === from.skill && index === from.index
                    ? other
                    : group.gems[index + 1];
            },
        );

        return {
            ...group,
            gems: [
                group.gems[0],
                ...sockets.filter((gem) => gem !== undefined),
            ],
        };
    });
}

/** The groups as the window's slots: with room for another skill, a free one at the end. */
export function withFreeSlot<T>(slots: readonly T[]): (T | null)[] {
    return slots.length < MAX_GEM_GROUPS ? [...slots, null] : [...slots];
}

/**
 * The order of a plan's skills is the author's own priority: a skill an item or a passive
 * gives moves too, as the game does not let it.
 */
export const MOVE_GRANTED = { moveGranted: true };

/** Why the skill at `from` cannot go to the slot at `to`; null when it can. */
export function skillSlotMoveProblem(
    slots: readonly SkillSlot[],
    from: number,
    to: number,
): SkillMoveProblem | null {
    return skillMoveProblem(withFreeSlot(slots), from, to, MOVE_GRANTED);
}

/** The groups with two changed over; one moved to the free slot goes last. */
export function withSkillsSwapped(
    groups: GemGroup[],
    from: number,
    to: number,
): GemGroup[] {
    return moveSkill(withFreeSlot(groups), from, to).filter(
        (group) => group !== null,
    );
}

/** Why a skill in a meta gem's socket and what a slot holds do not change over; null when they do. */
export function socketedSwapProblem(
    data: SkillSlotData,
    slots: readonly SkillSlot[],
    socket: SupportPlace,
    slot: number,
): SocketedSkillProblem | null {
    return socketedSkillProblem(data, withFreeSlot(slots), socket, slot);
}

/**
 * The groups with a skill in a meta gem's socket and what a slot holds changed over. The
 * supports of the one that goes in go with it; `unsocketed` are those the meta gem has no
 * room for or does not take, which leave the plan.
 */
export function withSocketedSkillSwapped(
    groups: GemGroup[],
    data: SkillSlotData,
    socket: SupportPlace,
    slot: number,
): { groups: GemGroup[]; unsocketed: string[] } {
    const { skills, unsocketed } = swapSocketedSkill(
        data,
        withFreeSlot(skillSlots(groups, data)),
        socket,
        slot,
    );

    return {
        groups: skills.flatMap((skill, index) => {
            if (index !== slot && index !== socket.skill) {
                return groups[index] ?? [];
            }

            // The slot the skill left has nothing in it any more.
            return skill
                ? {
                      id: groups[index]?.id ?? gemGroupId(),
                      gems: [skill.gem, ...skill.supports].flatMap((id) =>
                          id === null ? [] : { type: 'gem' as const, id },
                      ),
                  }
                : [];
        }),
        unsocketed,
    };
}
