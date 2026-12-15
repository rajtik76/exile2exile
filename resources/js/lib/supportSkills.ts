import { supportPanel } from '@poe2-toolkit/gem-extractor/skill-types';
import type {
    PanelSkill,
    SupportPanel,
    SupportRule,
} from '@poe2-toolkit/gem-extractor/skill-types';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { GemGroup } from '@/types/planner';

/**
 * The skills of a phase's gem groups as a support's "Supportable Skills" panel reads
 * them: each group's skill gem, the further skills its gem and its supports grant,
 * and the rules of those supports. A group without a resolved skill gem is skipped.
 */
export function panelSkills(
    groups: readonly GemGroup[],
    map: ReferenceMap,
): PanelSkill[] {
    return groups.flatMap((group) => {
        const [skill, ...supports] = group.gems.map(
            (slot) => map[refKey('gem', slot.id)],
        );

        if (!skill?.gem || skill.gem.kind === 'support') {
            return [];
        }

        return [
            {
                name: skill.name,
                icon: skill.icon ?? null,
                skillTypes: skill.gem.skillTypes ?? null,
                grantedSkills: [skill, ...supports].flatMap((owner) =>
                    (owner?.scaling?.grantedSkills ?? []).map((granted) => ({
                        name: granted.name,
                        skillTypes: granted.skillTypes ?? null,
                    })),
                ),
                supports: supports
                    .map((support) => support?.gem?.supportRule)
                    .filter((rule): rule is SupportRule => Boolean(rule)),
            },
        ];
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
