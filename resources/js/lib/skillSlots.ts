import {
    characterSupportProblem,
    moveProblem,
    moveSkill,
    skillMoveProblem,
} from '@poe2-toolkit/gem-core';
import type {
    GemCoreData,
    SkillInstance,
    SkillMoveProblem,
    SkillSlot,
    SkillSource,
    SupportPlace,
    SupportProblem,
} from '@poe2-toolkit/gem-core';
import type { PanelGem } from '@poe2-toolkit/skillpanel-scene';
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
}

/** Support sockets a skill has at most. */
const MAX_SUPPORTS = MAX_GEMS_PER_GROUP - 1;

/** Nothing is over a limit that is not loaded. */
const NO_LIMITS: KalguuranLimits = [{ level: 1, count: Infinity }];

/**
 * A plan stores no level, so its supports are held to the limits of the highest one: only
 * what no character may socket is refused.
 */
const CHARACTER = { level: 100 };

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
                { grantedSkills: reference!.scaling?.grantedSkills ?? [] },
            ]),
        ),
        kalguuranSupportLimits: limits ?? NO_LIMITS,
    };
}

/** The gem with the fields data from before gem-extractor 2.14 lacks. */
function panelGem(gem: NonNullable<PlanReference['gem']>): PanelGem {
    const partial: Partial<typeof gem> = gem;

    return {
        name: gem.name,
        type: partial.type ?? gem.kind,
        icon: partial.icon ?? null,
        itemArt: partial.itemArt ?? null,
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
 * empty slot. The level is gem-core's to have, not a plan's to say: nothing shows it.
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
            level: 1,
            ...(source && { source }),
            supports: Array.from(
                { length: sockets },
                (_, index) => supports[index]?.id ?? null,
            ),
        };

        return instance;
    });
}

/**
 * Whether gem-core cannot tell what the skill's sockets take: a meta gem that holds a
 * skill gem of its own (Blasphemy a curse), whose supports support that one, or data
 * from before the skill types.
 */
function isUnjudged(data: SkillSlotData, slot: SkillSlot | undefined): boolean {
    const gem = slot && data.gems[slot.gem];

    return (
        !gem?.skillTypes ||
        (gem.type === 'meta' &&
            slot!.supports.some(
                (key) =>
                    key !== null &&
                    data.gems[key] &&
                    !data.gems[key].supportRule,
            ))
    );
}

/** Why `support` should not be in the socket, by gem-core's rules; null where it may, or where they cannot tell. */
export function socketProblem(
    data: SkillSlotData,
    slots: readonly SkillSlot[],
    { skill, index }: SupportPlace,
    support: string,
): SupportProblem | null {
    const problem = characterSupportProblem(
        data,
        CHARACTER,
        slots,
        skill,
        index,
        support,
    );

    // No support at all is a skill gem a meta gem holds, unknown a gem the data lacks.
    if (problem === 'not-support' || problem === 'unknown') {
        return null;
    }

    return problem === 'unsupported' && isUnjudged(data, slots[skill])
        ? null
        : problem;
}

/** Every support that should not be where it is, by its key `<group id>:<gem index>`. */
export function supportProblems(
    groups: readonly GemGroup[],
    map: ReferenceMap,
    limits: KalguuranLimits | null,
): Map<string, SupportProblem> {
    const data = skillSlotData(groups, map, limits);
    const slots = skillSlots(groups, data);
    const problems = new Map<string, SupportProblem>();

    slots.forEach((slot, skill) =>
        slot?.supports.forEach((support, index) => {
            const problem =
                support &&
                socketProblem(data, slots, { skill, index }, support);

            if (problem) {
                problems.set(`${groups[skill].id}:${index + 1}`, problem);
            }
        }),
    );

    return problems;
}

/** Why the support at `from` cannot go to the socket at `to`, the one there in its place; null when it can. */
export function supportMoveProblem(
    data: SkillSlotData,
    slots: readonly SkillSlot[],
    from: SupportPlace,
    to: SupportPlace,
): SupportProblem | null {
    const problem = moveProblem(data, CHARACTER, slots, from, to);

    return problem === 'unsupported' &&
        (isUnjudged(data, slots[from.skill]) ||
            isUnjudged(data, slots[to.skill]))
        ? null
        : problem;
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

/** Why the skill at `from` cannot go to the slot at `to`; null when it can. */
export function skillSlotMoveProblem(
    slots: readonly SkillSlot[],
    from: number,
    to: number,
): SkillMoveProblem | null {
    return skillMoveProblem(withFreeSlot(slots), from, to);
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
