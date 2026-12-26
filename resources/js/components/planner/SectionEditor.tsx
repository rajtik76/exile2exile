import MarkdownField from '@/components/planner/MarkdownField';
import QuestRewards from '@/components/planner/QuestRewards';
import TreeNotablePriority from '@/components/planner/TreeNotablePriority';
import { Panel } from '@/components/planner/ui/Panel';
import { SECTION_META } from '@/types/planner';
import type { PlanBuild, PlanGroup, SectionKey } from '@/types/planner';

/**
 * The editor for one content group (items, gems or passive tree) within a phase.
 * Items drive priority from the paper-doll badges, gems from the skills window
 * and the passive tree from the notables the author allocates (see
 * {@link TreeNotablePriority}); below sits a free-text notes field for prose.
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

    return (
        <Panel title={meta.label} collapsible overflowVisible>
            {visual && <div className="mb-5">{visual}</div>}

            {isTree && (
                <div className="mb-4">
                    <p className="pl-text-sm mb-4 text-[var(--pl-muted)]">
                        {meta.hint}
                    </p>
                    <TreeNotablePriority
                        editable
                        build={build}
                        priority={group.notablePriority ?? []}
                        allocated={group.allocation?.allocated ?? []}
                        variantChoices={group.allocation?.variantChoices}
                        onChange={(notablePriority) =>
                            onChange({ ...group, notablePriority })
                        }
                    />
                    <QuestRewards
                        ids={group.questRewards ?? []}
                        onChange={(questRewards) =>
                            onChange({ ...group, questRewards })
                        }
                    />
                </div>
            )}

            <div className="mt-4">
                <MarkdownField
                    label="Notes"
                    value={group.notes}
                    onChange={(notes) => onChange({ ...group, notes })}
                    placeholder={`Anything about ${meta.label.toLowerCase()} worth noting…`}
                    rows={3}
                    maxLength={20000}
                />
            </div>
        </Panel>
    );
}
