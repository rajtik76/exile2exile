import {
    augmentSlots,
    uniqueLines,
    uniqueVariant,
} from '@poe2-toolkit/item-core';
import type { CoreAugment, CoreBase } from '@poe2-toolkit/item-core';
import { itemInstanceInput } from '@poe2-toolkit/tooltip-core';
import type {
    TooltipAugment,
    TooltipItem,
    TooltipItemGrantedSkill,
    TooltipItemMod,
    TooltipRarity,
} from '@poe2-toolkit/tooltip-core';
import type { Item, Rune } from '@/components/build/ItemDisplay';
import {
    baseImplicitSources,
    itemTooltipSource,
    planModSources,
    skillChoices,
    textSources,
    withItemExtras,
    withTextLines,
    UNKNOWN_ITEM,
} from '@/lib/itemTooltip';
import type { ItemTooltipSource } from '@/lib/itemTooltip';
import type { ModMap } from '@/lib/modLines';
import { dollBase, isCoreAugment } from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import {
    itemReference,
    pickedLine,
    uniqueData,
    uniqueInstance,
    validPicks,
} from '@/lib/uniqueItems';
import type { EQUIPMENT_SLOTS } from '@/types/planner';
import type { ItemPlan, RuneRef } from '@/types/planner';

export type SlotDef = (typeof EQUIPMENT_SLOTS)[number];

/** A blank item for a freshly opened slot. */
export function emptyItem(): ItemPlan {
    return {
        rarity: 'normal',
        base: null,
        name: '',
        corrupted: false,
        itemLevel: null,
        props: {
            quality: 0,
            armour: 0,
            evasion: 0,
            energyShield: 0,
            block: 0,
        },
        stats: [],
        uniqueMods: [],
        sockets: [],
        priority: null,
    };
}

/** Whether an item carries anything worth keeping (requirements alone don't count). */
export function isEmptyItem(item: ItemPlan): boolean {
    return (
        item.base === null &&
        item.stats.length === 0 &&
        item.sockets.every((socket) => socket === null)
    );
}

/**
 * The item's filled rune sockets as display runes. Every filled socket renders (its
 * glyph comes from the name/id, so it shows even before the reference resolves); a
 * resolved reference just adds the icon and the tooltip. `base` is the item's base as
 * item-core reads it: the lines of a rune's slots that apply to it (item-core's
 * `augmentSlots`); without it, or a rune from data without its slots, every line shows.
 */
export function resolveRunes(
    sockets: (RuneRef | null)[],
    map: ReferenceMap,
    base: CoreBase | null = null,
): Rune[] {
    return sockets
        .filter((socket): socket is RuneRef => socket !== null)
        .map((socket) => {
            const reference: PlanReference | undefined =
                map[refKey('rune', socket.id)];
            const augment = reference?.augment;

            return {
                id: socket.id,
                name: reference?.name ?? socket.id,
                icon: reference?.icon ?? null,
                reference,
                socketed:
                    base && augment && isCoreAugment(augment)
                        ? { slots: augmentSlots(base, augment) }
                        : true,
            };
        });
}

/**
 * The slots the socketed augments' lines name that the item is (see {@link
 * augmentSlots}), or undefined to show every line: an item of unknown class, or an
 * augment from data without its slots. A rune not resolved adds no lines, so it
 * decides nothing.
 */
function socketedSlots(runes: Rune[]): string[] | undefined {
    const slots = new Set<string>();

    for (const rune of runes) {
        if (!rune.reference?.augment) {
            continue;
        }

        if (rune.socketed === true) {
            return undefined;
        }

        rune.socketed.slots.forEach((slot) => slots.add(slot));
    }

    return [...slots];
}

/** A unique's mods without values: each shows its range, as no planned item rolled them. */
function shownRanges(
    mods: readonly TooltipItemMod[] | undefined,
): TooltipItemMod[] | undefined {
    return mods?.map((mod): TooltipItemMod =>
        typeof mod === 'object' && !('text' in mod) ? mod.id : mod,
    );
}

/**
 * A unique's tooltip as no item rolled it: each mod its range, one its option picks a roll
 * of worded by that option, as the mod's own line names one option only.
 */
function unrolled(
    source: ItemTooltipSource,
    lines: ReturnType<typeof uniqueLines>,
): ItemTooltipSource {
    const worded = Object.entries(source.mods).flatMap(([id, mod]) => {
        const picked = pickedLine(lines, id);

        return picked
            ? [
                  [
                      id,
                      {
                          ...mod,
                          stats: picked.shown.split('\n'),
                          statsMarkup: undefined,
                      },
                  ],
              ]
            : [];
    });

    return {
        ...source,
        mods: { ...source.mods, ...Object.fromEntries(worded) },
        implicits: shownRanges(source.implicits),
        explicits: shownRanges(source.explicits),
    };
}

/**
 * A unique's tooltip with the mods the plan has that the data does not know, which its
 * definition cannot have either: the tooltip says so in place of leaving them out.
 */
function withUnknownMods(
    source: ItemTooltipSource,
    { uniqueMods }: ItemPlan,
    known: Readonly<Record<string, unknown>>,
): ItemTooltipSource {
    const unknown = uniqueMods.filter(({ id }) => !known[id]);

    return unknown.length === 0
        ? source
        : {
              ...source,
              explicits: [
                  ...(source.explicits ?? []),
                  ...unknown.map(({ id, values }) => ({ id, values })),
              ],
          };
}

/** The entries a unique without a definition is drawn from: its own, over its base where that is known. */
function uniqueEntries(
    reference: PlanReference | undefined,
    fallbackName: string,
): {
    id: string;
    item: TooltipItem;
    unique?: { id: string; item: TooltipItem };
} {
    const own: TooltipItem = {
        ...(reference?.uniqueItem ?? reference?.item ?? UNKNOWN_ITEM),
        name: reference?.name ?? fallbackName,
        rarity: 'unique',
        flavourText: reference?.flavour?.split('\n') ?? null,
    };
    const id = reference?.id ?? fallbackName;

    return reference?.baseId && reference.item
        ? {
              id: reference.baseId,
              item: reference.item,
              unique: { id, item: own },
          }
        : { id, item: own };
}

/**
 * A unique's tooltip, as tooltip-core builds it from the unique as item-core holds it
 * (`itemInstanceInput`): its definition at its options picked, each mod at its planned
 * value, its definition's ranges and text lines, the augments in its sockets. Without a
 * planned item, each mod shows its range. A unique without a definition shows its base
 * and flavour alone.
 */
function uniqueTooltip(
    reference: PlanReference | undefined,
    fallbackName: string,
    item: ItemPlan | null,
    runes: Rune[] = [],
): ItemTooltipSource {
    const augments: Record<string, TooltipAugment & CoreAugment> = {};

    for (const rune of runes) {
        const augment = rune.reference?.augment;

        if (augment && isCoreAugment(augment)) {
            augments[rune.id] = augment;
        }
    }

    const data = uniqueData(reference, augments, item ?? {});
    const planned = item ?? {
        ...emptyItem(),
        base: reference ? { type: 'unique' as const, id: reference.id } : null,
    };
    // The lines its definition does not have: an anointment, what a corruption changed.
    const textLines = item?.stats ?? [];
    const instance = data
        ? uniqueInstance(
              planned,
              data,
              runes.map((rune) => rune.id),
          )
        : null;
    const input = data && instance ? itemInstanceInput(data, instance) : null;

    if (data && instance && input) {
        // eslint-disable-next-line @typescript-eslint/no-unused-vars
        const { kind, descriptions, ...built } = input;
        const source = withTextLines(
            withUnknownMods(built, planned, data.mods),
            textLines,
        );

        return item
            ? source
            : unrolled(source, uniqueLines(data.uniques[0], instance.picks));
    }

    return itemTooltipSource({
        ...uniqueEntries(reference, fallbackName),
        rarity: 'unique',
        implicits: [],
        explicits: textSources(textLines),
        quality: item?.props.quality || undefined,
        corrupted: item?.corrupted,
        itemLevel: item?.itemLevel ?? undefined,
    });
}

/**
 * Adapt a bare unique reference - one named inline in plan notes text, with no equipped-
 * item context (no props/sockets/corrupted/rolled values) - to the display `Item` shape
 * the paper-doll renders, so a unique's text reference and its equipped tile share one
 * tooltip. Each mod shows its range, each choice its first option.
 */
export function referenceToDisplayItem(reference: PlanReference): Item {
    return {
        slot: '',
        rarity: 'unique',
        name: reference.name,
        baseType: reference.baseType ?? reference.name,
        icon: reference.icon ?? null,
        twoHanded: reference.twoHanded ?? false,
        runes: [],
        tooltip: uniqueTooltip(reference, reference.name, null),
    };
}

/** The item's art: a unique's the variant its options pick, else its reference's. */
export function itemIcon(
    item: ItemPlan,
    reference: PlanReference | undefined,
): string | null {
    const definition = reference?.definition;
    const variants = reference?.uniqueItem?.variants;

    if (item.base?.type === 'unique' && definition && variants) {
        const index = uniqueVariant(
            definition,
            validPicks(definition, item.picks),
        );
        const icon =
            index === null
                ? undefined
                : (variants[index] as { icon?: string | null } | undefined)
                      ?.icon;

        if (icon) {
            return icon;
        }
    }

    return reference?.icon ?? null;
}

/** The item's own name over its base: a rare's, a unique's, a magic item's typed one. */
function itemTitle(item: ItemPlan, baseName: string): string | undefined {
    if (
        item.rarity === 'normal' ||
        item.name === '' ||
        item.name === baseName
    ) {
        return undefined;
    }

    return item.name;
}

/** The one of the several skills its base grants one of (an Absent Amulet) the item has, if it says. */
function chosenSkill(
    item: ItemPlan,
    reference: PlanReference | undefined,
): TooltipItemGrantedSkill[] | undefined {
    const skill = skillChoices(reference).find(
        ({ gem }) => gem === item.grantedSkill,
    );

    return skill && [{ gem: skill.gem }];
}

/** Adapt a planner item (plus live-resolved references and mods) to the shared display Item shape. */
export function toDisplayItem(
    slot: SlotDef,
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
): Item {
    const baseRef = itemReference(item, map);
    const runes = resolveRunes(item.sockets, map, dollBase(baseRef, null));
    // One of data from before its effects had slots has no tooltip data to show.
    const augments = runes.filter(
        ({ reference }) => !reference || reference.augment,
    );
    const shared = {
        quality: item.props.quality || undefined,
        corrupted: item.corrupted,
        sanctified: item.sanctified,
        itemLevel: item.itemLevel ?? undefined,
        augments: augments.map(({ id }) => ({ id })),
        augmentData: Object.fromEntries(
            augments.flatMap(({ id, reference }) =>
                reference?.augment ? [[id, reference.augment]] : [],
            ),
        ),
        augmentSlots: socketedSlots(runes),
    };
    const baseName = baseRef?.name ?? slot.label;

    return {
        slot: slot.key,
        rarity: item.rarity,
        name: item.name || baseRef?.name || slot.label,
        // For a unique this is its own synced base type (e.g. "Viper Cap"). Falls back to
        // the unique's own name (pre-sync), so the tile shows no wrong base.
        baseType:
            item.base?.type === 'unique'
                ? (baseRef?.baseType ?? baseRef?.name ?? slot.label)
                : baseName,
        icon: itemIcon(item, baseRef),
        twoHanded: baseRef?.twoHanded ?? false,
        runes,
        emptySockets: item.sockets.filter((socket) => socket === null).length,
        // A unique's mods are its definition's at their planned values; a non-unique's are
        // its catalogue mods at their rolled values, its stored text where unmatched.
        tooltip: withItemExtras(
            item.base?.type === 'unique'
                ? uniqueTooltip(baseRef, item.name || slot.label, item, runes)
                : itemTooltipSource({
                      id: item.base?.id ?? baseName,
                      item: baseRef?.item ?? {
                          ...UNKNOWN_ITEM,
                          name: baseName,
                      },
                      rarity: item.rarity as TooltipRarity,
                      title: itemTitle(item, baseName),
                      implicits: baseImplicitSources(baseRef, item.implicits),
                      explicits: planModSources(item.stats, mods),
                      grantedSkills: chosenSkill(item, baseRef),
                      ...shared,
                  }),
            item,
            map,
        ),
    };
}
