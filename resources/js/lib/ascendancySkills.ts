import type { SkillTypes } from '@poe2-toolkit/gem-extractor';
import { buildAscendancySkills } from '@poe2-toolkit/tree-core';
import type { AscendancySkill } from '@poe2-toolkit/tree-core';
import { gemGroupId } from '@/lib/gemGroups';
import { gemValues } from '@/lib/gemValues';
import { emptySection } from '@/lib/planner';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { MAX_GEM_GROUPS } from '@/types/planner';
import type {
    GemGroup,
    ItemPlan,
    PlanSection,
    SkillSource,
} from '@/types/planner';
import type { TreeAllocation } from '@/types/tree';

/**
 * The skills a phase's ascendancy gives: they join its gem groups by themselves and stay
 * while the ascendancy gives them. One no longer given goes, unless the author has put
 * supports in it: then it is a skill as any other, theirs to remove.
 */

/** The build's ascendancy as the class catalog has it: its key in the tree, GGG's internal id (`Witch2`) and its name. */
export interface Ascendancy {
    id: string;
    internalId: string;
    name: string;
}

const NONE: readonly string[] = [];

/** The gems the ascendancy gives the phase, by the passives allocated in it. */
export function ascendancySkillIds(
    skills: readonly AscendancySkill[] | null,
    ascendancy: Ascendancy | null,
    allocation: TreeAllocation | null | undefined,
): readonly string[] {
    if (skills === null || ascendancy === null) {
        return NONE;
    }

    return buildAscendancySkills(skills, {
        ascendId: ascendancy.id,
        allocated: allocation?.allocated ?? [],
        variantChoices: allocation?.variantChoices ?? {},
    });
}

/** The allocated passive that grants the skill, as the source of its group. */
export function ascendancySkillSource(
    skills: readonly AscendancySkill[] | null,
    ascendancy: Ascendancy | null,
    allocation: TreeAllocation | null | undefined,
    gem: string,
): SkillSource | undefined {
    const node = skills?.find(
        (skill) =>
            ascendancySkillIds([skill], ascendancy, allocation)[0] === gem,
    )?.node;

    return node === undefined ? undefined : { type: 'tree', node };
}

/**
 * Whether the skills window has a row for the skill: not for the command of a minion, a
 * band of the minion's own row, nor for a skill no support goes in. Seen in the game for
 * the commands of the Disciple of Varashta's djinns, inferred from the data for the rest.
 */
export function hasOwnRow({ gem }: PlanReference): boolean {
    const skillTypes: SkillTypes | null | undefined = gem?.skillTypes;

    return (
        !skillTypes?.cannotBeSupported &&
        !skillTypes?.types.includes('CommandsMinions')
    );
}

function isAdded(reference: PlanReference | undefined): boolean {
    return reference !== undefined && hasOwnRow(reference);
}

/**
 * The groups with the ascendancy's skills they lack at the end, the same array where they
 * lack none. A skill waits for its reference, which tells whether it has a row.
 */
export function withAscendancySkills(
    groups: GemGroup[],
    skills: readonly string[],
    map: ReferenceMap,
    sourceOf: (gem: string) => SkillSource | undefined = () => undefined,
): GemGroup[] {
    const present = new Set(groups.map(({ gems }) => gems[0]?.id));
    const missing = skills.filter(
        (id) => !present.has(id) && isAdded(map[refKey('gem', id)]),
    );
    const added = missing.slice(0, Math.max(0, MAX_GEM_GROUPS - groups.length));

    return added.length === 0
        ? groups
        : [
              ...groups,
              ...added.map((id) => {
                  const source = sourceOf(id);

                  return {
                      id: gemGroupId(),
                      gems: [{ type: 'gem' as const, id }],
                      ...(source && { source }),
                  };
              }),
          ];
}

/** Whether the group is a lone skill gem with nothing set on it, as the editor adds one. */
export function isBareSkill({
    gems,
    weaponSets,
    mainSkill,
    calcsMainSkill,
}: GemGroup): boolean {
    const [{ minion, parts, calcsParts }] = gems;

    return (
        gems.length === 1 &&
        Object.keys(gemValues(gems[0])).length === 0 &&
        [
            weaponSets,
            mainSkill,
            calcsMainSkill,
            minion,
            parts,
            calcsParts,
        ].every((picked) => picked === undefined)
    );
}

/** The groups without the skills given before and not after, but for those with supports or anything set on them; the same array where none goes. */
export function withoutLostSkills(
    groups: GemGroup[],
    before: readonly string[],
    after: readonly string[],
): GemGroup[] {
    const kept = groups.filter(
        (group) =>
            !isBareSkill(group) ||
            !before.includes(group.gems[0].id) ||
            after.includes(group.gems[0].id),
    );

    return kept.length === groups.length ? groups : kept;
}

/** The plan with each phase's gem groups holding its ascendancy's skills; the same plan where they all do. */
export function withPhaseSkills<
    T extends { sections: Record<string, PlanSection> },
>(
    plan: T,
    skills: Readonly<Record<string, readonly string[]>>,
    map: ReferenceMap,
    sourceOf: (
        section: PlanSection,
        gem: string,
    ) => SkillSource | undefined = () => undefined,
): T {
    const sections = { ...plan.sections };
    let changed = false;

    for (const [key, ids] of Object.entries(skills)) {
        const section = sections[key] ?? emptySection();
        const groups = section.gems.groups ?? [];
        const next = withAscendancySkills(groups, ids, map, (gem) =>
            sourceOf(section, gem),
        );

        if (next !== groups) {
            sections[key] = {
                ...section,
                gems: { ...section.gems, groups: next },
            };
            changed = true;
        }
    }

    return changed ? { ...plan, sections } : plan;
}

/** The places of the groups the ascendancy holds in the plan: the first of each skill it adds. */
export function ascendancyGroups(
    groups: readonly GemGroup[],
    skills: readonly string[],
    map: ReferenceMap,
): ReadonlySet<number> {
    return new Set(
        skills
            .filter((id) => isAdded(map[refKey('gem', id)]))
            .map((id) => groups.findIndex(({ gems }) => gems[0]?.id === id))
            .filter((index) => index !== -1),
    );
}

/**
 * What gives each group's skill, by the group's place: the item its source names, else the
 * ascendancy for those it holds. A skill the plan does not know the source of is not told.
 */
export function skillOrigins(
    groups: readonly GemGroup[],
    ascendancy: { name: string; groups: ReadonlySet<number> } | null,
    slots: Readonly<Record<string, ItemPlan>>,
    map: ReferenceMap,
): ReadonlyMap<number, string> {
    const nameOf = ({ base, name }: ItemPlan): string | undefined =>
        name || (base ? map[refKey(base.type, base.id)]?.name : undefined);

    return new Map(
        groups.flatMap(({ source }, index) => {
            const item =
                source?.type === 'item' ? slots[source.slot] : undefined;
            const origin = item
                ? nameOf(item)
                : ascendancy?.groups.has(index)
                  ? ascendancy.name
                  : undefined;

            return origin ? [[index, origin] as const] : [];
        }),
    );
}

/** The gems whose skill an equipped item gives, by its base or by a mod of a unique. */
export function itemSkillIds(
    slots: Readonly<Record<string, ItemPlan>>,
    map: ReferenceMap,
): ReadonlySet<string> {
    return new Set(
        Object.values(slots).flatMap(({ base }) => {
            const reference = base && map[refKey(base.type, base.id)];

            if (!reference) {
                return [];
            }

            return [
                ...(reference.item?.grantedSkills ?? []),
                ...Object.values(reference.uniqueMods ?? {}).flatMap(
                    (mod) => mod.grantedSkills ?? [],
                ),
            ]
                .flatMap(({ gem }) => gem ?? [])
                .concat(Object.keys(reference.gems ?? {}));
        }),
    );
}
