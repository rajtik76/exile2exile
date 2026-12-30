import type { TreeData } from '@poe2-toolkit/tree-core';
import { useMemo } from 'react';
import { attempt } from '@/lib/brokenParts';
import { certainAttributes, phaseStats } from '@/lib/characterStats';
import type { ModMap } from '@/lib/modLines';
import { areReferencesLoaded, itemModIds, phaseItems } from '@/lib/planItems';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import {
    usePaperdollLayout,
    useQualityTypes,
    useStatDescriptions,
} from '@/lib/tooltipData';
import type {
    CharacterAttributes,
    PlanBuild,
    PlanSection,
    WeaponSetNumber,
} from '@/types/planner';

/** Whether the phase is a whole character: one without gear or passives has no attributes to go by. */
function isWholeCharacter({ tree, items }: PlanSection): boolean {
    return (
        (tree.allocation?.allocated.length ?? 0) > 0 &&
        Object.keys(items.slots ?? {}).length > 0
    );
}

/** Whether everything the phase's gear and jewels name is on the page. */
function isLoaded(
    section: PlanSection,
    references: ReferenceMap,
    mods: ModMap,
): boolean {
    return (
        phaseItems(section).every(
            (item) =>
                areReferencesLoaded(item, references) &&
                itemModIds(item).every((id) => mods[id]),
        ) &&
        (section.items.bodyRunes ?? []).every(
            (rune) => !rune || references[refKey('rune', rune.id)],
        )
    );
}

/**
 * The character's attributes in a phase with the weapon set shown: counted from its tree and
 * gear once the tree has loaded, those of the import until then and where the count is not
 * certain. Undefined where neither is known.
 */
export function usePhaseAttributes(
    treeData: TreeData | null,
    build: PlanBuild,
    section: PlanSection,
    references: ReferenceMap,
    mods: ModMap,
    weaponSet: WeaponSetNumber,
): CharacterAttributes | undefined {
    const { tree, items, gems } = section;
    const { className, ascendId } = build;
    // An older era's tree has no values to count.
    const counts = useMemo(
        () =>
            treeData !== null &&
            Object.values(treeData.nodes).some(({ statValues }) => statValues),
        [treeData],
    );
    const enabled =
        counts && (gems.groups?.length ?? 0) > 0 && isWholeCharacter(section);
    const { data: layout } = usePaperdollLayout(enabled);
    const descriptions = useStatDescriptions(enabled);
    const qualityTypes = useQualityTypes(enabled);

    const counted = useMemo(() => {
        const phase = { tree, items } as PlanSection;

        if (
            !enabled ||
            !treeData ||
            !layout ||
            !descriptions ||
            !qualityTypes ||
            !attempt(() => isLoaded(phase, references, mods), false)
        ) {
            return null;
        }

        const character = { className, ascendId };

        return attempt(
            () =>
                certainAttributes(
                    treeData,
                    character,
                    phaseStats(
                        {
                            tree: treeData,
                            layout,
                            descriptions,
                            qualityTypes,
                            references,
                            mods,
                        },
                        character,
                        phase,
                        weaponSet,
                    ),
                ),
            null,
        );
    }, [
        enabled,
        treeData,
        layout,
        descriptions,
        qualityTypes,
        className,
        ascendId,
        tree,
        items,
        references,
        mods,
        weaponSet,
    ]);

    return counted ?? gems.attributes;
}
