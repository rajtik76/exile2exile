import { useState } from 'react';
import { dismissPinnedTooltip, SlotTile } from '@/components/build/ItemDisplay';
import {
    emptyItem,
    isEmptyItem,
    toDisplayItem,
} from '@/components/planner/equipment/displayItem';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import PrioritySelector from '@/components/planner/equipment/PrioritySelector';
import PriorityStrip from '@/components/planner/equipment/PriorityStrip';
import SlotEditor from '@/components/planner/equipment/SlotEditor';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import ScaleToFit from '@/components/planner/ScaleToFit';
import { refKey } from '@/lib/planReferences';
import { cn } from '@/lib/utils';
import {
    ALL_EQUIPMENT_SLOTS,
    EQUIPMENT_SLOTS,
    THIRD_RING_SLOT,
    WEAPON_SET_SLOTS,
} from '@/types/planner';
import type { ItemPlan, WeaponSetNumber } from '@/types/planner';

const WEAPON_SET_TITLE: Record<WeaponSetNumber, string> = {
    1: 'Main weapon set',
    2: 'Swap weapon set',
    3: 'Third weapon set',
};

const WEAPON_SET_LABEL: Record<WeaponSetNumber, string> = {
    1: 'I',
    2: 'II',
    3: 'III',
};

/**
 * A small switch sitting just above a weapon/off-hand tile that swaps the whole doll between
 * its weapon sets. Rendered twice - once per column - so either hand can trigger the
 * switch without reaching across the doll.
 */
function WeaponSetToggle({
    sets,
    active,
    onChange,
}: {
    sets: WeaponSetNumber[];
    active: WeaponSetNumber;
    onChange: (set: WeaponSetNumber) => void;
}) {
    return (
        <div className="absolute -top-2 left-1/2 z-20 flex -translate-x-1/2 -translate-y-full rounded-[2px] border border-line bg-void p-px">
            {sets.map((set) => (
                <button
                    key={set}
                    type="button"
                    title={WEAPON_SET_TITLE[set]}
                    aria-pressed={active === set}
                    onClick={() => onChange(set)}
                    className={cn(
                        'pl-text-xs flex h-5 min-w-5 items-center justify-center px-1 font-semibold transition-colors',
                        active === set
                            ? 'bg-stone-700 text-paper shadow-[inset_0_-2px_0_var(--color-ember-500)]'
                            : 'text-mist hover:text-paper',
                    )}
                >
                    {WEAPON_SET_LABEL[set]}
                </button>
            ))}
        </div>
    );
}

/**
 * The items paper-doll: a grid of equipment slots the author
 * fills. Each slot holds a full PoB-style item - a rarity, a GGPK base/unique (its
 * icon + implicits), attribute requirements, real GGPK affixes rolled to a value, and
 * rune sockets - edited in a modal. Only the base/unique ref, rune refs and mod ids are
 * stored; icons, wording and ranges all resolve live.
 */
export default function PlannerEquipment({
    slots,
    editable,
    onChange,
    thirdWeaponSet = false,
    thirdRing = false,
}: {
    slots: Record<string, ItemPlan>;
    editable: boolean;
    onChange?: (slots: Record<string, ItemPlan>) => void;
    /** Whether the phase's tree grants a third weapon set (Manifold Master), as PoB offers it. */
    thirdWeaponSet?: boolean;
    /** Whether the phase's tree grants a third ring slot (Unfurled Finger), as PoB offers it. */
    thirdRing?: boolean;
}) {
    const { map } = useReferences();
    const { map: mods } = useMods();
    const [openSlot, setOpenSlot] = useState<string | null>(null);
    // The slot whose priority-strip miniature is hovered - its paper-doll tile lights up.
    const [hoveredSlot, setHoveredSlot] = useState<string | null>(null);
    // Which weapon pair the doll shows/edits right now - every set is stored under
    // its own slot keys (weapon1swap, weapon1set3, ...) but never rendered alongside
    // another, so a toggle switches the same two grid cells between them.
    const [selectedSet, setSelectedSet] = useState<WeaponSetNumber>(1);

    // The third set shows once the tree grants it, or while it still holds a weapon
    // (a tree change never hides gear the author already planned).
    const sets: WeaponSetNumber[] =
        thirdWeaponSet ||
        WEAPON_SET_SLOTS[3].some((slot) => slots[slot.key] !== undefined)
            ? [1, 2, 3]
            : [1, 2];
    const activeSet = sets.includes(selectedSet) ? selectedSet : 1;

    const [weapon1Slot, weapon2Slot] = WEAPON_SET_SLOTS[activeSet];

    // Switching weapon sets swaps which slot key the same grid cell renders
    // (weapon1 <-> weapon1swap) - an editor left open on one of THOSE two cells would
    // either vanish (its cell no longer matches `openSlot`) or, worse, silently
    // reappear if the author toggles back, so it closes with the switch. An editor
    // open on an unrelated slot (e.g. helmet) is untouched.
    function selectSetAndCloseEditor(set: WeaponSetNumber): void {
        setSelectedSet(set);
        setOpenSlot((open) =>
            open === weapon1Slot.key || open === weapon2Slot.key ? null : open,
        );
    }

    function setItem(slotKey: string, item: ItemPlan): void {
        onChange?.({ ...slots, [slotKey]: item });
    }

    function clearSlot(slotKey: string): void {
        const next = { ...slots };
        delete next[slotKey];
        onChange?.(next);
        setOpenSlot(null);
    }

    // A two-handed main weapon claims the off-hand: it can't be edited, and shows a
    // dimmed ghost of the weapon when empty (as the game does). Checked per weapon set -
    // the pairs are independent, so a two-hander in one doesn't block another's off-hand.
    function isTwoHanded(item?: ItemPlan): boolean {
        const ref = item?.base
            ? map[refKey(item.base.type, item.base.id)]
            : undefined;

        return ref?.twoHanded ?? false;
    }

    const mainWeapon = slots[weapon1Slot.key];
    const offhandBlocked = isTwoHanded(mainWeapon);
    // Off-hand slot keys a two-hander in their own set blocks.
    const blockedOffhands = new Set(
        Object.values(WEAPON_SET_SLOTS)
            .filter(([weapon]) => isTwoHanded(slots[weapon.key]))
            .map(([, offhand]) => offhand.key),
    );

    /** One paper-doll cell: its item, editor and priority controls. */
    function renderSlot(slot: SlotDef): React.ReactNode {
        const item = slots[slot.key];
        const blocked = slot.key === weapon2Slot.key && offhandBlocked;
        const ghostItem =
            blocked && mainWeapon && (!item || isEmptyItem(item))
                ? toDisplayItem(slot, mainWeapon, map, mods)
                : null;

        return (
            <div
                key={slot.key}
                // Charms sit inside the shared flex wrapper below; every other slot
                // is placed directly on the grid.
                style={
                    slot.trinket
                        ? undefined
                        : { gridColumn: slot.column, gridRow: slot.row }
                }
                className="relative"
            >
                {(slot.key === weapon1Slot.key ||
                    slot.key === weapon2Slot.key) && (
                    <WeaponSetToggle
                        sets={sets}
                        active={activeSet}
                        onChange={selectSetAndCloseEditor}
                    />
                )}

                <SlotTile
                    slot={slot.label}
                    item={
                        item && !blocked
                            ? toDisplayItem(slot, item, map, mods)
                            : null
                    }
                    ghostItem={ghostItem}
                    flask={slot.flask}
                    trinket={slot.trinket}
                    trinketSize="3.5rem"
                    align={slot.align}
                    highlighted={hoveredSlot === slot.key}
                    overlay={
                        item && !isEmptyItem(item) && !blocked ? (
                            <PrioritySelector
                                editable={editable}
                                rarity={item.rarity}
                                priority={item.priority}
                                slots={slots}
                                slotKey={slot.key}
                                onSet={(priority) =>
                                    setItem(slot.key, { ...item, priority })
                                }
                            />
                        ) : undefined
                    }
                    onEdit={
                        editable && !blocked
                            ? () => {
                                  // Drop the hover/focus tooltip so it never shows
                                  // above the open modal.
                                  dismissPinnedTooltip();
                                  setOpenSlot((open) =>
                                      open === slot.key ? null : slot.key,
                                  );
                              }
                            : undefined
                    }
                    onClear={
                        editable && item && !blocked
                            ? () => clearSlot(slot.key)
                            : undefined
                    }
                />

                {editable && !blocked && openSlot === slot.key && (
                    <SlotEditor
                        slot={slot}
                        item={item ?? emptyItem()}
                        onChange={(next) => setItem(slot.key, next)}
                        onClear={() => clearSlot(slot.key)}
                        onClose={() => {
                            if (item && isEmptyItem(item)) {
                                clearSlot(slot.key);
                            }

                            setOpenSlot(null);
                        }}
                    />
                )}
            </div>
        );
    }

    // Only slots with a priority set, in that order, for the strip under the doll - an
    // item with no priority has no place in it. Every weapon pair counts, even those
    // not currently shown on the doll: the strip is a gearing shopping list, not a view
    // of the visible tiles. A two-hander's blocked off-hand is excluded from its own pair.
    const orderedItems = ALL_EQUIPMENT_SLOTS.map((slot) => ({
        slot,
        item: slots[slot.key],
    }))
        .filter(
            (entry): entry is { slot: SlotDef; item: ItemPlan } =>
                !!entry.item &&
                !!entry.item.base &&
                entry.item.priority !== null &&
                !isEmptyItem(entry.item) &&
                !blockedOffhands.has(entry.slot.key),
        )
        .sort((a, b) => (a.item.priority ?? 0) - (b.item.priority ?? 0));

    // The doll's fixed 15-cell layout with the active weapon pair substituted in - every
    // other pair occupies the exact same two grid cells, never rendered alongside it.
    const dollSlots = EQUIPMENT_SLOTS.map((slot) => {
        if (slot.key === 'weapon1') {
            return weapon1Slot;
        }

        if (slot.key === 'weapon2') {
            return weapon2Slot;
        }

        return slot;
    });

    // The third ring shows once the tree grants it, or while it still holds a ring
    // (a tree change never hides gear the author already planned).
    if (thirdRing || slots[THIRD_RING_SLOT.key] !== undefined) {
        dollSlots.push(THIRD_RING_SLOT);
    }

    return (
        <div className="flex flex-col items-center gap-4">
            {/* The doll is a rigid 10-column grid, wider than a phone - scale it down to
                fit rather than overflow. Its geometry is untouched. z-10 lifts the whole
                doll (ScaleToFit's transform traps the tooltip's own z-index in a stacking
                context) above the later priority strip, so a hovered item's tooltip is
                never painted under the strip's miniatures. mt-5 clears room above row 1
                for the weapon-set toggles, which sit just above their own tile. */}
            <ScaleToFit className="z-10 mt-5">
                <div
                    className="grid w-fit gap-1.5 sm:gap-3"
                    style={{
                        gridTemplateColumns: 'repeat(10, 3.5rem)',
                        gridAutoRows: '3.5rem',
                    }}
                >
                    {dollSlots.filter((slot) => !slot.trinket).map(renderSlot)}

                    {/* Charms: three squares centred on the bottom row, between the flasks. */}
                    <div
                        className="flex items-center justify-center gap-1.5 sm:gap-3"
                        style={{
                            gridColumn: '4 / span 4',
                            gridRow: '7 / span 2',
                        }}
                    >
                        {dollSlots
                            .filter((slot) => slot.trinket)
                            .map(renderSlot)}
                    </div>
                </div>
            </ScaleToFit>

            {orderedItems.length > 0 && (
                <PriorityStrip
                    items={orderedItems}
                    map={map}
                    onHover={setHoveredSlot}
                />
            )}
        </div>
    );
}
