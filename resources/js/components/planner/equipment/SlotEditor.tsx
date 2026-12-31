import { TooltipText } from '@poe2-toolkit/tooltip-react';
import { Pencil } from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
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
    withImplicitValues,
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
    EDITOR_ADD,
    EDITOR_LABEL,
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
import CloseButton from '@/components/planner/ui/CloseButton';
import { Modal } from '@/components/planner/ui/Overlay';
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
    itemEnchants,
    skillChoices,
    skillLines as itemSkillLines,
    weaponLines as itemWeaponLines,
} from '@/lib/itemTooltip';
import { dollBase, itemEnchantLimits, itemLimits } from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import { fetchReferences } from '@/lib/resolveReferences';
import {
    tooltipArtUrl,
    useBones,
    useQualityTypes,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';
import {
    enchantRows,
    implicitRows,
    itemReference,
    transformedBases,
    uniqueRows,
} from '@/lib/uniqueItems';
import { cn } from '@/lib/utils';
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

const FIELD_LABEL = 'block font-display text-[15px] leading-tight text-mist';

const FIELD_INPUT = `${INPUT_CLASS} text-[20px]`;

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
    slotArt,
}: {
    /** The picture the game shows in the slot in place of any item's (a limb's). */
    slotArt?: string;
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
    const [isPasting, setIsPasting] = useState(false);
    // The base variant being loaded; none other is picked and the editor not done until it is.
    const [loadingVariant, setLoadingVariant] = useState<string | null>(null);
    // The item as it is once the variant arrives; null when the editor is closed.
    const latestItem = useRef<ItemPlan | null>(item);

    useEffect(() => {
        latestItem.current = item;

        return () => {
            latestItem.current = null;
        };
    }, [item]);

    const canPaste = !slot.basesOnly && !slot.noPaste;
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

    const reference = itemReference(item, map);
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
    const art = slotArt ?? reference?.icon;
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
    const showsTwiceCorrupted =
        item.corrupted &&
        (item.twiceCorrupted || reference?.item?.canBeTwiceCorrupted !== false);
    const runes = resolveRunes(item.sockets, map, dollBase(reference, null));

    // Author modifiers apply to any non-unique base (a unique carries its own), as many
    // as its highest rarity takes (item-core's `affixLimits`: a Dusk Amulet 4 prefixes
    // and 2 suffixes, a flask or a charm 1 + 1).
    const onlyNormal =
        limits.rarities?.length === 1 && limits.rarities[0] === 'normal';
    const showMods =
        !!item.base && !isUnique && (!onlyNormal || item.stats.length > 0);
    const affixCaps = limits.affixes;
    const modCounts = countModTypes(item.stats);

    const rolledImplicits = isUnique ? [] : implicitRows(item, reference);
    const implicits = reference?.implicits ?? [];
    // The bases of its base's name an item of its own can be on (a Two-Stone Ring's pairs of
    // resistances, a Shrine Sceptre's Purities), each named by what it has of its own.
    const baseVariants = reference?.variants ?? [];
    const skills = skillChoices(reference);
    // A unique's own mods, its definition's at its options picked - rendered with
    // editable value inputs instead of the base's plain-text `implicits` above (which
    // stays as read-only GGPK data for a non-unique). See UniqueModRow.
    const enchants = enchantRows(item, map);
    // What a corruption goes by: a unique's is its base's.
    const rollBase =
        reference?.baseItems?.[reference.baseId ?? ''] ?? reference?.item;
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
    const doneDisabled =
        errors.length > 0 || hasInvalidInput || loadingVariant !== null;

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
                { ...next, untagged: undefined },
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

    /** Another base of the same name: the item keeps all but what its base gave it. */
    function pickVariant(id: string): void {
        const from = item.base?.id;

        setLoadingVariant(id);
        void fetchReferences([{ type: 'base', id }]).then((references) => {
            const picked = references?.[refKey('base', id)];
            const current = latestItem.current;

            setLoadingVariant(null);

            // Closed, or on another base by now.
            if (current === null || current.base?.id !== from) {
                return;
            }

            if (!picked) {
                toast.error('The base variant could not be loaded. Try again.');

                return;
            }

            addReference(picked);
            commit({
                ...current,
                base: { type: 'base', id },
                implicits: [],
                grantedSkill: undefined,
            });
        });
    }

    function setName(value: string): void {
        commit({ ...item, name: value.slice(0, MAX_ITEM_NAME_LENGTH) });
    }

    function setCorrupted(value: boolean): void {
        // Only a corrupted item can be corrupted again.
        commit({
            ...item,
            corrupted: value,
            ...(value ? {} : { twiceCorrupted: undefined }),
        });
    }

    function setTwiceCorrupted(value: boolean): void {
        commit({ ...item, twiceCorrupted: value || undefined });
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
            // They were the old level's: the new one gives them.
            grantedLevels: [],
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
        <Modal
            onClose={requestClose}
            fullScreenMobile
            className="sm:max-w-[900px]"
        >
            <div className="flex min-h-[inherit] sm:min-h-[min(640px,80dvh)]">
                {/* The item itself, as tall as the window; below sm there is no room beside
                    the form, so it stands small in the head instead. */}
                <div
                    className="hidden w-48 shrink-0 sm:block md:w-[270px]"
                    style={{
                        // The item stands in a glow of its rarity.
                        backgroundImage: `radial-gradient(ellipse 78% 47% at 50% 48%, ${rarityColor}40, transparent)`,
                    }}
                >
                    <div className="sticky top-0 flex h-full max-h-dvh items-center justify-center p-6">
                        {reference?.icon && art ? (
                            <ItemArt key={art} src={art} />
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
                                padClassName="p-[14%]"
                            />
                        )}
                    </div>
                </div>

                <div className="flex min-w-0 flex-1 flex-col">
                    {/* On a phone, where the form is one long scroll, the head and the foot
                        stay in reach. */}
                    <div className="z-20 flex items-center gap-3 px-4 pt-5 pb-2 max-sm:sticky max-sm:top-0 max-sm:bg-ink sm:pt-6 sm:pr-8 sm:pl-3.5">
                        {reference?.icon && art && (
                            <img
                                src={art}
                                alt=""
                                className="size-10 shrink-0 object-contain sm:hidden"
                            />
                        )}
                        <h3 className={`flex-1 ${EDITOR_LABEL}`}>
                            {slot.label}
                        </h3>
                        <CloseButton
                            label="Close editor"
                            onClick={requestClose}
                        />
                    </div>

                    {/* Right: item-tooltip-style layout - base picker, name, requirements,
                    implicits, mods, runes. */}
                    <div className="flex min-w-0 flex-1 flex-col px-4 pb-4 sm:pr-8 sm:pl-3.5">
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
                                {(pickerOpen || !item.base) && !isPasting && (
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
                                    >
                                        {/* The picker lies over the editor, so the way
                                        around it is in it. */}
                                        {canPaste && !item.base && (
                                            <PasteButton
                                                className="mb-2"
                                                onClick={() =>
                                                    setIsPasting(true)
                                                }
                                            />
                                        )}
                                    </ReferencePicker>
                                )}

                                {item.base && (
                                    <div className="flex flex-wrap items-baseline gap-x-[18px] gap-y-1">
                                        <span
                                            className="min-w-0 font-display text-[32px] leading-[1.1] [overflow-wrap:anywhere] sm:text-[42px]"
                                            style={{ color: rarityColor }}
                                        >
                                            {reference?.name ?? item.base.id}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setPickerOpen((open) => !open)
                                            }
                                            className="inline-flex cursor-pointer items-center gap-1.5 font-display text-[17px] text-mist transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300 disabled:cursor-not-allowed disabled:opacity-45"
                                        >
                                            <Pencil
                                                aria-hidden
                                                className="size-3.5"
                                            />
                                            Change
                                        </button>
                                        {canPaste && !isPasting && (
                                            <PasteButton
                                                className="ml-auto"
                                                onClick={() =>
                                                    setIsPasting(true)
                                                }
                                            />
                                        )}
                                    </div>
                                )}
                            </div>

                            {isPasting && (
                                <div className="mt-4">
                                    <GameItemPaste
                                        slotKey={slot.key}
                                        onPasted={(pasted) => {
                                            commit({
                                                ...pasted,
                                                priority: item.priority,
                                            });
                                            setPickerOpen(false);
                                            setIsPasting(false);
                                        }}
                                        onClose={() => setIsPasting(false)}
                                    />
                                </div>
                            )}

                            {/* A jewel in a jewel socket keeps its base, affixes and corruption alone. */}
                            {slot.basesOnly &&
                                item.base &&
                                (canBeCorrupted || item.corrupted) && (
                                    <div className="mt-4 flex">
                                        <FlagToggle
                                            label="Corrupted"
                                            color={CORRUPTED_COLOR}
                                            active={item.corrupted}
                                            onToggle={setCorrupted}
                                        />
                                        {showsTwiceCorrupted && (
                                            <FlagToggle
                                                label="Twice Corrupted"
                                                color={CORRUPTED_COLOR}
                                                active={
                                                    item.twiceCorrupted ?? false
                                                }
                                                onToggle={setTwiceCorrupted}
                                            />
                                        )}
                                    </div>
                                )}
                            {!slot.basesOnly && (
                                <div className="mt-5 flex flex-wrap items-end gap-x-[26px] gap-y-3">
                                    {(!onlyNormal ||
                                        !['', reference?.name].includes(
                                            item.name,
                                        )) && (
                                        <label className="min-w-0 flex-1 basis-full sm:basis-52">
                                            <span className={FIELD_LABEL}>
                                                Name
                                            </span>
                                            <TextInput
                                                value={item.name}
                                                onChange={(event) =>
                                                    setName(event.target.value)
                                                }
                                                maxLength={MAX_ITEM_NAME_LENGTH}
                                                placeholder="Optional custom name…"
                                                className="text-[20px]"
                                            />
                                        </label>
                                    )}
                                    <label className="w-20 shrink-0">
                                        <span className={FIELD_LABEL}>
                                            Item level
                                        </span>
                                        <NumberField
                                            value={item.itemLevel ?? 0}
                                            onChange={setItemLevel}
                                            className={FIELD_INPUT}
                                        />
                                    </label>
                                    {PROP_FIELDS.filter(
                                        ({ key }) =>
                                            key !== 'quality' ||
                                            maxQuality > 0 ||
                                            item.props.quality > 0,
                                    ).map((field) => (
                                        <label
                                            key={field.key}
                                            className="w-[70px] shrink-0"
                                        >
                                            <span className={FIELD_LABEL}>
                                                {field.label}
                                            </span>
                                            <NumberField
                                                value={item.props[field.key]}
                                                onChange={(value) =>
                                                    setProp(field.key, value)
                                                }
                                                className={FIELD_INPUT}
                                            />
                                        </label>
                                    ))}
                                    {catalysts.length > 0 && (
                                        <label className="min-w-40 flex-1 sm:flex-none">
                                            <span className={FIELD_LABEL}>
                                                Catalyst
                                            </span>
                                            <SelectInput
                                                value={item.qualityType ?? ''}
                                                onChange={(event) =>
                                                    setCatalyst(
                                                        event.target.value,
                                                    )
                                                }
                                                className="text-[20px]"
                                            >
                                                <option value="">None</option>
                                                {catalysts.map(
                                                    ([key, type]) => (
                                                        <option
                                                            key={key}
                                                            value={key}
                                                        >
                                                            {type.catalystName ??
                                                                type.name}
                                                        </option>
                                                    ),
                                                )}
                                            </SelectInput>
                                        </label>
                                    )}
                                    <div className="-ml-4 flex basis-full flex-wrap gap-y-1 overflow-x-clip [&>*]:border-l [&>*]:border-pewter-700 [&>*:first-child]:border-transparent">
                                        {/* A stored flag the base cannot have stays shown, to turn off. */}
                                        {(canBeCorrupted || item.corrupted) && (
                                            <FlagToggle
                                                label="Corrupted"
                                                color={CORRUPTED_COLOR}
                                                active={item.corrupted}
                                                onToggle={setCorrupted}
                                            />
                                        )}
                                        {showsTwiceCorrupted && (
                                            <FlagToggle
                                                label="Twice Corrupted"
                                                color={CORRUPTED_COLOR}
                                                active={
                                                    item.twiceCorrupted ?? false
                                                }
                                                onToggle={setTwiceCorrupted}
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
                                        {(!onlyNormal || item.mirrored) && (
                                            <FlagToggle
                                                label="Mirrored"
                                                color={MIRRORED_COLOR}
                                                active={item.mirrored ?? false}
                                                onToggle={(mirrored) =>
                                                    commit({
                                                        ...item,
                                                        mirrored,
                                                    })
                                                }
                                            />
                                        )}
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

                            {!isUnique &&
                                item.base &&
                                (!onlyNormal || rarity !== 'normal') && (
                                    <div className="mt-4 flex items-center gap-2">
                                        <p className={`${FIELD_LABEL} pr-1`}>
                                            Rarity
                                        </p>
                                        <div className="flex gap-1">
                                            {AFFIX_RARITIES.map((option) => {
                                                const below =
                                                    AFFIX_RARITIES.indexOf(
                                                        option,
                                                    ) <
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
                                                        color={
                                                            RARITY_COLOR[option]
                                                        }
                                                        active={
                                                            rarity === option
                                                        }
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
                                <label className="mt-4 flex min-w-0 flex-col">
                                    <span className={FIELD_LABEL}>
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
                                                    map,
                                                ),
                                            )
                                        }
                                    >
                                        <option value="">
                                            {reference?.baseType ?? 'Own base'}
                                        </option>
                                        {wornBases.map((base) => (
                                            <option
                                                key={base.id}
                                                value={base.id}
                                            >
                                                {base.name}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </label>
                            )}

                            {!isUnique && baseVariants.length > 1 && (
                                <label className="mt-4 flex min-w-0 flex-col">
                                    <span className={FIELD_LABEL}>
                                        Base variant
                                    </span>
                                    <SelectInput
                                        value={loadingVariant ?? item.base?.id}
                                        disabled={loadingVariant !== null}
                                        onChange={(event) =>
                                            pickVariant(event.target.value)
                                        }
                                    >
                                        {baseVariants.map((row) => (
                                            <option key={row.id} value={row.id}>
                                                {row.label}
                                            </option>
                                        ))}
                                    </SelectInput>
                                </label>
                            )}

                            {!isUnique && skills.length > 0 && (
                                <label className="mt-4 flex min-w-0 flex-col">
                                    <span className={FIELD_LABEL}>
                                        Granted skill
                                    </span>
                                    <SelectInput
                                        value={item.grantedSkill ?? ''}
                                        onChange={(event) =>
                                            commit({
                                                ...item,
                                                grantedSkill:
                                                    event.target.value ||
                                                    undefined,
                                            })
                                        }
                                    >
                                        <option value="">Not chosen</option>
                                        {skills.map((skill) => (
                                            <option
                                                key={skill.gem}
                                                value={skill.gem}
                                            >
                                                {skill.name}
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
                        </fieldset>

                        {/* A base's own implicits: their mods are fixed, the values
                            rolled are the item's. Read-only lines on an era's data without them. */}
                        {!isUnique && implicits.length > 0 && (
                            <>
                                <EditorSection
                                    label="Implicit"
                                    defaultOpen={wide || onlyNormal}
                                >
                                    <div className="flex flex-col gap-0.5">
                                        {rolledImplicits.map((row) => (
                                            <UniqueModRow
                                                key={row.key}
                                                id={row.key}
                                                line={row.line}
                                                values={row.shown}
                                                onChange={(shown) =>
                                                    commit(
                                                        withImplicitValues(
                                                            item,
                                                            row.id,
                                                            row.raw(shown),
                                                        ),
                                                    )
                                                }
                                                onValidityChange={
                                                    reportUniqueModValidity
                                                }
                                            />
                                        ))}
                                        {rolledImplicits.length === 0 &&
                                            implicits.map((line, index) => (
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

                        {(enchants.length > 0 || takesEnchants) && (
                            <>
                                <EditorSection label="Enchantments">
                                    <div className="flex flex-col">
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
                                                <CloseButton
                                                    label="Remove enchantment"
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
                                                />
                                            </div>
                                        ))}
                                        {takesEnchants && (
                                            <div className="relative">
                                                <AddButton
                                                    className={EDITOR_ADD}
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
                                        <div className="flex flex-col">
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
                                    <EditorSection
                                        label="Modifiers"
                                        meta={`${modCounts.prefix}/${affixCaps.prefixes} prefix · ${modCounts.suffix}/${affixCaps.suffixes} suffix${affixCaps.total === undefined ? '' : ` · ${affixCaps.total} at most`}`}
                                    >
                                        <div className="flex flex-col">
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
                                                        className={EDITOR_ADD}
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
                                        <EditorSection
                                            label="Rune sockets"
                                            meta={`${item.sockets.length}/${maxSockets}`}
                                            defaultOpen={
                                                wide || item.sockets.length > 0
                                            }
                                        >
                                            <div className="flex flex-col">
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
                                                        className={EDITOR_ADD}
                                                        leadingPlus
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
                                                        Add socket
                                                    </AddButton>
                                                )}
                                            </div>
                                        </EditorSection>
                                    </>
                                )}

                            {jewelRows > 0 && (
                                <>
                                    <EditorSection
                                        label="Jewel sockets"
                                        meta={`${(item.jewels ?? []).filter(Boolean).length}/${jewelSockets}`}
                                        defaultOpen
                                    >
                                        <div className="flex flex-col">
                                            {Array.from(
                                                { length: jewelRows },
                                                (_, index) => {
                                                    const jewel =
                                                        item.jewels?.[index] ??
                                                        null;

                                                    return (
                                                        <div
                                                            key={index}
                                                            className="flex items-center justify-between gap-2 border-b border-pewter-900 py-2"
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

                    {(errors.length > 0 || hasInvalidInput) && (
                        <ul
                            role="alert"
                            className="notice notice-bad mx-4 px-4 py-2.5 text-[16px] text-[var(--pl-danger-lit)] sm:mr-8 sm:ml-3.5"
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

                    <div className="z-20 mt-auto flex items-center justify-between px-4 py-3 max-sm:sticky max-sm:bottom-0 max-sm:bg-ink sm:pr-8 sm:pb-6 sm:pl-3.5">
                        <Button
                            variant="danger"
                            className="px-0"
                            onClick={onClear}
                        >
                            Clear slot
                        </Button>
                        <Button
                            variant="primary"
                            size="tall"
                            onClick={onClose}
                            disabled={doneDisabled}
                        >
                            Done
                        </Button>
                    </div>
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

/** The item's art, as large as its window lets it, but never much past its own pixels. */
function ItemArt({ src }: { src: string }) {
    const [ownWidth, setOwnWidth] = useState<number | null>(null);

    return (
        <img
            src={src}
            alt=""
            onLoad={(event) => setOwnWidth(event.currentTarget.naturalWidth)}
            style={ownWidth ? { maxWidth: ownWidth * 1.8 } : undefined}
            className="max-h-[760px] w-full object-contain drop-shadow-[0_12px_24px_#000]"
        />
    );
}

function PasteButton({
    className,
    onClick,
}: {
    className: string;
    onClick: () => void;
}) {
    return (
        <AddButton
            leadingPlus
            className={cn(EDITOR_ADD, 'h-auto', className)}
            onClick={onClick}
        >
            Paste from game
        </AddButton>
    );
}
