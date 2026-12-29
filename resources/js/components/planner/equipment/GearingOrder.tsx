import { useState } from 'react';
import { ItemCard } from '@/components/build/ItemDisplay';
import { CursorTooltip, rarityTone } from '@/components/build/tooltip';
import { toDisplayItem } from '@/components/planner/equipment/displayItem';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import { useMods } from '@/components/planner/ModsContext';
import type { ModMap } from '@/lib/modLines';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

/**
 * The gearing order: every item with a priority number, first the one to get first, so that
 * it reads at a glance without looking for the numbers on the paper doll.
 */
export default function GearingOrder({
    items,
    map,
    onHover,
}: {
    items: Array<{ slot: SlotDef; item: ItemPlan }>;
    map: ReferenceMap;
    /** Report which slot is hovered so its paper-doll tile can highlight (null = none). */
    onHover: (slotKey: string | null) => void;
}) {
    // The hovered row and the cursor, driving a portalled tooltip that can't be
    // clipped by the panel's overflow (unlike the tile's in-flow hover tooltip).
    const [active, setActive] = useState<{
        slotKey: string;
        x: number;
        y: number;
    } | null>(null);
    const { map: mods } = useMods();

    const activeEntry = active
        ? items.find((entry) => entry.slot.key === active.slotKey)
        : undefined;

    return (
        <div className="w-full">
            <ol>
                {items.map(({ slot, item }) => {
                    const reference = item.base
                        ? map[refKey(item.base.type, item.base.id)]
                        : undefined;

                    return (
                        <li
                            key={slot.key}
                            onMouseEnter={() => onHover(slot.key)}
                            onMouseMove={(event) =>
                                setActive({
                                    slotKey: slot.key,
                                    x: event.clientX,
                                    y: event.clientY,
                                })
                            }
                            onMouseLeave={() => {
                                onHover(null);
                                setActive(null);
                            }}
                            className="flex items-baseline gap-3 border-b border-pewter-900 py-2 font-display text-[18px] leading-snug text-[#fbe6cb]"
                        >
                            <span className="w-5 shrink-0 text-ember-400 tabular-nums">
                                {item.priority}
                            </span>
                            <span className="shrink-0">{slot.label}</span>
                            <span
                                className="ml-auto min-w-0 truncate text-[15px]"
                                style={{ color: rarityTone(item.rarity).text }}
                            >
                                {item.name ||
                                    (reference?.name ?? item.base?.id)}
                            </span>
                        </li>
                    );
                })}
            </ol>

            {/* Portalled cursor tooltip - same card as the paper-doll, never clipped. */}
            {active && activeEntry && (
                <CursorTooltip
                    x={active.x}
                    y={active.y}
                    resetKey={activeEntry.item}
                >
                    <OrderCard {...activeEntry} map={map} mods={mods} />
                </CursorTooltip>
            )}
        </div>
    );
}

/** Read inside the tooltip's boundary: an item that cannot be read costs its card alone. */
function OrderCard({
    slot,
    item,
    map,
    mods,
}: {
    slot: SlotDef;
    item: ItemPlan;
    map: ReferenceMap;
    mods: ModMap;
}) {
    return <ItemCard item={toDisplayItem(slot, item, map, mods)} />;
}
