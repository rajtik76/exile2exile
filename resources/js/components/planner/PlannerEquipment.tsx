import { wornEquipment } from '@poe2-toolkit/paperdoll-core';
import type { Equipment, OffHandRule } from '@poe2-toolkit/paperdoll-core';
import { PaperdollView } from '@poe2-toolkit/paperdoll-react';
import type {
    PaperdollSelection,
    PaperdollTarget,
    TattooPanelProps,
} from '@poe2-toolkit/paperdoll-react';
import { buildScene, shownSlots } from '@poe2-toolkit/paperdoll-scene';
import type {
    PaperdollScene,
    PaperdollSceneData,
    SceneOptions,
    SceneSlot,
} from '@poe2-toolkit/paperdoll-scene';
import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type { Tooltip } from '@poe2-toolkit/tooltip-core';
import { useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';
import { dismissPinnedTooltip } from '@/components/build/ItemDisplay';
import { PartBoundary } from '@/components/ErrorBoundary';
import { useCharacterLevel } from '@/components/planner/CharacterLevelContext';
import BodyRuneEditor from '@/components/planner/equipment/BodyRuneEditor';
import {
    emptyItem,
    isEmptyItem,
    resolveRunes,
    toDisplayItem,
} from '@/components/planner/equipment/displayItem';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import GearingOrder from '@/components/planner/equipment/GearingOrder';
import { GearingOrderHost } from '@/components/planner/equipment/GearingOrderHost';
import PrioritySelector from '@/components/planner/equipment/PrioritySelector';
import SlotEditor from '@/components/planner/equipment/SlotEditor';
import { SLOT_CORNER_TOP } from '@/components/planner/equipment/style';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import { toolkitTooltip } from '@/components/planner/ReferenceTooltip';
import UndrawnItems from '@/components/planner/UndrawnItems';
import Button from '@/components/ui/button';
import { useWidth } from '@/hooks/use-width';
import { useBrokenReport, withoutBroken } from '@/lib/brokenParts';
import { useGemTooltip } from '@/lib/gemTooltip';
import { wearerOf, withQualityType, withRawValues } from '@/lib/itemTooltip';
import {
    dollAugments,
    dollBase,
    equipmentData,
    jewelItem,
    PLANNER_SLOT,
    plannerEquipment,
    SCENE_SLOT,
} from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import {
    tooltipArtUrl,
    useBones,
    useQualityTypes,
    useModLadders,
    usePaperdollLayout,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';
import { useWeaponSet } from '@/lib/weaponSets';
import type { ShownWeaponSet } from '@/lib/weaponSets';
import { ALL_EQUIPMENT_SLOTS, THIRD_RING_SLOT } from '@/types/planner';
import type { ItemPlan, RuneRef } from '@/types/planner';

/** The doll's width, in CSS pixels, until its container is measured. */
const UNMEASURED_DOLL_WIDTH = 640;

/** Each planner slot by its key. */
const SLOT_BY_KEY: Readonly<Record<string, SlotDef>> = Object.fromEntries(
    ALL_EQUIPMENT_SLOTS.map((slot) => [slot.key, slot]),
);

/** Why a planned item is not drawn on the doll, as the author reads it. */
const HIDDEN_REASON: Record<string, string> = {
    blocked: 'the main hand holds a two-handed weapon',
    mainHand: "it does not go beside the main hand's weapon",
    locked: 'nothing equipped or allocated opens this charm slot',
    slot: 'this slot does not take it',
    unknown: 'its base is not known yet',
    'not-unlocked': 'the passive tree does not give this slot',
    'no-slot': 'the doll has no such slot',
    broken: 'it could not be drawn, and the error has been sent to me',
};

const NO_RULES: readonly OffHandRule[] = [];
const LIMB_SLOTS = ['arm1', 'arm2', 'leg1', 'leg2'].map(
    (key) => SCENE_SLOT[key],
);
const NO_RUNES: readonly (RuneRef | null)[] = [];

/** The doll with the slots' items on it; no scene until its layout has loaded. */
interface DrawnDoll {
    slots: Record<string, ItemPlan>;
    equipment: Equipment;
    scene: PaperdollScene | null;
    /** What the scene was built of. */
    data: PaperdollSceneData | null;
    /** Off-hand slot keys a two-hander in their own set blocks, by the doll's rules. */
    blockedOffhands: ReadonlySet<string | undefined>;
}

/** Whether Alt has been pressed on the page yet; it stays true once it has. */
function useAltPressed(): boolean {
    const [pressed, setPressed] = useState(false);

    useEffect(() => {
        if (pressed) {
            return;
        }

        const onKey = (event: KeyboardEvent): void => {
            if (event.key === 'Alt') {
                setPressed(true);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [pressed]);

    return pressed;
}

/**
 * The items paper doll: the game's equipment panel (`@poe2-toolkit/paperdoll-react`) with
 * the phase's items in their slots, each a full PoB-style item - a rarity, a GGPK
 * base/unique, real GGPK affixes rolled to a value and rune sockets - edited in a modal.
 * Only the base/unique ref, rune refs and mod ids are stored; icons, wording and ranges
 * all resolve live.
 */
export default function PlannerEquipment({
    slots,
    editable,
    onChange,
    thirdWeaponSet = false,
    weaponSet,
    bodyRunes = NO_RUNES,
    onBodyRunes,
    tattoos = false,
    thirdRing = false,
    charmSlots = 0,
    offHandRules = NO_RULES,
}: {
    slots: Record<string, ItemPlan>;
    editable: boolean;
    onChange?: (slots: Record<string, ItemPlan>) => void;
    /** Whether the phase's tree grants a third weapon set (Manifold Master), as PoB offers it. */
    thirdWeaponSet?: boolean;
    /** The weapon set shown, where something else shows it too; else the doll has its own. */
    weaponSet?: ShownWeaponSet;
    /** The runes on the character's body, which are in no item. */
    bodyRunes?: readonly (RuneRef | null)[];
    onBodyRunes?: (runes: (RuneRef | null)[]) => void;
    /** Whether the phase's tree gives the sockets for them (Runic Meridians). */
    tattoos?: boolean;
    /** Whether the phase's tree grants a third ring slot (Unfurled Finger), as PoB offers it. */
    thirdRing?: boolean;
    /** The charm slots the phase's tree adds; the belt's and the other items' are read off them. */
    charmSlots?: number;
    /** The phase's passives that let an off hand beside a two-handed weapon (Giant's Blood). */
    offHandRules?: readonly OffHandRule[];
}) {
    const { map } = useReferences();
    const { map: mods } = useMods();
    const characterLevel = useCharacterLevel();
    const { data: layout, failed: layoutFailed } = usePaperdollLayout();
    // The tooltips' data loads the first time the pointer or the focus reaches the doll:
    // a page whose doll is never touched does not download it up front.
    const [engaged, setEngaged] = useState(false);
    const tooltipData = useTooltipData(engaged);
    const descriptions = useStatDescriptions(engaged);
    // The tier ladders and the bones load the first time Alt is held: the advanced view's tiers.
    const altPressed = useAltPressed();
    const modLadders = useModLadders(altPressed);
    const bones = useBones(altPressed);
    const qualityTypes = useQualityTypes(engaged);
    const gemTooltip = useGemTooltip(tooltipData);
    const [containerRef, containerWidth] = useWidth();
    const [openSlot, setOpenSlot] = useState<string | null>(null);
    const [editsBodyRunes, setEditsBodyRunes] = useState(false);
    const closeBodyRunes = useCallback(() => setEditsBodyRunes(false), []);
    // The slot whose row of the gearing order is hovered - its doll slot lights up.
    const [hoveredSlot, setHoveredSlot] = useState<string | null>(null);
    const orderHost = useContext(GearingOrderHost);
    // Which weapon set the doll shows right now; every set is stored under its own
    // slot keys (weapon1swap, weapon1set3, ...).
    const ownWeaponSet = useWeaponSet(slots, thirdWeaponSet);
    const {
        sets,
        active: activeSet,
        select: selectSet,
    } = weaponSet ?? ownWeaponSet;
    const showThirdRing = thirdRing || slots[THIRD_RING_SLOT.key] !== undefined;

    const setCount = sets.length === 3 ? 3 : 2;

    // The doll is drawn whole: an item that breaks it is left out, the others stay.
    const { drawn, broken } = useMemo(
        () =>
            withoutBroken(Object.keys(slots), (leftOut): DrawnDoll => {
                const kept = Object.fromEntries(
                    Object.entries(slots).filter(([key]) => !leftOut.has(key)),
                );

                if (!layout) {
                    return {
                        slots: kept,
                        equipment: {},
                        scene: null,
                        data: null,
                        blockedOffhands: new Set(),
                    };
                }

                const read = equipmentData(Object.values(kept), map, mods);
                const data: PaperdollSceneData = {
                    layout,
                    ...read,
                    augments: dollAugments(read.augments, bodyRunes, map),
                };
                const equipment = plannerEquipment(
                    kept,
                    map,
                    mods,
                    descriptions,
                );
                const options: SceneOptions = {
                    weaponSets: setCount,
                    thirdRing: showThirdRing,
                    charmSlots,
                    offHandRules,
                    tattoos,
                    tattooedRunes: bodyRunes.map((rune) =>
                        rune
                            ? (map[refKey('rune', rune.id)]?.name ?? rune.id)
                            : null,
                    ),
                };
                // A charm in a slot nothing opens shows there, locked, rather than nowhere.
                // Nothing opens a limb's: the game shows it with a limb in it, an editor
                // empty too, to put one in.
                options.slots = [
                    ...new Set([
                        ...shownSlots(data, equipment, options),
                        ...Object.keys(equipment).filter((id) =>
                            id.startsWith('Charm'),
                        ),
                        ...(editable ? LIMB_SLOTS : []),
                    ]),
                ];

                return {
                    slots: kept,
                    equipment,
                    scene: buildScene(data, equipment, activeSet, options),
                    data,
                    blockedOffhands: new Set(
                        wornEquipment(data, equipment, options)
                            .slots.filter((slot) => slot.blocked)
                            .map((slot) => PLANNER_SLOT[slot.id]),
                    ),
                };
            }),
        [
            slots,
            layout,
            map,
            mods,
            descriptions,
            setCount,
            showThirdRing,
            charmSlots,
            offHandRules,
            tattoos,
            bodyRunes,
            activeSet,
            editable,
        ],
    );
    const { equipment, scene, blockedOffhands } = drawn;

    useBrokenReport('item in slot', broken);

    function setItem(slotKey: string, item: ItemPlan): void {
        onChange?.({ ...slots, [slotKey]: item });
    }

    function clearSlot(slotKey: string): void {
        const next = { ...slots };
        delete next[slotKey];
        onChange?.(next);
        setOpenSlot(null);
    }

    function slotArt(key: string): string | undefined {
        const art = layout?.slots.find(
            ({ id }) => id === SCENE_SLOT[key],
        )?.itemArt;

        return art && tooltipArtUrl(art.image4k);
    }

    function select(target: PaperdollSelection): void {
        const key = PLANNER_SLOT[target.slot];

        if (!key || blockedOffhands.has(key)) {
            return;
        }

        // Drop the hover/focus tooltip so it never shows above the open modal.
        dismissPinnedTooltip();
        setOpenSlot((open) => (open === key ? null : key));
    }

    function tooltip(
        target: PaperdollTarget,
        { alt }: { alt: boolean; held: boolean },
    ): Tooltip | null {
        const key = PLANNER_SLOT[target.slot];
        const item = key ? slots[key] : undefined;

        if (!tooltipData || !descriptions || !item || !key) {
            return null;
        }

        try {
            if (target.kind === 'augment') {
                const socket = item.sockets[target.index];
                const reference = socket
                    ? map[refKey('rune', socket.id)]
                    : undefined;
                const base = dollBase(
                    item.base
                        ? map[refKey(item.base.type, item.base.id)]
                        : undefined,
                    null,
                );

                return toolkitTooltip(
                    reference,
                    tooltipData,
                    resolveRunes(socket ? [socket] : [], map, base)[0]
                        ?.socketed ?? true,
                );
            }

            // A jewel in a jewel socket: its own tooltip, beside its item's.
            const jewel =
                target.kind === 'jewel'
                    ? (item.jewels?.[target.index] ?? null)
                    : null;

            if (target.kind === 'jewel' && !jewel) {
                return null;
            }

            const source = toDisplayItem(
                SLOT_BY_KEY[key],
                jewel ? jewelItem(jewel) : item,
                map,
                mods,
            );

            return buildTooltip(
                {
                    kind: 'item',
                    ...withRawValues(
                        withQualityType(source.tooltip, qualityTypes),
                        descriptions,
                    ),
                    descriptions,
                    ...wearerOf(source.tooltip, characterLevel),
                    // Alt shows the game's advanced view, each mod apart with its range
                    // and tier; a tooltip pinned by its pin is held but not advanced.
                    advanced: alt,
                    modLadders: modLadders ?? undefined,
                    bones: bones ?? undefined,
                },
                tooltipData,
            );
        } catch (error) {
            console.error(error);

            return null;
        }
    }

    const bodyRuneTooltips: TattooPanelProps['tooltips'] = tooltipData
        ? {
              data: tooltipData,
              artUrl: tooltipArtUrl,
              tooltip: ({ slots }, index) => {
                  const rune = bodyRunes[index];

                  return rune
                      ? toolkitTooltip(
                            map[refKey('rune', rune.id)],
                            tooltipData,
                            { slots },
                        )
                      : null;
              },
              className: 'game-tooltip',
          }
        : undefined;

    function overlay(slot: SceneSlot): React.ReactNode {
        const key = PLANNER_SLOT[slot.id];
        const item = key ? drawn.slots[key] : undefined;

        if (!key || !item || isEmptyItem(item) || slot.item === null) {
            return null;
        }

        return (
            <div className="pointer-events-auto">
                <PrioritySelector
                    editable={editable}
                    rarity={item.rarity}
                    priority={item.priority}
                    slots={slots}
                    slotKey={key}
                    onSet={(priority) => setItem(key, { ...item, priority })}
                />

                {editable && (
                    <button
                        type="button"
                        title="Clear slot"
                        onClick={(event) => {
                            event.stopPropagation();
                            clearSlot(key);
                        }}
                        // Shown while the pointer is on the item (or the button has the focus),
                        // always where there is no pointer to hover with (planner-clear-slot, app.css).
                        className={`planner-clear-slot absolute ${SLOT_CORNER_TOP} z-[61] flex size-5 items-center justify-center rounded-[2px] bg-ink text-blood-lit shadow-[inset_0_0_0_1px_var(--color-blood),0_1px_4px_rgba(0,0,0,0.6)] transition hover:bg-blood hover:text-white`}
                    >
                        <svg
                            aria-hidden
                            viewBox="0 0 16 16"
                            fill="none"
                            stroke="currentColor"
                            strokeWidth="1.8"
                            strokeLinecap="round"
                            className="size-2.5"
                        >
                            <path d="M4 4 L12 12 M12 4 L4 12" />
                        </svg>
                    </button>
                )}
            </div>
        );
    }

    // Only slots with a priority set, in that order, for the gearing order. Every
    // weapon set counts, even those not shown: it is a gearing shopping list, not
    // a view of the doll. A two-hander's blocked off-hand is left out of its own set.
    const orderedItems = ALL_EQUIPMENT_SLOTS.map((slot) => ({
        slot,
        item: drawn.slots[slot.key],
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

    // The planned items the doll does not draw, and why: an author never loses one
    // silently. An item whose base is not known (a unique not synced yet) is no item the
    // doll can place.
    const hidden = scene
        ? [
              ...[...broken.keys()].map((key) => ({ key, reason: 'broken' })),
              ...Object.keys(drawn.slots).flatMap((key) =>
                  SCENE_SLOT[key] && !(SCENE_SLOT[key] in equipment)
                      ? [{ key, reason: 'unknown' }]
                      : [],
              ),
              ...scene.slots.flatMap((slot) =>
                  slot.problem !== null && PLANNER_SLOT[slot.id]
                      ? [
                            {
                                key: PLANNER_SLOT[slot.id],
                                // Blocked by no two-hander: an off-hand the main hand's
                                // weapon does not take (a quiver without a bow).
                                reason:
                                    slot.problem === 'blocked' && !slot.blocked
                                        ? 'mainHand'
                                        : slot.problem,
                            },
                        ]
                      : [],
              ),
              ...scene.unshown.flatMap((entry) =>
                  PLANNER_SLOT[entry.slot]
                      ? [
                            {
                                key: PLANNER_SLOT[entry.slot],
                                reason: entry.reason,
                            },
                        ]
                      : [],
              ),
          ].filter(({ key }) => broken.has(key) || !isEmptyItem(slots[key]))
        : [];
    // One line per slot label and reason: three charms read as one.
    const hiddenLines = [
        ...new Set(
            hidden.map(
                ({ key, reason }) =>
                    `${SLOT_BY_KEY[key]?.label ?? key} is not shown: ${HIDDEN_REASON[reason] ?? reason}.`,
            ),
        ),
    ];

    // The doll fills the panel's width, as the notes below it do.
    const width = containerWidth || UNMEASURED_DOLL_WIDTH;
    const openDef = openSlot ? SLOT_BY_KEY[openSlot] : undefined;
    const hoveredId = hoveredSlot ? SCENE_SLOT[hoveredSlot] : undefined;

    const order = orderedItems.length > 0 && orderHost !== null && (
        <PartBoundary part="gearing order" resetKey={slots}>
            <GearingOrder
                items={orderedItems}
                map={map}
                onHover={setHoveredSlot}
            />
        </PartBoundary>
    );

    return (
        <div className="flex flex-col items-center gap-4">
            <div
                ref={containerRef}
                className="flex w-full justify-center"
                onPointerEnter={() => setEngaged(true)}
                onFocusCapture={() => setEngaged(true)}
            >
                {scene ? (
                    <PaperdollView
                        scene={scene}
                        artUrl={tooltipArtUrl}
                        width={width}
                        hiRes={
                            width * window.devicePixelRatio > scene.view.width
                        }
                        onWeaponSet={selectSet}
                        tooltips={
                            tooltipData
                                ? {
                                      data: tooltipData,
                                      artUrl: tooltipArtUrl,
                                      tooltip,
                                      className: 'game-tooltip',
                                      gemTooltip,
                                  }
                                : undefined
                        }
                        onSelect={editable ? select : undefined}
                        tattoos={{ tooltips: bodyRuneTooltips }}
                        onTattoos={
                            onBodyRunes
                                ? () => {
                                      dismissPinnedTooltip();
                                      setEditsBodyRunes(true);
                                  }
                                : undefined
                        }
                        slotOverlay={overlay}
                        highlighted={hoveredId ? [hoveredId] : []}
                    />
                ) : layoutFailed ? (
                    <p
                        role="alert"
                        className="pl-text-sm flex aspect-[980/734] w-full items-center justify-center bg-[var(--pl-panel-2)] px-6 text-center text-mist"
                    >
                        The equipment panel could not load. Reload the page to
                        try again.
                    </p>
                ) : (
                    <div
                        aria-busy
                        className="aspect-[980/734] w-full animate-pulse bg-[var(--pl-panel-2)]"
                    />
                )}
            </div>

            {hiddenLines.length > 0 && (
                <ul className="pl-text-sm text-mist">
                    {hiddenLines.map((line) => (
                        <li key={line}>{line}</li>
                    ))}
                </ul>
            )}

            <UndrawnItems
                slots={slots}
                bodyRunes={tattoos ? undefined : bodyRunes}
                map={map}
                onRemove={editable ? clearSlot : undefined}
            />

            {onBodyRunes && editsBodyRunes && drawn.data && scene?.tattoos && (
                <BodyRuneEditor
                    data={drawn.data}
                    tattoos={scene.tattoos}
                    runes={bodyRunes}
                    tooltips={bodyRuneTooltips}
                    onChange={onBodyRunes}
                    onClose={closeBodyRunes}
                />
            )}

            {editable && openSlot && openDef && (
                <PartBoundary
                    part="item editor"
                    resetKey={openSlot}
                    className="w-full"
                    action={
                        <Button
                            size="sm"
                            variant="danger"
                            onClick={() => clearSlot(openSlot)}
                        >
                            Clear the slot
                        </Button>
                    }
                >
                    <SlotEditor
                        slot={openDef}
                        slotArt={slotArt(openDef.key)}
                        item={slots[openSlot] ?? emptyItem()}
                        onChange={(next) => setItem(openSlot, next)}
                        onClear={() => clearSlot(openSlot)}
                        onClose={() => {
                            const item = slots[openSlot];

                            if (item && isEmptyItem(item)) {
                                clearSlot(openSlot);
                            }

                            setOpenSlot(null);
                        }}
                    />
                </PartBoundary>
            )}

            {order && (orderHost ? createPortal(order, orderHost) : order)}
        </div>
    );
}
