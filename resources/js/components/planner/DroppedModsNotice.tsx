import { LABEL_CLASS } from '@/components/planner/ui/Text';
import { ALL_EQUIPMENT_SLOTS } from '@/types/planner';
import type { ImportReport } from '@/types/planner';

/** Planner slot key → its paper-doll label ("gloves" → "Gloves"). */
const SLOT_LABEL: Record<string, string> = Object.fromEntries(
    ALL_EQUIPMENT_SLOTS.map((slot) => [slot.key, slot.label]),
);

/** The lines of each slot, those the same in more phases once, with the phases named. */
function groupBySlot(
    dropped: ImportReport['dropped'],
): { label: string; lines: string[] }[] {
    const groups = new Map<
        string,
        { slot: string; lines: string[]; phases: string[] }
    >();

    for (const { phase, slots } of dropped) {
        for (const [slot, lines] of Object.entries(slots)) {
            const key = JSON.stringify([slot, lines]);
            const group = groups.get(key) ?? { slot, lines, phases: [] };

            groups.set(key, {
                ...group,
                phases: phase === null ? [] : [...group.phases, phase],
            });
        }
    }

    return [...groups.values()].map(({ slot, lines, phases }) => ({
        label: [SLOT_LABEL[slot] ?? slot, phases.join(', ')]
            .filter(Boolean)
            .join(' - '),
        lines,
    }));
}

/**
 * A dismissible notice of what a PoB import had no place for, grouped by the slot it came
 * from: an item in a slot the planner lacks, a socketed thing that is no known rune. A
 * line no known mod explains is not here, it stays on its item as text. The loadouts and
 * sets that became no phase come first.
 */
export default function DroppedModsNotice({
    report,
    onDismiss,
}: {
    report: ImportReport;
    onDismiss: () => void;
}) {
    const groups = [
        { label: 'Loadouts and sets', lines: report.leftOut },
        ...groupBySlot(report.dropped),
    ].filter(({ lines }) => lines.length > 0);

    if (groups.length === 0) {
        return null;
    }

    const total = groups.reduce((sum, { lines }) => sum + lines.length, 0);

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
                {groups.map(({ label, lines }, group) => (
                    <li key={group}>
                        <p className={LABEL_CLASS}>{label}</p>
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
