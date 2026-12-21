import type { ItemMod, ItemPlan, ItemRarity } from '@/types/planner';

/** The rarities an author picks for a base item, lowest first. */
export const AFFIX_RARITIES = ['normal', 'magic', 'rare'] as const;

/**
 * An item's rarity: the one its author picked, never below what its base and mods need
 * ({@link deriveRarity}) - a rare may carry a single mod (a bone desecrates a rare of any
 * count), a normal item gaining a mod turns magic. A unique base is always unique.
 * Mirrors the server's `PlanItemSchema::rarityOf`.
 */
export function itemRarity(
    base: ItemPlan['base'],
    stats: ItemMod[],
    stored: ItemRarity | undefined,
    magic: MagicCaps = DEFAULT_MAGIC,
): ItemRarity {
    const needed = deriveRarity(base, stats, magic);
    const rank = (rarity: ItemRarity | undefined) =>
        AFFIX_RARITIES.indexOf(rarity as (typeof AFFIX_RARITIES)[number]);

    return needed === 'unique' || rank(stored) <= rank(needed)
        ? needed
        : (stored as ItemRarity);
}

/** The most prefixes and suffixes a magic item takes: item-core's `affixLimits` at magic. */
export interface MagicCaps {
    prefixes: number;
    suffixes: number;
}

/** A magic item's caps where its base's are not known: mod-extractor's `AFFIX_LIMITS`. */
const DEFAULT_MAGIC: MagicCaps = { prefixes: 1, suffixes: 1 };

/**
 * The least rarity an item's base and mods need: Magic while they fit what a magic item
 * of its base takes (`magic`, item-core's `affixLimits`: a Dusk Amulet's 2 prefixes and
 * no suffix), else Rare. A unique base is Unique; otherwise each stat's own frozen
 * `type` (see {@link ItemMod}) decides: with every stat matched (a known prefix/suffix),
 * the count of each is exact - none needs Normal. A stat with no `type` (unmatched plain
 * text) could be either, so once one is present the total count alone decides against
 * the magic caps' total.
 *
 * There is no fixed ceiling on the other end - a rune ("+1 Suffix Modifier allowed")
 * or a corruption can push a real Rare item's affix count past its base 3+3, so nothing
 * here rejects a high count.
 */
export function deriveRarity(
    base: ItemPlan['base'],
    stats: ItemMod[],
    magic: MagicCaps = DEFAULT_MAGIC,
): ItemRarity {
    if (base?.type === 'unique') {
        return 'unique';
    }

    let prefixes = 0;
    let suffixes = 0;
    let unknown = 0;

    for (const stat of stats) {
        if (stat.type === 'prefix') {
            prefixes += 1;
        } else if (stat.type === 'suffix') {
            suffixes += 1;
        } else {
            unknown += 1;
        }
    }

    const total = prefixes + suffixes + unknown;

    if (total === 0) {
        return 'normal';
    }

    if (unknown === 0) {
        return prefixes <= magic.prefixes && suffixes <= magic.suffixes
            ? 'magic'
            : 'rare';
    }

    return total <= magic.prefixes + magic.suffixes ? 'magic' : 'rare';
}
