import {
    characterSupportProblem,
    grantedSkillLevel,
    grantedSocketCount,
    moveProblem,
    moveSkill,
    skillMoveProblem,
    socketedSkillProblem,
    swapSocketedSkill,
} from '@poe2-toolkit/gem-core';
import type {
    GemCoreData,
    GrantedSkillData,
    LimitedGem,
    SkillInstance,
    SkillMoveProblem,
    SkillSlot,
    SkillSource,
    SocketedSkillProblem,
    SupportPlace,
    SupportProblem,
} from '@poe2-toolkit/gem-core';
import type { Gem } from '@poe2-toolkit/gem-extractor';
import type { PanelGem } from '@poe2-toolkit/skillpanel-scene';
import { gemGroupId, withGems } from '@/lib/gemGroups';
import { gemValues } from '@/lib/gemValues';
import type { GemValues } from '@/lib/gemValues';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { levelFromGlobalModifiers } from '@/lib/skillLevels';
import type { SkillLevelBonus } from '@/lib/skillLevels';
import { MAX_GEM_GROUPS, MAX_GEMS_PER_GROUP } from '@/types/planner';
import type { GemGroup, ItemSlot } from '@/types/planner';

/**
 * A phase's gem groups as gem-core's skills, and what gem-core's rules say of them: why
 * a support does not go in a socket, and what a support or a skill dragged elsewhere
 * leaves behind. A plan stores a group as its skill and its supports without gaps, so a
 * support moved to an empty socket ends up in the first free one.
 */

export type KalguuranLimits = GemCoreData['kalguuranSupportLimits'];
export type GrantedSkillSockets = GrantedSkillData['grantedSkillSockets'];

/** What a phase says of its character, as far as its ascendancy's skills go. */
export interface PhaseCharacter {
    /** Null when the author gave none: every skill then has the sockets it reaches at most. */
    level: number | null;
    /** GGG's internal id (`Witch2`). */
    ascendancy: string | null;
    /** The skills its passives give the phase. */
    ascendancySkills: readonly string[];
    /** The skills an equipped item gives: the ascendancy's too only where a passive gives them. */
    itemSkills: ReadonlySet<string>;
    /** Null until loaded, or where the data has none. */
    grantedSkillSockets: GrantedSkillSockets | null;
    /** What its items, jewels and passives add to the levels of its skills. */
    levelBonuses?: readonly SkillLevelBonus[];
}

const NO_CHARACTER: PhaseCharacter = {
    level: null,
    ascendancy: null,
    ascendancySkills: [],
    itemSkills: new Set(),
    grantedSkillSockets: null,
};

/** The gems and rules as gem-core and the skills window read them. */
export interface SkillSlotData extends GemCoreData {
    gems: Readonly<Record<string, PanelGem>>;
    /** The gems whose data says what they support or take: an older era's may not. */
    ruled: ReadonlySet<string>;
    /** The skills the character's ascendancy grants, though an item may grant them too. */
    ascendancySkills: ReadonlySet<string>;
    /** The support sockets an ascendancy's skill has at the character's level, by its gem. */
    socketLimits: ReadonlyMap<string, number>;
    /** A planned gem's values, with the levels the character's modifiers add to it. */
    valuesOf: (gem: ItemSlot) => WorkingValues;
}

/** A planned gem's values as gem-core and tooltip-core take them. */
export type WorkingValues = GemValues &
    Pick<SkillInstance, 'levelFromGlobalModifiers'>;

/** Support sockets a skill has at most. */
const MAX_SUPPORTS = MAX_GEMS_PER_GROUP - 1;

/** Nothing is over a limit that is not loaded. */
const NO_LIMITS: KalguuranLimits = [{ level: 1, count: Infinity }];

/**
 * What the editor refuses is held to the limits of the highest level: only what no
 * character may socket. A phase's own level marks, it refuses nothing.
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

/**
 * The gems of the groups, with any `extra` reference (a gem not socketed yet), and the
 * rules' data for the phase's character.
 */
export function skillSlotData(
    groups: readonly GemGroup[],
    map: ReferenceMap,
    limits: KalguuranLimits | null,
    character: PhaseCharacter = NO_CHARACTER,
    extra?: PlanReference,
): SkillSlotData {
    const references = [
        ...groups.flatMap((group) =>
            group.gems.map(({ id }) => map[refKey('gem', id)]),
        ),
        extra,
    ].filter((reference) => reference?.gem);
    const ascendancySkills = new Set(
        references
            .filter((reference) => isFromAscendancy(reference!, character))
            .map((reference) => reference!.id),
    );

    return {
        ascendancySkills,
        valuesOf: (planned) => {
            const reference = map[refKey('gem', planned.id)];
            const gem =
                planned.level === undefined && ascendancySkills.has(planned.id)
                    ? {
                          ...planned,
                          level: ascendancySkillLevel(reference, character),
                      }
                    : planned;
            const added = levelFromGlobalModifiers(
                gem,
                reference,
                character.levelBonuses ?? [],
            );

            return {
                ...gemValues(gem),
                ...(added !== 0 && { levelFromGlobalModifiers: added }),
            };
        },
        socketLimits: new Map(
            references.flatMap((reference) => {
                const isAscendancys =
                    ascendancySkills.has(reference!.id) ||
                    sourceOf(panelGem(reference!.gem!)) === 'passive';
                const count = isAscendancys
                    ? ascendancySocketCount(reference!, character)
                    : null;

                return count === null ? [] : [[reference!.id, count] as const];
            }),
        ),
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

/**
 * Whether the character has the skill from its ascendancy: a passive of the phase gives
 * it, or the ascendancy can and no equipped item does (a phase may have no tree).
 */
function isFromAscendancy(
    { id, gem }: PlanReference,
    { ascendancy, ascendancySkills, itemSkills }: PhaseCharacter,
): boolean {
    // An older era's data has no such field.
    const ascendancies: Gem['ascendancies'] | undefined = gem?.ascendancies;

    return (
        ascendancySkills.includes(id) ||
        (!itemSkills.has(id) &&
            Boolean(ascendancies?.some((one) => one.id === ascendancy)))
    );
}

/**
 * The level of a skill the ascendancy grants, which the character's gives: the gem's
 * highest where that is not known, as in a Path of Building export.
 */
function ascendancySkillLevel(
    reference: PlanReference | undefined,
    { level }: PhaseCharacter,
): number | undefined {
    if (!reference?.requirement) {
        return undefined;
    }

    return (
        grantedSkillLevel(
            { requirements: { [reference.id]: reference.requirement } },
            reference.id,
            level ?? CHARACTER.level,
        ) ?? undefined
    );
}

/** The support sockets of a skill the ascendancy grants, at the character's level; null where that is not known. */
function ascendancySocketCount(
    { id, requirement }: PlanReference,
    { level, grantedSkillSockets }: PhaseCharacter,
): number | null {
    if (level === null || !requirement || !grantedSkillSockets) {
        return null;
    }

    const skillLevel = grantedSkillLevel(
        { requirements: { [id]: requirement } },
        id,
        level,
    );

    return skillLevel === null
        ? null
        : grantedSocketCount({ grantedSkillSockets }, skillLevel);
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
    const { minLevel, maxLevel }: Partial<LimitedGem> = gem;

    return {
        name: gem.name,
        type: partial.type ?? gem.kind,
        icon: partial.icon ?? null,
        // Without the gem as an item its socket would look empty: the icon stands in.
        itemArt: partial.itemArt ?? partial.icon ?? null,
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
        ...(minLevel !== undefined && { minLevel }),
        ...(maxLevel !== undefined && { maxLevel }),
    };
}

/** What gives the skill, known only where every way to get it is of one kind. */
function sourceOf(gem: PanelGem | undefined): SkillSource | undefined {
    const sources = new Set(gem?.origins.map((origin) => GRANTED_BY[origin]));

    return sources.size === 1 ? [...sources][0] : undefined;
}

/**
 * Each group as gem-core's skill, its free sockets with it; a group without gems is an
 * empty slot. Its level, quality and corruption are given where the plan has them, the
 * levels the character's modifiers add beside its own.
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
        const source = data.ascendancySkills.has(skill.id)
            ? 'passive'
            : sourceOf(gem);
        // The supports over a level's limit stay in the plan, in sockets of their own.
        const sockets = Math.max(
            data.socketLimits.get(skill.id) ??
                gem?.maxSupportSockets ??
                MAX_SUPPORTS,
            supports.length,
        );
        const instance: SkillInstance = {
            gem: skill.id,
            ...data.valuesOf(skill),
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
 * Whether the socket is one more than the skill has at the character's level. Only a
 * mark: the support in it stays, and is moved and changed as any other.
 */
export function isOverSocketLimit(
    data: SkillSlotData,
    skill: string | undefined,
    index: number,
): boolean {
    return (
        skill !== undefined &&
        index >= (data.socketLimits.get(skill) ?? Infinity)
    );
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

        return withGems(group, [
            group.gems[0],
            ...sockets.filter((gem) => gem !== undefined),
        ]);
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
 * room for or does not take, which leave the plan. The room is the meta gem's at most: a
 * character level takes no support away.
 */
export function withSocketedSkillSwapped(
    groups: GemGroup[],
    data: SkillSlotData,
    socket: SupportPlace,
    slot: number,
): { groups: GemGroup[]; unsocketed: string[] } {
    const { skills, unsocketed } = swapSocketedSkill(
        data,
        withFreeSlot(skillSlots(groups, { ...data, socketLimits: new Map() })),
        socket,
        slot,
    );
    // gem-core moves the gems by their keys: each takes its level and quality along, the
    // two changed over by their places, as they may be the same skill.
    const intoSlot = groups[socket.skill]?.gems[socket.index + 1];
    const intoSocket = groups[slot]?.gems[0];
    const others = [socket.skill, slot].flatMap((index) =>
        (groups[index]?.gems ?? []).filter(
            (gem) => gem !== intoSlot && gem !== intoSocket,
        ),
    );
    const take = (id: string, first: ItemSlot | undefined): ItemSlot => {
        if (first?.id === id) {
            return first;
        }

        const index = others.findIndex((gem) => gem.id === id);

        return index === -1 ? { type: 'gem', id } : others.splice(index, 1)[0];
    };

    return {
        groups: skills.flatMap((skill, index) => {
            if (index !== slot && index !== socket.skill) {
                return groups[index] ?? [];
            }

            // The slot the skill left has nothing in it any more; what is known of it (what
            // granted it, its weapon sets) is not so of the one that came.
            const old = groups[index] ?? { id: gemGroupId(), gems: [] };
            const group: GemGroup =
                index === socket.skill
                    ? old
                    : {
                          id: old.id,
                          gems: old.gems,
                          ...(old.main && { main: true }),
                      };

            return skill
                ? withGems(
                      group,
                      [skill.gem, ...skill.supports].flatMap((id, place) =>
                          id === null
                              ? []
                              : take(
                                    id,
                                    index === slot
                                        ? place === 0
                                            ? intoSlot
                                            : undefined
                                        : place === socket.index + 1
                                          ? intoSocket
                                          : undefined,
                                ),
                      ),
                  )
                : [];
        }),
        unsocketed,
    };
}
