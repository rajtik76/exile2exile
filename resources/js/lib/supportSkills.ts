import {
    panelSkill,
    supportPanel,
} from '@poe2-toolkit/gem-extractor/skill-types';
import type {
    PanelSkill,
    PanelSkillSource,
    SupportPanel,
} from '@poe2-toolkit/gem-extractor/skill-types';
import { supportBrackets } from '@poe2-toolkit/gem-extractor/support-requirement';
import type { SupportGemLike } from '@poe2-toolkit/gem-extractor/support-requirement';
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
    const data = panelSource(groups, map);

    return groups.flatMap((group) => groupSkill(group, map, data) ?? []);
}

/**
 * The supports socketed in a skill they do not support, the skill itself nor any
 * further skill it has, keyed `<group id>:<index>`. A skill or support without the
 * data to tell (one from before 1.0.0.4.3) is never one of them.
 */
export function ineffectiveSupportKeys(
    groups: readonly GemGroup[],
    map: ReferenceMap,
): Set<string> {
    const data = panelSource(groups, map);
    const keys = new Set<string>();

    for (const group of groups) {
        const skill = groupSkill(group, map, data);

        if (!skill?.skillTypes) {
            continue;
        }

        group.gems.forEach((support, index) => {
            const rule = data.gems[support.id]?.supportRule;

            if (
                index > 0 &&
                rule &&
                supportPanel(rule, [skill]).supportable.length === 0
            ) {
                keys.add(`${group.id}:${index}`);
            }
        });
    }

    return keys;
}

/** The groups' gems as {@link panelSkill} reads them, keyed by gem id. */
function panelSource(
    groups: readonly GemGroup[],
    map: ReferenceMap,
): PanelSkillSource {
    const references = groups
        .flatMap((group) => group.gems)
        .map(({ id }) => [id, map[refKey('gem', id)]] as const);

    return {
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
}

/** A group's skill gem with its supports; null without a resolved skill gem. */
function groupSkill(
    { gems: [skill, ...supports] }: GemGroup,
    map: ReferenceMap,
    data: PanelSkillSource,
): PanelSkill | null {
    if (!skill || map[refKey('gem', skill.id)]?.gem?.kind === 'support') {
        return null;
    }

    return panelSkill(
        data,
        skill.id,
        supports.map((support) => support.id),
    );
}

/** A gem socketed in the phase's gem groups, by id, as {@link supportBrackets} counts it. */
export interface SocketedGem extends SupportGemLike {
    id: string;
}

/**
 * Every gem socketed in the phase's gem groups, one entry per socket. A gem without
 * the field (data from before 1.0.0.4.3) takes nothing.
 */
export function socketedSupports(
    groups: readonly GemGroup[],
    map: ReferenceMap,
): SocketedGem[] {
    return groups
        .flatMap((group) => group.gems)
        .map(({ id }) => ({
            id,
            supportRequirement:
                map[refKey('gem', id)]?.gem?.supportRequirement ?? null,
        }));
}

/**
 * The brackets after a support's "Support Requirements" attributes; null outside a
 * phase (no socketed gems to count) or for a reference that takes none. A support
 * the phase already sockets reads as that gem wherever it is named; any other counts
 * itself in on top, as one in the inventory does.
 */
export function supportBracketsFor(
    reference: PlanReference | undefined,
    socketed: readonly SocketedGem[] | null,
): ReturnType<typeof supportBrackets> {
    const requirement = reference?.gem?.supportRequirement;

    if (!requirement || socketed === null) {
        return null;
    }

    return supportBrackets({ supportRequirement: requirement }, socketed, {
        isSocketed: socketed.some((gem) => gem.id === reference?.id),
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
