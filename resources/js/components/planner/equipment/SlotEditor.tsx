import { TooltipText } from '@poe2-toolkit/tooltip-react';
import { Fragment, useState } from 'react';
import { SocketCluster } from '@/components/build/ItemDisplay';
import AddButton from '@/components/planner/AddButton';
import {
    resolveRunes,
    toDisplayItem,
} from '@/components/planner/equipment/displayItem';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import EditorSection from '@/components/planner/equipment/EditorSection';
import EnchantPicker from '@/components/planner/equipment/EnchantPicker';
import FlagToggle from '@/components/planner/equipment/FlagToggle';
import GameItemPaste from '@/components/planner/equipment/GameItemPaste';
import {
    clampedProp,
    countModTypes,
    familiesInUse as computeFamiliesInUse,
    fullTypesInUse as computeFullTypes,
    normalizeItem,
    PROP_FIELDS,
    itemAsJewel,
    jewelAsItem,
    withBasePicked,
    withJewel,
    withModMark,
    withModReplaced,
    withPicks,
    withUniqueModValues,
    withWornAs,
} from '@/components/planner/equipment/itemEdits';
import ModRow from '@/components/planner/equipment/ModRow';
import Socket from '@/components/planner/equipment/Socket';
import {
    EDITOR_ROW,
    MOD_TYPE_STYLE,
} from '@/components/planner/equipment/style';
import TextStatRow from '@/components/planner/equipment/TextStatRow';
import UniqueChoicePicker from '@/components/planner/equipment/UniqueChoicePicker';
import UniqueModRow from '@/components/planner/equipment/UniqueModRow';
import ModPicker from '@/components/planner/ModPicker';
import type { ModPickerItem } from '@/components/planner/ModPicker';
import { useMods } from '@/components/planner/ModsContext';
import ReferencePicker from '@/components/planner/ReferencePicker';
import { useReferences } from '@/components/planner/ReferencesContext';
import { Modal } from '@/components/planner/ui/Overlay';
import { LABEL_CLASS } from '@/components/planner/ui/Text';
import Button from '@/components/ui/button';
import {
    INPUT_CLASS,
    NumberField,
    SelectInput,
    TextInput,
} from '@/components/ui/field';
import type { EnchantOption } from '@/lib/enchantOptions';
import { itemProblems, problemMessages } from '@/lib/itemAssembly';
import { AFFIX_RARITIES, deriveRarity, itemRarity } from '@/lib/itemRarity';
import { itemErrors } from '@/lib/itemRules';
import {
    baseRow,
    itemEnchants,
    skillLines as itemSkillLines,
    weaponLines as itemWeaponLines,
} from '@/lib/itemTooltip';
import { dollBase, itemEnchantLimits, itemLimits } from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import {
    tooltipArtUrl,
    useBones,
    useQualityTypes,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';
import { enchantRows, transformedBases, uniqueRows } from '@/lib/uniqueItems';
import {
    JEWEL_SLOT,
    MAX_ITEM_LEVEL,
    MAX_ITEM_NAME_LENGTH,
    RARITY_COLOR,
} from '@/types/planner';
import type {
    ItemMod,
    ItemPlan,
    ItemProps,
    RuneRef,
    UniqueModValue,
} from '@/types/planner';

const NUMBER_INPUT = INPUT_CLASS;

const SECTION_LABEL = `${LABEL_CLASS} mb-1.5`;

/** The game's own Corrupted red - matches the tooltip's footer line. */
const CORRUPTED_COLOR = '#d20000';

/** The game's Sanctified colour - the tooltip's line, drawn in the fractured colour. */
const SANCTIFIED_COLOR = '#a29162';

/** The game's "augmented" blue - a stat line a modifier (or quality) has changed. */
const AUGMENTED_COLOR = '#8888ff';

/** The game's Mirrored line, in its magic blue. */
const MIRRORED_COLOR = '#8888ff';

/** The game's foil name colour. */
const FOIL_COLOR = '#82ad6a';

/** One list for every item without enchantments, so the picker does not search anew each render. */
const NO_ENCHANTS: UniqueModValue[] = [];

/** The quality Catalysts bring an item to by ordinary means. */
const CATALYST_QUALITY = 20;

export default function SlotEditor({
    slot,
    item,
    extraErrors = [],
    onChange,
    onClear,
    onAbandon = onClear,
    onClose,
}: {
    slot: SlotDef;
    item: ItemPlan;
    /** What is wrong with the item where it goes, beside its own errors. */
    extraErrors?: string[];
    onChange: (item: ItemPlan) => void;
    onClear: () => void;
    /** Closed on a pick begun in an empty slot and left with an invalid value; clears the slot without it. */
    onAbandon?: () => void;
    onClose: () => void;
}) {
    const { map, addReference } = useReferences();
    const [pickerOpen, setPickerOpen] = useState(!item.base);
    const [modPickerOpen, setModPickerOpen] = useState(false);
    const [enchantPickerOpen, setEnchantPickerOpen] = useState(false);
    const [socketPicker, setSocketPicker] = useState<number | null>(null);
    const [jewelEditor, setJewelEditor] = useState<number | null>(null);
    // Every unique-mod input currently holding a typed-but-uncommitted invalid value,
    // keyed by `${mod id}#${rollIndex}` - reported live by UniqueModRow. While any
    // exist, Done and every other mutating control (sockets, Corrupted, the base
    // picker's Change) lock; only Clear slot and closing (✕/Esc/backdrop) still work.
    const [invalidUniqueMods, setInvalidUniqueMods] = useState<Set<string>>(
        new Set(),
    );
    const hasInvalidInput = invalidUniqueMods.size > 0;

    function reportUniqueModValidity(id: string, invalid: boolean): void {
        setInvalidUniqueMods((current) => {
            const already = current.has(id);

            if (invalid === already) {
                return current;
            }

            const next = new Set(current);

            if (invalid) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    }

    // Captured once, at mount - whether this editor opened on an empty slot (a fresh
    // pick, not yet finished) or an already-configured item. Drives what closing while
    // an invalid value is pending does: clear the half-finished pick, or just leave.
    const [openedEmpty] = useState(item.base === null);

    // Captured once too: whether the viewport is at least `sm`. Secondary sections
    // (Properties, Implicit, Rune sockets) default collapsed on a phone, where the
    // full form is one long scroll; the modifiers stay open everywhere.
    const [wide] = useState(
        () =>
            typeof window !== 'undefined' &&
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(min-width: 640px)').matches,
    );

    const reference = item.base
        ? map[refKey(item.base.type, item.base.id)]
        : undefined;
    const { map: mods } = useMods();
    const descriptions = useStatDescriptions();
    const bones = useBones();
    const qualityTypes = useQualityTypes();
    // Its sockets, quality, rarities and affixes by item-core; its slot's while its base
    // is unknown.
    const limits = itemLimits(slot.key, item, map, mods, descriptions);
    // The author picks the rarity, never below what the mods need by what a magic item of
    // its base takes (a Dusk Amulet 2 prefixes and no suffix; a unique base is Unique);
    // commit() raises the stored item.rarity as mods are added.
    const rarity = itemRarity(
        item.base,
        item.stats,
        item.rarity,
        limits.magicAffixes,
    );
    const neededRarity = deriveRarity(
        item.base,
        item.stats,
        limits.magicAffixes,
    );
    const rarityColor = RARITY_COLOR[rarity];
    const isUnique = item.base?.type === 'unique';
    const maxSockets = limits.sockets;
    // Its jewel sockets: a unique's own (Tabula Rasa's six), a Bejewelled base's, those an
    // augment makes.
    const jewelSockets = limits.jewels;
    // Jewels past its sockets (a plan from before its base changed) are listed to take out.
    const jewelRows = Math.max(jewelSockets, item.jewels?.length ?? 0);
    const maxQuality = limits.quality;
    // False only where the data says so (item-extractor's `canBeCorrupted`).
    const canBeCorrupted = reference?.item?.canBeCorrupted !== false;
    const runes = resolveRunes(item.sockets, map, dollBase(reference, null));

    // Author modifiers apply to any non-unique base (a unique carries its own), as many
    // as its highest rarity takes (item-core's `affixLimits`: a Dusk Amulet 4 prefixes
    // and 2 suffixes, a flask or a charm 1 + 1).
    const showMods = !!item.base && !isUnique;
    const affixCaps = limits.affixes;
    const modCounts = countModTypes(item.stats);

    // The implicits of the row of its base's name it is, the base's own without one.
    const rowImplicits = baseRow(
        reference,
        item.baseVariant ?? null,
    )?.implicits;
    const implicits =
        item.baseVariant && rowImplicits
            ? rowImplicits.flatMap(
                  (id) => reference?.implicitMods?.[id]?.stats ?? [],
              )
            : (reference?.implicits ?? []);
    // The rows of its base's name an item of its own can be (a Two-Stone Ring's pairs of
    // resistances, a Shrine Sceptre's Purities), each named by what it has of its own.
    const baseRows = (reference?.item?.baseVariants ?? [])
        .filter((row) => !row.uniqueOnly)
        .map((row) => {
            const own = [
                ...(row.implicits ?? []).flatMap(
                    (id) => reference?.implicitMods?.[id]?.stats ?? [],
                ),
                ...(
                    (row as { grantedSkills?: { name?: string }[] })
                        .grantedSkills ?? []
                ).flatMap((skill) =>
                    skill.name ? [`Grants Skill: ${skill.name}`] : [],
                ),
            ];

            return { id: row.id, label: own.join(', ') || row.id };
        });
    // A unique's own mods, its definition's at its options picked - rendered with
    // editable value inputs instead of the base's plain-text `implicits` above (which
    // stays as read-only GGPK data for a non-unique). See UniqueModRow.
    const enchants = enchantRows(item, map);
    // What a corruption goes by: a unique's is its base's.
    const rollBase =
        reference?.baseItems?.[reference.baseType ?? ''] ?? reference?.item;
    const enchantRoom = slot.basesOnly
        ? null
        : itemEnchantLimits(item, map, mods);
    const takesEnchants =
        enchantRoom !== null &&
        enchantRoom.instilled + enchantRoom.corruptions > 0;
    // The Catalysts the item's class takes: rings and amulets, none elsewhere.
    const catalysts = Object.entries(qualityTypes ?? {}).filter(([, type]) =>
        type.itemClasses.includes(reference?.item?.itemClass ?? ''),
    );
    const uniqueModRows = isUnique ? uniqueRows(item, reference) : [];
    // What a Martial Artist's gloves turn into.
    const wornBases = isUnique ? transformedBases(reference) : [];
    const displayed = toDisplayItem(slot, item, map, mods).tooltip;
    // A unique's "Grants Skill" lines, as its tooltip draws them.
    const tooltipData = useTooltipData(isUnique);
    const uniqueSkillLines = isUnique
        ? itemSkillLines(displayed, tooltipData)
        : [];

    // The weapon rows tooltip-core derives (base row + local mods, runes, quality);
    // empty for anything that isn't a weapon (or a Spirit-granting sceptre).
    const weaponLines = itemWeaponLines(displayed, descriptions);

    // Done stays disabled while the item is illegal (an already-committed error, e.g.
    // too many affixes) or a unique-mod field holds an uncommitted invalid value - the
    // author fixes it (or clears the slot) first, so a broken item never reaches the
    // form. The server re-validates the whole request on submit either way.
    const problems = itemProblems(
        item,
        map,
        mods,
        descriptions,
        bones,
        qualityTypes,
    );
    const errors = [
        ...extraErrors,
        ...itemErrors(
            item,
            limits,
            reference,
            problems
                ? problemMessages(problems, {
                      ...itemEnchants(item, map).mods,
                      ...reference?.uniqueMods,
                      ...mods,
                  })
                : null,
        ),
        // Mirrors PlanRequest::jewelErrors: no jewel past the item's jewel sockets.
        ...((item.jewels ?? []).some(
            (jewel, index) => jewel !== null && index >= jewelSockets,
        )
            ? [
                  jewelSockets === 0
                      ? 'This item has no jewel sockets.'
                      : `This item has ${jewelSockets} jewel sockets.`,
              ]
            : []),
    ];
    const doneDisabled = errors.length > 0 || hasInvalidInput;

    // Unlike Done, closing (✕ / Esc / clicking the backdrop) always works - Cancel
    // should never be blocked by validation, that's what makes it Cancel. A pending
    // invalid unique-mod value was never committed to `item` in the first place (see
    // UniqueModRow), so there is nothing to roll back on the data side; the one thing
    // this does is decide what "closing" now that the pick is incomplete: a freshly
    // opened, still-empty slot didn't have anything worth keeping half-finished, so it
    // clears instead of leaving a unique with no rolled values sitting in the slot.
    function requestClose(): void {
        if (hasInvalidInput && openedEmpty) {
            onAbandon();

            return;
        }

        onClose();
    }

    // Every mutation flows through commit so the stored rarity always matches the base
    // and mods, and mods stay grouped prefixes-first (suffixes below). See normalizeItem.
    function commit(next: ItemPlan): void {
        onChange(
            normalizeItem(
                next,
                itemLimits(slot.key, next, map, mods, descriptions)
                    .magicAffixes,
            ),
        );
    }

    function pickBase(picked: PlanReference): void {
        addReference(picked);
        commit(withBasePicked(item, picked));
        setPickerOpen(false);
    }

    function setName(value: string): void {
        commit({ ...item, name: value.slice(0, MAX_ITEM_NAME_LENGTH) });
    }

    function setCorrupted(value: boolean): void {
        commit({ ...item, corrupted: value });
    }

    function setCatalyst(key: string): void {
        commit({
            ...item,
            qualityType: key || null,
            props: {
                ...item.props,
                quality:
                    key && item.props.quality === 0
                        ? CATALYST_QUALITY
                        : item.props.quality,
            },
        });
    }

    // Whether the item with the enchantment on is one the game can have (assembleItem), as
    // far as it can be checked.
    function enchantFits({ enchant, references }: EnchantOption): boolean {
        const withEnchant = itemProblems(
            { ...item, enchants: [...(item.enchants ?? []), enchant] },
            {
                ...map,
                ...Object.fromEntries(
                    references.map((entry) => [
                        refKey(entry.type, entry.id),
                        entry,
                    ]),
                ),
            },
            mods,
            descriptions,
            bones,
            qualityTypes,
        );

        return !withEnchant?.some(
            ({ part, id }) => part === 'enchant' && id === enchant.id,
        );
    }

    function addEnchant({ enchant, references }: EnchantOption): void {
        references.forEach(addReference);
        setEnchants([...(item.enchants ?? []), enchant]);
    }

    function setEnchants(next: UniqueModValue[]): void {
        commit({ ...item, enchants: next });
    }

    function setItemLevel(value: number): void {
        // 0 (a cleared field) means unset - the tooltip line is hidden.
        commit({
            ...item,
            itemLevel: value === 0 ? null : Math.min(MAX_ITEM_LEVEL, value),
        });
    }

    function setProp(key: keyof ItemProps, value: number): void {
        commit({
            ...item,
            props: {
                ...item.props,
                [key]: clampedProp(key, value, maxQuality),
            },
        });
    }

    function setUniqueModValues(id: string, values: number[]): void {
        commit(withUniqueModValues(item, id, values));
    }

    function setPicks(picks: Record<string, string>): void {
        commit(withPicks(item, picks, reference));
    }

    function addModifier(mod: ItemMod): void {
        commit({ ...item, stats: [...item.stats, mod] });
        setModPickerOpen(false);
    }

    function replaceModifier(index: number, mod: ItemMod): void {
        commit(withModReplaced(item, index, mod));
    }

    // Mutual-exclusion families already on the item - two mods sharing one can't both be
    // on it, so the picker hides any family already present (skipping `exceptIndex`, the
    // row being changed).
    function familiesInUse(exceptIndex?: number): string[] {
        return computeFamiliesInUse(item.stats, exceptIndex);
    }

    // Generation types already at their cap (e.g. 3 prefixes) - the picker hides them so
    // an over-cap mod can't be added. `exceptIndex` is the row being changed, whose own
    // type is freed for the swap.
    function fullTypesInUse(exceptIndex?: number): Array<'prefix' | 'suffix'> {
        return computeFullTypes(item.stats, affixCaps, exceptIndex);
    }

    // What of the item the picker's affixes depend on: its rarity, its runes' tags,
    // whether it has a desecrated mod (`exceptIndex`, the row being changed, left out),
    // corruption and its level.
    function pickerItem(exceptIndex?: number): ModPickerItem {
        return {
            rarity,
            runes: item.sockets.flatMap((socket) =>
                socket ? [socket.id] : [],
            ),
            mods: item.stats.flatMap((stat, index) =>
                stat.modId && index !== exceptIndex ? [stat.modId] : [],
            ),
            desecrated: item.stats.some(
                (stat, index) => stat.desecrated && index !== exceptIndex,
            ),
            corrupted: item.corrupted,
            itemLevel: item.itemLevel,
        };
    }

    function setSocket(index: number, rune: RuneRef | null): void {
        commit({
            ...item,
            sockets: item.sockets.map((socket, position) =>
                position === index ? rune : socket,
            ),
        });
    }

    return (
        <Modal onClose={requestClose} fullScreenMobile>
            <div className="flex min-h-[inherit] flex-col">
                {/* On mobile (where the modal is a full-screen sheet and the form one
                    long scroll) the top and bottom bars stick, keeping the slot name
                    and the Done/Clear actions reachable without scroll-hunting. On
                    sm+ they scroll with the card as before. */}
                <div className="z-20 flex items-center gap-3 border-b border-pewter-900 bg-[var(--pl-panel)] px-4 py-3 max-sm:sticky max-sm:top-0">
                    {/* Below sm the full art column (a fixed 11rem wide) has nowhere to
                        go next to the form - it's hidden there (see the row below), so
                        its only trace on mobile is this header thumbnail instead. */}
                    {reference?.icon && (
                        <img
                            src={reference.icon}
                            alt=""
                            className="size-9 shrink-0 rounded-[var(--pl-radius)] border bg-[var(--pl-input-bg)] object-contain p-0.5 sm:hidden"
                            style={{ borderColor: `${rarityColor}aa` }}
                        />
                    )}
                    <h3 className="font-display text-[24px] leading-[1.15] text-[var(--pl-heading)] [word-spacing:-0.1em]">
                        {slot.label}
                    </h3>
                    <Button
                        icon
                        variant="ghost"
                        onClick={requestClose}
                        title="Close editor"
                        className="ml-auto"
                    >
                        ✕
                    </Button>
                </div>

                <div className="flex flex-col gap-4 p-4 sm:flex-row">
                    {/* Left: the item's art, which fills the column. Hidden below sm -
                        the fixed-width column has no room next to the form on a phone,
                        so a small thumbnail moves into the header above instead. */}
                    <div className="hidden w-44 shrink-0 flex-col gap-2 sm:flex">
                        <div
                            className="relative flex flex-1 items-center justify-center rounded-[var(--pl-radius)] border bg-[var(--pl-input-bg)] p-2"
                            style={{
                                borderColor: `${rarityColor}aa`,
                                // The item stands in a glow of its rarity.
                                backgroundImage: `radial-gradient(circle 9rem at center, ${rarityColor}40, transparent)`,
                                minHeight: '12rem',
                            }}
                        >
                            {reference?.icon ? (
                                <img
                                    src={reference.icon}
                                    alt=""
                                    className="max-h-full max-w-full object-contain"
                                />
                            ) : (
                                <span className="flex flex-col items-center gap-2 px-3 text-center">
                                    <span
                                        aria-hidden
                                        className="font-display text-6xl leading-none text-pewter-700"
                                    >
                                        ?
                                    </span>
                                    <span className="pl-text-xs text-[var(--pl-faint)]">
                                        Choose an item
                                    </span>
                                </span>
                            )}

                            {item.sockets.length > 0 && (
                                <SocketCluster
                                    runes={runes}
                                    emptySockets={
                                        item.sockets.filter(
                                            (socket) => socket === null,
                                        ).length
                                    }
                                    onRuneActiveChange={() => {}}
                                    padClassName="p-[10%]"
                                />
                            )}
                        </div>
                    </div>

                    {/* Right: item-tooltip-style layout - base picker, name, requirements,
                    implicits, mods, runes. */}
                    <div className="flex min-w-0 flex-1 flex-col gap-3">
                        {/* A native <fieldset disabled> locks every control it contains in
                        one place - no per-control `disabled` prop to remember to thread.
                        It stops at the unique-mods section below on purpose: those inputs
                        are exactly what the author needs to keep reaching to fix the value
                        that triggered the lock in the first place. `contents` keeps it out
                        of the flex layout entirely.

                        Note for tests: jsdom does not implement the fieldset-disables-
                        descendants cascade (only real browsers do), so this can't be
                        asserted through a descendant's own `.disabled` in a jsdom test -
                        assert `fieldset.disabled` itself instead. */}
                        <fieldset
                            disabled={hasInvalidInput}
                            className="contents"
                        >
                            <div className="relative">
                                {/* Like a mod row's own Change picker: the title row (once a
                            base is picked) stays put and toggles the picker above it,
                            instead of the picker replacing the row outright. */}
                                {(pickerOpen || !item.base) && (
                                    <ReferencePicker
                                        // "item" searches both craftable bases and uniques of
                                        // the slot's categories in one list (picking a unique
                                        // makes the item Unique; a base takes the rarity picked
                                        // below, raised as mods are added). Categories keep a life-flask
                                        // slot from ever listing a wand.
                                        lockType={
                                            slot.basesOnly ? 'base' : 'item'
                                        }
                                        categories={slot.categories}
                                        refusal={({ id }) =>
                                            slot.baseIds?.includes(id) === false
                                                ? 'Does not fit this socket'
                                                : null
                                        }
                                        placeholder={
                                            slot.basesOnly
                                                ? `Find a ${slot.label.toLowerCase()}…`
                                                : `Find a ${slot.label.toLowerCase()} (base or unique)…`
                                        }
                                        onPick={pickBase}
                                        onClose={() =>
                                            item.base && setPickerOpen(false)
                                        }
                                    />
                                )}

                                {item.base && (
                                    <div className="flex items-center gap-1.5">
                                        <span
                                            className="min-w-0 flex-1 truncate font-display text-[24px] leading-[1.2]"
                                            style={{ color: rarityColor }}
                                        >
                                            {reference?.name ?? item.base.id}
                                        </span>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setPickerOpen((open) => !open)
                                            }
                                        >
                                            Change
                                        </Button>
                                    </div>
                                )}
                            </div>

                            {!slot.basesOnly && !slot.noPaste && (
                                <GameItemPaste
                                    slotKey={slot.key}
                                    onPasted={(pasted) => {
                                        commit({
                                            ...pasted,
                                            priority: item.priority,
                                        });
                                        setPickerOpen(false);
                                    }}
                                />
                            )}

                            {/* A jewel in a jewel socket keeps its base, affixes and corruption alone. */}
                            {slot.basesOnly &&
                                item.base &&
                                (canBeCorrupted || item.corrupted) && (
                                    <div className="flex">
                                        <FlagToggle
                                            label="Corrupted"
                                            color={CORRUPTED_COLOR}
                                            active={item.corrupted}
                                            onToggle={setCorrupted}
                                        />
                                    </div>
                                )}
                            {!slot.basesOnly && (
                                <div className="flex flex-wrap items-end gap-x-3 gap-y-2 sm:flex-nowrap">
                                    <label className="min-w-0 flex-1">
                                        <p className={SECTION_LABEL}>Name</p>
                                        <TextInput
                                            value={item.name}
                                            onChange={(event) =>
                                                setName(event.target.value)
                                            }
                                            maxLength={MAX_ITEM_NAME_LENGTH}
                                            placeholder="Optional custom name…"
                                            className="w-full"
                                        />
                                    </label>
                                    <label className="w-20 shrink-0">
                                        <p
                                            className={SECTION_LABEL}
                                            title="Item Level"
                                        >
                                            Item lvl
                                        </p>
                                        <NumberField
                                            value={item.itemLevel ?? 0}
                                            onChange={setItemLevel}
                                            className={NUMBER_INPUT}
                                        />
                                    </label>
                                    <div className="flex shrink-0 flex-wrap gap-1 pb-1 max-sm:-ml-1.5 max-sm:w-full">
                                        {/* A stored flag the base cannot have stays shown, to turn off. */}
                                        {(canBeCorrupted || item.corrupted) && (
                                            <FlagToggle
                                                label="Corrupted"
                                                color={CORRUPTED_COLOR}
                                                active={item.corrupted}
                                                onToggle={setCorrupted}
                                            />
                                        )}
                                        {rarity === 'rare' && (
                                            <FlagToggle
                                                label="Sanctified"
                                                color={SANCTIFIED_COLOR}
                                                active={
                                                    item.sanctified ?? false
                                                }
                                                onToggle={(sanctified) =>
                                                    commit({
                                                        ...item,
                                                        sanctified,
                                                    })
                                                }
                                            />
                                        )}
                                        <FlagToggle
                                            label="Mirrored"
                                            color={MIRRORED_COLOR}
                                            active={item.mirrored ?? false}
                                            onToggle={(mirrored) =>
                                                commit({ ...item, mirrored })
                                            }
                                        />
                                        {isUnique && (
                                            <FlagToggle
                                                label="Foil"
                                                color={FOIL_COLOR}
                                                active={item.foil ?? false}
                                                onToggle={(foil) =>
                                                    commit({ ...item, foil })
                                                }
                                            />
                                        )}
                                    </div>
                                </div>
                            )}

                            {!isUnique && item.base && (
                                <div className="flex items-center gap-2">
                                    <p className={LABEL_CLASS}>Rarity</p>
                                    <div className="flex gap-1">
                                        {AFFIX_RARITIES.map((option) => {
                                            const below =
                                                AFFIX_RARITIES.indexOf(option) <
                                                AFFIX_RARITIES.indexOf(
                                                    neededRarity as (typeof AFFIX_RARITIES)[number],
                                                );
                                            const notOnBase =
                                                limits.rarities !== null &&
                                                !limits.rarities.includes(
                                                    option,
                                                );

                                            return (
                                                <FlagToggle
                                                    key={option}
                                                    label={
                                                        option[0].toUpperCase() +
                                                        option.slice(1)
                                                    }
                                                    color={RARITY_COLOR[option]}
                                                    active={rarity === option}
                                                    disabled={
                                                        below || notOnBase
                                                    }
                                                    title={
                                                        below
                                                            ? 'Its modifiers need a higher rarity'
                                                            : notOnBase
                                                              ? 'This base cannot be this rarity'
                                                              : undefined
                                                    }
                                                    onToggle={() =>
                                                        commit({
                                                            ...item,
                                                            rarity: option,
                                                        })
                                                    }
                                                />
                                            );
                                        })}
                                    </div>
                                </div>
                            )}

                            {isUnique && wornBases.length > 0 && (
                                <label className="flex min-w-0 flex-col">
                                    <span className={SECTION_LABEL}>
                                        Way of the Stonefist
                                    </span>
                                    <SelectInput
                                        value={item.wornAs ?? ''}
                                        onChange={(event) =>
                                            commit(
                                                withWornAs(
                                                    item,
                                                    event.target.value ||
                                                        undefined,
                                                    reference,
                                                ),
                                            )
                                        }
                                    >
                                        <option value="">
                                            {reference?.baseType ?? 'Own base'}
                                        </option>
                                        {wornBases.map((base) => (
                                            <option key={base} value={base}>
                                                {base}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </label>
                            )}

                            {!isUnique && baseRows.length > 1 && (
                                <label className="flex min-w-0 flex-col">
                                    <span className={SECTION_LABEL}>
                                        Base variant
                                    </span>
                                    <SelectInput
                                        value={
                                            item.baseVariant ?? baseRows[0].id
                                        }
                                        onChange={(event) =>
                                            commit({
                                                ...item,
                                                baseVariant:
                                                    event.target.value ===
                                                    baseRows[0].id
                                                        ? null
                                                        : event.target.value,
                                                implicits: [],
                                            })
                                        }
                                    >
                                        {baseRows.map((row) => (
                                            <option key={row.id} value={row.id}>
                                                {row.label}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </label>
                            )}

                            {/* The derived weapon lines, read-only - the game computes
                            these from the base row plus the item's LOCAL mods (and
                            quality), and so does tooltip-core. Values a mod changed
                            show in the game's augmented blue. */}
                            {weaponLines.length > 0 && (
                                <>
                                    <div className="h-px rule-pewter" />
                                    <EditorSection label="Weapon">
                                        <div className="grid grid-cols-1 gap-x-6 gap-y-1 sm:grid-cols-2">
                                            {weaponLines.map((line) => (
                                                <div
                                                    key={line.label}
                                                    className="flex items-baseline justify-between gap-2"
                                                >
                                                    <span className="text-bone">
                                                        {line.label}
                                                    </span>
                                                    <span
                                                        className="text-[17px]"
                                                        style={{
                                                            color: line.modified
                                                                ? AUGMENTED_COLOR
                                                                : 'var(--pl-text)',
                                                        }}
                                                    >
                                                        {line.value}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </EditorSection>
                                </>
                            )}

                            {!slot.basesOnly && (
                                <div className="h-px rule-pewter" />
                            )}

                            {!slot.basesOnly && (
                                <EditorSection
                                    label="Properties"
                                    defaultOpen={wide}
                                >
                                    <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                        {PROP_FIELDS.map((field) => (
                                            <label
                                                key={field.key}
                                                className="flex min-w-0 items-center gap-1.5"
                                            >
                                                <span className="shrink-0 basis-24 text-bone">
                                                    {field.label}
                                                </span>
                                                <NumberField
                                                    value={
                                                        item.props[field.key]
                                                    }
                                                    onChange={(value) =>
                                                        setProp(
                                                            field.key,
                                                            value,
                                                        )
                                                    }
                                                    className={`${NUMBER_INPUT} min-w-0`}
                                                />
                                            </label>
                                        ))}
                                        {catalysts.length > 0 && (
                                            <label className="flex min-w-0 items-center gap-1.5">
                                                <span className="shrink-0 text-bone">
                                                    Catalyst
                                                </span>
                                                <SelectInput
                                                    value={
                                                        item.qualityType ?? ''
                                                    }
                                                    onChange={(event) =>
                                                        setCatalyst(
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        None
                                                    </option>
                                                    {catalysts.map(
                                                        ([key, type]) => (
                                                            <option
                                                                key={key}
                                                                value={key}
                                                            >
                                                                {type.catalyst}
                                                            </option>
                                                        ),
                                                    )}
                                                </SelectInput>
                                            </label>
                                        )}
                                    </div>
                                </EditorSection>
                            )}

                            {/* A base's own fixed implicit lines are read-only GGPK data - a
                            unique's implicits/mods below are its own, editable, synced
                            values instead (see UniqueModRow). */}
                            {!isUnique && implicits.length > 0 && (
                                <>
                                    <div className="h-px rule-pewter" />
                                    <EditorSection
                                        label="Implicit"
                                        defaultOpen={wide}
                                    >
                                        <div className="flex flex-col gap-0.5">
                                            {implicits.map((line, index) => (
                                                <p
                                                    key={index}
                                                    className="mod-line whitespace-pre-line"
                                                >
                                                    {line}
                                                </p>
                                            ))}
                                        </div>
                                    </EditorSection>
                                </>
                            )}
                        </fieldset>

                        {(enchants.length > 0 || takesEnchants) && (
                            <>
                                <div className="h-px rule-pewter" />
                                <EditorSection label="Enchantments">
                                    <div className="flex flex-col gap-1.5">
                                        {enchants.map((row) => (
                                            <div
                                                key={row.key}
                                                className="flex items-center gap-2"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <UniqueModRow
                                                        id={row.key}
                                                        line={row.line}
                                                        values={row.shown}
                                                        onChange={(shown) =>
                                                            setEnchants(
                                                                (
                                                                    item.enchants ??
                                                                    []
                                                                ).map(
                                                                    (
                                                                        enchant,
                                                                    ) =>
                                                                        enchant.id ===
                                                                        row.id
                                                                            ? {
                                                                                  ...enchant,
                                                                                  values: row.raw(
                                                                                      shown,
                                                                                  ),
                                                                              }
                                                                            : enchant,
                                                                ),
                                                            )
                                                        }
                                                        onValidityChange={
                                                            reportUniqueModValidity
                                                        }
                                                    />
                                                </div>
                                                <Button
                                                    icon
                                                    variant="danger"
                                                    title="Remove enchantment"
                                                    disabled={hasInvalidInput}
                                                    onClick={() =>
                                                        setEnchants(
                                                            (
                                                                item.enchants ??
                                                                []
                                                            ).filter(
                                                                (enchant) =>
                                                                    enchant.id !==
                                                                    row.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    ✕
                                                </Button>
                                            </div>
                                        ))}
                                        {takesEnchants && (
                                            <div className="relative">
                                                <AddButton
                                                    leadingPlus
                                                    onClick={() =>
                                                        setEnchantPickerOpen(
                                                            (open) => !open,
                                                        )
                                                    }
                                                >
                                                    Add enchantment
                                                </AddButton>
                                                {enchantPickerOpen && (
                                                    <EnchantPicker
                                                        item={{
                                                            modDomain:
                                                                rollBase?.modDomain ??
                                                                null,
                                                            modDomainId:
                                                                rollBase?.modDomainId,
                                                            itemClass:
                                                                rollBase?.itemClass,
                                                            tags:
                                                                rollBase?.tags ??
                                                                [],
                                                        }}
                                                        limits={enchantRoom}
                                                        taken={
                                                            item.enchants ??
                                                            NO_ENCHANTS
                                                        }
                                                        fits={enchantFits}
                                                        onPick={addEnchant}
                                                        onClose={() =>
                                                            setEnchantPickerOpen(
                                                                false,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </EditorSection>
                            </>
                        )}

                        {isUnique &&
                            (item.stats.length > 0 ||
                                uniqueModRows.length > 0 ||
                                uniqueSkillLines.length > 0 ||
                                (reference?.definition?.choices?.length ?? 0) >
                                    0) && (
                                <>
                                    <div className="h-px rule-pewter" />
                                    <EditorSection label="Modifiers">
                                        {reference?.definition?.choices
                                            ?.length ? (
                                            <div className="mb-3">
                                                <UniqueChoicePicker
                                                    definition={
                                                        reference.definition
                                                    }
                                                    picks={item.picks}
                                                    onChange={setPicks}
                                                />
                                            </div>
                                        ) : null}
                                        <div className="flex flex-col gap-1.5">
                                            {uniqueModRows.map((row) => (
                                                <UniqueModRow
                                                    key={row.key}
                                                    id={row.key}
                                                    line={row.line}
                                                    values={row.shown}
                                                    onChange={(shown) =>
                                                        row.id &&
                                                        setUniqueModValues(
                                                            row.id,
                                                            row.raw(shown),
                                                        )
                                                    }
                                                    onValidityChange={
                                                        reportUniqueModValidity
                                                    }
                                                />
                                            ))}
                                            {/* What the unique does not have itself: an
                                            anointment, a line a corruption changed. */}
                                            {item.stats.map((stat, index) => (
                                                <TextStatRow
                                                    key={index}
                                                    text={stat.text}
                                                    onRemove={() =>
                                                        commit({
                                                            ...item,
                                                            stats: item.stats.filter(
                                                                (_, position) =>
                                                                    position !==
                                                                    index,
                                                            ),
                                                        })
                                                    }
                                                />
                                            ))}
                                        </div>
                                        {tooltipData &&
                                            uniqueSkillLines.length > 0 && (
                                                <TooltipText
                                                    className="granted-skill-lines mt-2 px-1.5"
                                                    lines={uniqueSkillLines}
                                                    data={tooltipData}
                                                    artUrl={tooltipArtUrl}
                                                />
                                            )}
                                    </EditorSection>
                                </>
                            )}

                        {/* Sockets/rare-mods live in a second fieldset - the unique-mods
                        section above them stays out of the lock, same reasoning as the
                        first fieldset. */}
                        <fieldset
                            disabled={hasInvalidInput}
                            className="contents"
                        >
                            {showMods && (
                                <>
                                    <div className="h-px rule-pewter" />
                                    <EditorSection
                                        label="Modifiers"
                                        meta={`${modCounts.prefix}/${affixCaps.prefixes} prefix · ${modCounts.suffix}/${affixCaps.suffixes} suffix${affixCaps.total === undefined ? '' : ` · ${affixCaps.total} at most`}`}
                                    >
                                        <div className="flex flex-col gap-1.5">
                                            {item.stats.map((stat, index) => {
                                                // A rule splits the prefix block from the
                                                // suffix block (stats are sorted that way).
                                                const dividesHere =
                                                    stat.type === 'suffix' &&
                                                    item.stats[index - 1]
                                                        ?.type === 'prefix';

                                                return (
                                                    <Fragment key={index}>
                                                        {dividesHere && (
                                                            <div className="my-0.5 flex items-center gap-2">
                                                                <span
                                                                    className="h-px flex-1"
                                                                    style={{
                                                                        background:
                                                                            MOD_TYPE_STYLE
                                                                                .suffix
                                                                                .color,
                                                                        opacity: 0.55,
                                                                    }}
                                                                />
                                                                <span
                                                                    className="font-label text-base tracking-[0.06em]"
                                                                    style={{
                                                                        color: MOD_TYPE_STYLE
                                                                            .suffix
                                                                            .color,
                                                                    }}
                                                                >
                                                                    Suffixes
                                                                </span>
                                                                <span
                                                                    className="h-px flex-1"
                                                                    style={{
                                                                        background:
                                                                            MOD_TYPE_STYLE
                                                                                .suffix
                                                                                .color,
                                                                        opacity: 0.55,
                                                                    }}
                                                                />
                                                            </div>
                                                        )}
                                                        <ModRow
                                                            stat={stat}
                                                            base={
                                                                item.base
                                                                    ?.type ===
                                                                'base'
                                                                    ? item.base
                                                                          .id
                                                                    : null
                                                            }
                                                            categories={
                                                                slot.categories
                                                            }
                                                            item={pickerItem(
                                                                index,
                                                            )}
                                                            excludeFamilies={familiesInUse(
                                                                index,
                                                            )}
                                                            fullTypes={fullTypesInUse(
                                                                index,
                                                            )}
                                                            onChange={(next) =>
                                                                replaceModifier(
                                                                    index,
                                                                    next,
                                                                )
                                                            }
                                                            onMark={(
                                                                kind,
                                                                isSet,
                                                            ) =>
                                                                commit(
                                                                    withModMark(
                                                                        item,
                                                                        index,
                                                                        kind,
                                                                        isSet,
                                                                    ),
                                                                )
                                                            }
                                                            onRemove={() =>
                                                                commit({
                                                                    ...item,
                                                                    stats: item.stats.filter(
                                                                        (
                                                                            _,
                                                                            position,
                                                                        ) =>
                                                                            position !==
                                                                            index,
                                                                    ),
                                                                })
                                                            }
                                                        />
                                                    </Fragment>
                                                );
                                            })}

                                            {/* Both prefix and suffix at their cap - nothing
                                            left to add, so hide the button entirely. */}
                                            {fullTypesInUse().length < 2 && (
                                                <div className="relative">
                                                    <AddButton
                                                        leadingPlus
                                                        onClick={() =>
                                                            setModPickerOpen(
                                                                (open) => !open,
                                                            )
                                                        }
                                                    >
                                                        Add modifier
                                                    </AddButton>
                                                    {modPickerOpen && (
                                                        <ModPicker
                                                            base={
                                                                item.base
                                                                    ?.type ===
                                                                'base'
                                                                    ? item.base
                                                                          .id
                                                                    : null
                                                            }
                                                            categories={
                                                                slot.categories
                                                            }
                                                            item={pickerItem()}
                                                            excludeFamilies={familiesInUse()}
                                                            fullTypes={fullTypesInUse()}
                                                            onSave={addModifier}
                                                            onClose={() =>
                                                                setModPickerOpen(
                                                                    false,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </EditorSection>
                                </>
                            )}

                            {/* Shown past the limit too, so runes a new base no longer
                            takes can be taken out. */}
                            {!slot.basesOnly &&
                                (maxSockets > 0 || item.sockets.length > 0) && (
                                    <>
                                        <div className="h-px rule-pewter" />
                                        <EditorSection
                                            label="Rune sockets"
                                            meta={`${item.sockets.length}/${maxSockets}`}
                                            defaultOpen={
                                                wide || item.sockets.length > 0
                                            }
                                        >
                                            <div className="flex flex-col gap-1.5">
                                                {item.sockets.map(
                                                    (socket, index) => (
                                                        <Socket
                                                            key={index}
                                                            rune={socket}
                                                            pickerOpen={
                                                                socketPicker ===
                                                                index
                                                            }
                                                            onOpen={() =>
                                                                setSocketPicker(
                                                                    (open) =>
                                                                        open ===
                                                                        index
                                                                            ? null
                                                                            : index,
                                                                )
                                                            }
                                                            onPick={(rune) => {
                                                                setSocket(
                                                                    index,
                                                                    rune,
                                                                );
                                                                setSocketPicker(
                                                                    null,
                                                                );
                                                            }}
                                                            onClosePicker={() =>
                                                                setSocketPicker(
                                                                    null,
                                                                )
                                                            }
                                                            onRemove={() =>
                                                                commit({
                                                                    ...item,
                                                                    sockets:
                                                                        item.sockets.filter(
                                                                            (
                                                                                _,
                                                                                position,
                                                                            ) =>
                                                                                position !==
                                                                                index,
                                                                        ),
                                                                })
                                                            }
                                                        />
                                                    ),
                                                )}

                                                {item.sockets.length <
                                                    maxSockets && (
                                                    <AddButton
                                                        leadingPlus
                                                        className="self-start"
                                                        onClick={() =>
                                                            commit({
                                                                ...item,
                                                                sockets: [
                                                                    ...item.sockets,
                                                                    null,
                                                                ],
                                                            })
                                                        }
                                                    >
                                                        Socket
                                                    </AddButton>
                                                )}
                                            </div>
                                        </EditorSection>
                                    </>
                                )}

                            {jewelRows > 0 && (
                                <>
                                    <div className="h-px rule-pewter" />
                                    <EditorSection
                                        label="Jewel sockets"
                                        meta={`${(item.jewels ?? []).filter(Boolean).length}/${jewelSockets}`}
                                        defaultOpen
                                    >
                                        <div className="flex flex-col gap-1.5">
                                            {Array.from(
                                                { length: jewelRows },
                                                (_, index) => {
                                                    const jewel =
                                                        item.jewels?.[index] ??
                                                        null;

                                                    return (
                                                        <div
                                                            key={index}
                                                            className={`flex items-center justify-between gap-2 ${EDITOR_ROW}`}
                                                        >
                                                            <span
                                                                className="pl-text-sm"
                                                                style={{
                                                                    color: jewel
                                                                        ? RARITY_COLOR[
                                                                              jewel
                                                                                  .rarity
                                                                          ]
                                                                        : 'var(--pl-faint)',
                                                                }}
                                                            >
                                                                {jewel
                                                                    ? (map[
                                                                          refKey(
                                                                              'base',
                                                                              jewel
                                                                                  .base
                                                                                  .id,
                                                                          )
                                                                      ]?.name ??
                                                                      jewel.base
                                                                          .id)
                                                                    : 'Empty jewel socket'}
                                                            </span>
                                                            <span className="flex gap-1">
                                                                <Button
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        setJewelEditor(
                                                                            index,
                                                                        )
                                                                    }
                                                                >
                                                                    {jewel
                                                                        ? 'Change'
                                                                        : 'Socket a jewel'}
                                                                </Button>
                                                                {jewel && (
                                                                    <Button
                                                                        variant="danger"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            commit(
                                                                                withJewel(
                                                                                    item,
                                                                                    index,
                                                                                    null,
                                                                                ),
                                                                            )
                                                                        }
                                                                    >
                                                                        Remove
                                                                    </Button>
                                                                )}
                                                            </span>
                                                        </div>
                                                    );
                                                },
                                            )}
                                        </div>
                                    </EditorSection>
                                </>
                            )}
                        </fieldset>
                    </div>
                </div>

                {(errors.length > 0 || hasInvalidInput) && (
                    <ul
                        role="alert"
                        className="pl-text-xs border-t border-[#7a2a25] bg-[var(--pl-danger-soft)] px-4 py-2 text-[var(--pl-danger-lit)]"
                    >
                        {hasInvalidInput && (
                            <li>
                                Fix the highlighted modifier value before
                                continuing.
                            </li>
                        )}
                        {errors.map((message, index) => (
                            <li key={index}>{message}</li>
                        ))}
                    </ul>
                )}

                <div className="z-20 mt-auto flex items-center justify-between border-t border-pewter-900 bg-ink px-4 py-3 max-sm:sticky max-sm:bottom-0">
                    <Button variant="danger" size="sm" onClick={onClear}>
                        Clear slot
                    </Button>
                    <Button
                        variant="primary"
                        size="sm"
                        onClick={onClose}
                        disabled={doneDisabled}
                    >
                        Done
                    </Button>
                </div>
            </div>

            {jewelEditor !== null && (
                <SlotEditor
                    slot={JEWEL_SLOT}
                    item={jewelAsItem(item.jewels?.[jewelEditor] ?? null)}
                    onChange={(next) =>
                        commit(withJewel(item, jewelEditor, itemAsJewel(next)))
                    }
                    onClear={() => {
                        commit(withJewel(item, jewelEditor, null));
                        setJewelEditor(null);
                    }}
                    onClose={() => setJewelEditor(null)}
                />
            )}
        </Modal>
    );
}
