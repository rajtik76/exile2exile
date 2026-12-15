import {
    panelSkill,
    supportPanel,
} from '@poe2-toolkit/gem-extractor/skill-types';
import type {
    PanelSkill,
    PanelSkillSource,
    SupportPanel,
} from '@poe2-toolkit/gem-extractor/skill-types';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { GemGroup } from '@/types/planner';

/**
 * The skills of a phase's gem groups as a support's "Supportable Skills" panel reads
 * them: each group's skill gem with the supports socketed in it. A group without a
 * resolved skill gem is skipped.
 */
export function panelSkills(
    groups: readonly GemGroup[],
    map: ReferenceMap,
): PanelSkill[] {
    const references = groups
        .flatMap((group) => group.gems)
        .map(({ id }) => [id, map[refKey('gem', id)]] as const);
    const data: PanelSkillSource = {
        gems: Object.fromEntries(
            references.flatMap(([id, reference]) =>
                reference?.gem ? [[id, reference.gem]] : [],
            ),
        ),
        scaling: Object.fromEntries(
            references.map(([id, reference]) => [
                id,
                reference?.scaling ?? undefined,
            ]),
        ),
    };

    return groups.flatMap(({ gems: [skill, ...supports] }) => {
        if (!skill || map[refKey('gem', skill.id)]?.gem?.kind === 'support') {
            return [];
        }

        const panel = panelSkill(
            data,
            skill.id,
            supports.map((support) => support.id),
        );

        return panel ? [panel] : [];
    });
}

/**
 * The two boxes under a support gem's tooltip for the given skills; null for a
 * reference that isn't a support with a rule (data from before 1.0.0.4.3) or when
 * there are no skills to split (a tooltip outside a phase's gems).
 */
export function supportPanelFor(
    reference: PlanReference | undefined,
    skills: readonly PanelSkill[] | null,
): SupportPanel | null {
    const rule = reference?.gem?.supportRule;

    if (!rule || skills === null) {
        return null;
    }

    return supportPanel(rule, skills);
}
