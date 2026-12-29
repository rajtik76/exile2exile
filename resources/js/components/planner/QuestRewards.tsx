import { useState } from 'react';
import MoreButton from '@/components/planner/ui/MoreButton';
import Button from '@/components/ui/button';
import { useQuestRewards } from '@/lib/tooltipData';

/** How many show before the rest is asked for: a character ends up with some fifteen. */
const SHOWN = 5;

/**
 * The passives quests granted the character, beside the ring of the tree that draws them:
 * each by name with what it gives. One the tree data does not know is left out; with none, nothing shows.
 */
export default function QuestRewards({
    ids,
    onChange,
}: {
    ids: number[];
    /** Takes the rewards left once the author removes one; read-only without it. */
    onChange?: (ids: number[]) => void;
}) {
    const [showsAll, setShowsAll] = useState(false);
    const known = useQuestRewards(ids.length > 0);
    const rewards = (known ?? []).filter((reward) =>
        ids.includes(reward.skill),
    );

    const shown = showsAll ? rewards : rewards.slice(0, SHOWN);

    if (rewards.length === 0) {
        return null;
    }

    return (
        <>
            <ul className="grid gap-x-10 gap-y-1 sm:max-lg:grid-cols-2">
                {shown.map((reward) => (
                    <li
                        key={reward.skill}
                        className="flex items-start gap-2 border-b border-[var(--pl-panel-border)] px-0.5 py-1.5"
                    >
                        <div className="min-w-0 flex-1">
                            <p className="pl-text-sm text-[var(--pl-text-strong)]">
                                {reward.name}
                            </p>
                            {reward.stats.map((line) => (
                                <p
                                    key={line}
                                    className="pl-text-xs text-[var(--pl-muted)]"
                                >
                                    {line}
                                </p>
                            ))}
                        </div>
                        {onChange && (
                            <Button
                                icon
                                variant="danger"
                                title={`Remove ${reward.name}`}
                                onClick={() =>
                                    onChange(
                                        ids.filter((id) => id !== reward.skill),
                                    )
                                }
                            >
                                ✕
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {rewards.length > SHOWN && (
                <MoreButton
                    isOpen={showsAll}
                    onToggle={() => setShowsAll((all) => !all)}
                >
                    {showsAll ? 'Show fewer' : `Show all ${rewards.length}`}
                </MoreButton>
            )}
        </>
    );
}
