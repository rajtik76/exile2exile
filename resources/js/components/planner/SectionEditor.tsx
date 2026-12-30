import { useState } from 'react';
import { PartBoundary } from '@/components/ErrorBoundary';
import CharacterLevel from '@/components/planner/CharacterLevel';
import { GearingOrderHost } from '@/components/planner/equipment/GearingOrderHost';
import Fold from '@/components/planner/Fold';
import MarkdownField from '@/components/planner/MarkdownField';
import QuestRewards from '@/components/planner/QuestRewards';
import TreeJewelList, {
    filledSockets,
} from '@/components/planner/TreeJewelList';
import TreeNotablePriority from '@/components/planner/TreeNotablePriority';
import { Panel } from '@/components/planner/ui/Panel';
import { emptyAllocation } from '@/lib/planner';
import { firstLine } from '@/lib/shortText';
import { SECTION_META } from '@/types/planner';
import type { PlanBuild, PlanGroup, SectionKey } from '@/types/planner';

/**
 * The editor for one content group (items, gems or passive tree) within a phase.
 * Items drive priority from the paper-doll badges, gems from the skills window
 * and the passive tree from the notables the author allocates (see
 * {@link TreeNotablePriority}). Beside the visual sit the free-text notes and what else the
 * section holds, each in a {@link Fold}.
 */
export default function SectionEditor({
    sectionKey,
    group,
    onChange,
    visual,
    build,
}: {
    sectionKey: SectionKey;
    group: PlanGroup;
    /** The plan's class and ascendancy, which name the tree's notables. */
    build?: PlanBuild;
    onChange: (group: PlanGroup) => void;
    /** Optional visual (e.g. the passive tree) rendered above the priority list. */
    visual?: React.ReactNode;
}) {
    const meta = SECTION_META[sectionKey];
    const isTree = sectionKey === 'tree';
    const allocation = group.allocation ?? emptyAllocation();
    const ordered = Object.values(group.slots ?? {}).filter(
        (item) => item.priority !== null,
    ).length;
    const [orderHost, setOrderHost] = useState<HTMLElement | null>(null);
    const questRewards = isTree ? (group.questRewards ?? []) : [];

    return (
        <Panel
            section={sectionKey}
            title={meta.label}
            collapsible
            overflowVisible
            aside={
                <>
                    <Fold
                        title="Notes"
                        lead
                        hint={firstLine(group.notes) || 'Add a note'}
                    >
                        <PartBoundary part="notes field" resetKey={group.notes}>
                            <MarkdownField
                                name="note"
                                value={group.notes}
                                onChange={(notes) =>
                                    onChange({ ...group, notes })
                                }
                                placeholder={`Anything about ${meta.label.toLowerCase()} worth noting…`}
                                maxLength={20000}
                            />
                        </PartBoundary>
                    </Fold>
                    {sectionKey === 'items' && (
                        <Fold
                            title="Gearing order"
                            value={ordered || undefined}
                        >
                            <div ref={setOrderHost} />
                            {ordered === 0 && (
                                <p className="text-[16px] leading-snug text-slate">
                                    Click the # of an item to say which one to
                                    get first.
                                </p>
                            )}
                        </Fold>
                    )}
                    {sectionKey === 'gems' && (
                        <Fold
                            title="Character level"
                            value={group.characterLevel ?? 'Any'}
                        >
                            <CharacterLevel
                                level={group.characterLevel ?? null}
                                onChange={(characterLevel) =>
                                    onChange({ ...group, characterLevel })
                                }
                            />
                        </Fold>
                    )}
                    {isTree && (
                        <>
                            <Fold
                                title="Notables and keystones"
                                hint="In the order to take them"
                            >
                                <PartBoundary
                                    part="list of notables"
                                    resetKey={group.allocation}
                                >
                                    <TreeNotablePriority
                                        editable
                                        build={build}
                                        priority={group.notablePriority ?? []}
                                        allocated={allocation.allocated}
                                        variantChoices={
                                            allocation.variantChoices
                                        }
                                        onChange={(notablePriority) =>
                                            onChange({
                                                ...group,
                                                notablePriority,
                                            })
                                        }
                                    />
                                </PartBoundary>
                            </Fold>
                            <Fold
                                title="Jewels"
                                value={filledSockets(allocation).length}
                            >
                                <PartBoundary
                                    part="list of jewels"
                                    resetKey={group.allocation}
                                >
                                    <TreeJewelList
                                        build={build}
                                        allocation={allocation}
                                        onChange={(jewels) =>
                                            onChange({
                                                ...group,
                                                allocation: {
                                                    ...allocation,
                                                    jewels,
                                                },
                                            })
                                        }
                                    />
                                </PartBoundary>
                            </Fold>
                            {questRewards.length > 0 && (
                                <Fold
                                    title="Quest rewards"
                                    value={questRewards.length}
                                >
                                    <PartBoundary part="list of quest rewards">
                                        <QuestRewards
                                            ids={questRewards}
                                            onChange={(questRewards) =>
                                                onChange({
                                                    ...group,
                                                    questRewards,
                                                })
                                            }
                                        />
                                    </PartBoundary>
                                </Fold>
                            )}
                        </>
                    )}
                </>
            }
        >
            <GearingOrderHost value={orderHost}>
                {visual && (
                    <div className="lg:h-full">
                        <PartBoundary
                            part={meta.drawing}
                            // What the visual draws of each section, not the notes beside it.
                            resetKey={
                                group.allocation ?? group.slots ?? group.groups
                            }
                        >
                            {visual}
                        </PartBoundary>
                    </div>
                )}
            </GearingOrderHost>
        </Panel>
    );
}
