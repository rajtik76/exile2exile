import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import { UNDRAWN_SLOTS } from '@/types/planner';
import type { ItemPlan, RuneRef } from '@/types/planner';

/** The sockets of the body, in the order the plan keeps their runes. */
const BODY_SOCKETS = ['Helmet', 'Body', 'Body', 'Gloves', 'Boots'];

/**
 * What the character has on that the paper doll does not draw: coins, and the runes on the
 * body of one without the passive that gives their sockets, each by its name.
 */
export default function UndrawnItems({
    slots,
    bodyRunes = [],
    map,
    onRemove,
}: {
    slots: Readonly<Record<string, ItemPlan>>;
    bodyRunes?: readonly (RuneRef | null)[];
    map: ReferenceMap;
    /** Takes the item out of its slot; none to only read. */
    onRemove?: (slot: string) => void;
}) {
    const items = UNDRAWN_SLOTS.flatMap(({ key, label }) => {
        const item = slots[key];

        return item
            ? [
                  {
                      key,
                      label,
                      name:
                          item.name ||
                          (item.base &&
                              map[refKey(item.base.type, item.base.id)]
                                  ?.name) ||
                          item.base?.id,
                  },
              ]
            : [];
    });
    const runes = bodyRunes.flatMap((rune, socket) =>
        rune ? [`${BODY_SOCKETS[socket]}: ${rune.id}`] : [],
    );

    if (items.length === 0 && runes.length === 0) {
        return null;
    }

    return (
        <section className="pl-text-sm w-full text-bone">
            <h3 className="mb-1 font-display text-[17px] text-mist">
                Also equipped
            </h3>
            <ul className="flex flex-col gap-1">
                {items.map(({ key, label, name }) => (
                    <li key={key} className="flex items-baseline gap-2">
                        <span className="text-mist">{label}</span>
                        <span>{name}</span>
                        {onRemove && (
                            <button
                                type="button"
                                aria-label={`Remove ${name} from ${label}`}
                                onClick={() => onRemove(key)}
                                className="text-blood-lit hover:underline focus-visible:outline-2 focus-visible:outline-ember-400"
                            >
                                Remove
                            </button>
                        )}
                    </li>
                ))}
                {runes.length > 0 && (
                    <li className="flex items-baseline gap-2">
                        <span className="shrink-0 text-mist">
                            Runes on the body
                        </span>
                        <span>{runes.join(', ')}</span>
                    </li>
                )}
            </ul>
        </section>
    );
}
