import { ALL_EQUIPMENT_SLOTS, SECTION_META } from '@/types/planner';
import type { PlanTab, SectionKey } from '@/types/planner';

/** The errors the editor shows beside the field they belong to. */
const SHOWN_AT_FIELD = ['title', 'description', 'gamePatch', 'tabs'];

/**
 * Why the server refused a plan, one readable line per error without a field of its
 * own: `sections.act-1.items.slots.ring2` becomes "Act I · Ring 2: …". The server keys an
 * error by its path in the payload and repeats that path inside a default message, so
 * there it is cut to its last part.
 */
export function planSaveProblems(
    errors: Record<string, string | undefined>,
    tabs: PlanTab[],
): string[] {
    const problems = Object.entries(errors).flatMap(([key, message]) => {
        if (!message || SHOWN_AT_FIELD.includes(key)) {
            return [];
        }

        const path = key.split('.');
        const text = message.replace(key, path[path.length - 1]);
        const place = placeOf(path, tabs);

        return [place === '' ? text : `${place}: ${text}`];
    });

    return [...new Set(problems)];
}

function placeOf(path: string[], tabs: PlanTab[]): string {
    if (path[0] === 'tabs') {
        return 'Phases';
    }

    if (path[0] !== 'sections') {
        return '';
    }

    const [, phase, section, group, slotKey] = path;
    const slot =
        group === 'slots'
            ? ALL_EQUIPMENT_SLOTS.find(({ key }) => key === slotKey)
            : undefined;

    return [
        tabs.find(({ id }) => id === phase)?.label,
        slotName(slot) ?? SECTION_META[section as SectionKey]?.label,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** A slot's label, numbered as its key is where several share one (the rings). */
function slotName(
    slot: (typeof ALL_EQUIPMENT_SLOTS)[number] | undefined,
): string | undefined {
    if (!slot) {
        return undefined;
    }

    const shared =
        ALL_EQUIPMENT_SLOTS.filter(({ label }) => label === slot.label).length >
        1;
    const number = slot.key.match(/\d+$/)?.[0];

    return shared && number ? `${slot.label} ${number}` : slot.label;
}
