import { supportPanel } from '@poe2-toolkit/gem-extractor/skill-types';
import type {
    PanelSkill,
    SupportPanel,
} from '@poe2-toolkit/gem-extractor/skill-types';
import { supportBrackets } from '@poe2-toolkit/gem-extractor/support-requirement';
import type { SupportGemLike } from '@poe2-toolkit/gem-extractor/support-requirement';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { GemGroup } from '@/types/planner';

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
