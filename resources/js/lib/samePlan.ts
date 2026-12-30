import { isBareSkill } from '@/lib/ascendancySkills';
import { sameContent } from '@/lib/localDraft';
import { emptySection } from '@/lib/planner';
import type { PlanContent } from '@/lib/planner';
import type { GemGroup } from '@/types/planner';

/** The skills the plan's ascendancy gives one of its phases. */
export type GivenSkills = (
    plan: Pick<PlanContent, 'build' | 'sections'>,
    sectionKey: string,
) => readonly string[];

/** The groups `longer` holds after all of `shorter`'s; null where it does not start with them. */
function groupsAfter(
    shorter: readonly GemGroup[],
    longer: readonly GemGroup[],
): GemGroup[] | null {
    return shorter.every((group, index) =>
        sameContent({ ...group, id: '' }, { ...longer[index], id: '' }),
    )
        ? longer.slice(shorter.length)
        : null;
}

/**
 * Whether two plans hold the same work of the author's: the ascendancy's skills the
 * editor has added to one of them alone do not count, nor do the random ids of the gem
 * groups. Null where that takes `given`, which is null until the skills are loaded.
 */
export function samePlan(
    a: PlanContent,
    b: PlanContent,
    given: GivenSkills | null,
): boolean | null {
    const { sections: sectionsA, ...restA } = a;
    const { sections: sectionsB, ...restB } = b;

    // The version only says how the plan is written.
    if (
        !sameContent(
            { ...restA, schemaVersion: undefined },
            { ...restB, schemaVersion: undefined },
        )
    ) {
        return false;
    }

    let isKnown = true;

    for (const key of new Set([
        ...Object.keys(sectionsA),
        ...Object.keys(sectionsB),
    ])) {
        const { gems: gemsA, ...otherA } = sectionsA[key] ?? emptySection();
        const { gems: gemsB, ...otherB } = sectionsB[key] ?? emptySection();
        const { groups: groupsA = [], ...gemsRestA } = gemsA;
        const { groups: groupsB = [], ...gemsRestB } = gemsB;

        if (
            !sameContent(otherA, otherB) ||
            !sameContent(gemsRestA, gemsRestB)
        ) {
            return false;
        }

        const [shorter, longer, plan] =
            groupsA.length <= groupsB.length
                ? [groupsA, groupsB, b]
                : [groupsB, groupsA, a];
        const added = groupsAfter(shorter, longer);

        if (added === null || !added.every(isBareSkill)) {
            return false;
        }

        if (added.length === 0) {
            continue;
        }

        if (given === null) {
            isKnown = false;

            continue;
        }

        const skills = given(plan, key);

        if (!added.every(({ gems }) => skills.includes(gems[0].id))) {
            return false;
        }
    }

    return isKnown ? true : null;
}
