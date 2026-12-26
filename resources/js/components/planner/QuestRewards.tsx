import Button from '@/components/planner/Button';
import { LABEL_CLASS } from '@/components/planner/ui/Text';
import { useQuestRewards } from '@/lib/tooltipData';

/**
 * The passives quests granted the character, which are not on the tree: each by name with
 * what it gives. One the tree data does not know is left out; with none, nothing shows.
 */
export default function QuestRewards({
    ids,
    onChange,
}: {
    ids: number[];
    /** Takes the rewards left once the author removes one; read-only without it. */
    onChange?: (ids: number[]) => void;
}) {
    const known = useQuestRewards(ids.length > 0);
    const rewards = (known ?? []).filter((reward) =>
        ids.includes(reward.skill),
    );

    if (rewards.length === 0) {
        return null;
    }

    return (
        <div className="mt-5">
            <p className={LABEL_CLASS}>Quest rewards</p>
            <ul className="mt-2 grid gap-1.5 sm:grid-cols-2">
                {rewards.map((reward) => (
                    <li
                        key={reward.skill}
                        className="flex items-start gap-2 rounded-[var(--pl-radius)] border border-[var(--pl-panel-border)] bg-[var(--pl-panel-2)] px-2.5 py-1.5"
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
        </div>
    );
}
