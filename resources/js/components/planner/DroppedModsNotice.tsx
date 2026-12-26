import { LABEL_CLASS } from '@/components/planner/ui/Text';
import { ALL_EQUIPMENT_SLOTS } from '@/types/planner';

/** Planner slot key → its paper-doll label ("gloves" → "Gloves"). */
const SLOT_LABEL: Record<string, string> = Object.fromEntries(
    ALL_EQUIPMENT_SLOTS.map((slot) => [slot.key, slot.label]),
);

/**
 * A dismissible notice of what a PoB import had no place for, grouped by the slot it came
 * from: an item in a slot the planner lacks, a socketed thing that is no known rune. A
 * line no known mod explains is not here, it stays on its item as text.
 */
export default function DroppedModsNotice({
    dropped,
    onDismiss,
}: {
    dropped: Record<string, string[]>;
    onDismiss: () => void;
}) {
    const groups = Object.entries(dropped).filter(
        ([, lines]) => lines.length > 0,
    );

    if (groups.length === 0) {
        return null;
    }

    const total = groups.reduce((sum, [, lines]) => sum + lines.length, 0);

    return (
        <div role="status" className="notice mb-8 p-4">
            <div className="flex items-start justify-between gap-4">
                <div>
                    <p className="pl-text-sm font-medium text-[var(--pl-text-strong)]">
                        {total} thing{total === 1 ? '' : 's'} couldn't be
                        imported
                    </p>
                    <p className="pl-text-xs mt-0.5 text-[var(--pl-muted)]">
                        The planner has no place for these yet. Everything else
                        was imported.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={onDismiss}
                    aria-label="Dismiss"
                    className="inline-flex size-6 shrink-0 items-center justify-center rounded-[var(--pl-radius)] text-mist transition-colors duration-[120ms] hover:text-paper focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400"
                >
                    <svg
                        viewBox="0 0 16 16"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        strokeLinecap="round"
                        className="size-4"
                    >
                        <path d="M4 4l8 8M12 4l-8 8" />
                    </svg>
                </button>
            </div>

            <ul className="mt-3 flex flex-col gap-3">
                {groups.map(([slot, lines]) => (
                    <li key={slot}>
                        <p className={LABEL_CLASS}>
                            {SLOT_LABEL[slot] ?? slot}
                        </p>
                        <ul className="mt-1 flex flex-col gap-0.5">
                            {lines.map((line, index) => (
                                <li
                                    key={index}
                                    className="pl-text-sm text-[var(--pl-muted)]"
                                >
                                    {line}
                                </li>
                            ))}
                        </ul>
                    </li>
                ))}
            </ul>
        </div>
    );
}
