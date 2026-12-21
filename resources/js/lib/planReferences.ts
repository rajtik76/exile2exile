/**
 * Inline reference tokens embedded in a plan's Markdown texts. A token -
 * `{{type:id|Display Name}}` - points at a gem, rune or (later) unique item; the
 * server resolves the ones a plan uses to display data, and the picker inserts new
 * ones. The catalogue behind them is GGPK-only (see the server IconResolver).
 */

/**
 * `base` never appears in an inline `{{type:id|name}}` text token - only an equipped
 * slot's own base pick resolves to one (see `IconResolver::baseReference`) - but it's
 * still a real value of a `PlanReference.type` the `ReferenceMap` server-side can
 * return, so it has to be part of the same union.
 */
import type { Gem, GemScaling } from '@poe2-toolkit/gem-extractor';
import type {
    CoreAugment,
    CoreBase,
    ItemRarity,
} from '@poe2-toolkit/item-core';
import type { DollAugment, DollItem } from '@poe2-toolkit/paperdoll-core';
import type {
    TooltipAugment,
    TooltipGemRequirement,
    TooltipItem,
    TooltipMod,
    TooltipNode,
} from '@poe2-toolkit/tooltip-core';
import type { UniqueVariantModel } from '@/lib/uniqueVariants';

export type RefType = 'gem' | 'rune' | 'unique' | 'notable' | 'base';

export interface PlanReference {
    type: RefType;
    id: string;
    name: string;
    icon?: string | null;
    category?: string | null;
    /** Tells a gem apart from an offered gem of the same name and kind ("Dual wield", "Ascendancy"). */
    variant?: string | null;
    /** Gem socket-colour letter (b/g/r/w); null for runes. Tints the chip. */
    color?: string | null;
    tags?: string[];
    tooltip?: string | null;
    /** Unique-item or gem flavour/lore text (lines joined by "\n"); shown italic. */
    flavour?: string | null;
    /** A base type's own fixed implicit modifier lines (read-only); empty otherwise. */
    implicits?: string[];
    /**
     * A unique's synced mods/implicits, structured (key/rolls) rather than flat text - the
     * editor uses these to render a value input per ranged line and to substitute a stored
     * rolled value into the tooltip. Empty (or absent) for anything that isn't a unique.
     */
    modLines?: UniqueModLine[];
    implicitLines?: UniqueModLine[];
    /**
     * A unique's Path of Building variant model: `modLines`/`implicitLines` carry every
     * variant's lines, and the item's own pick decides which apply
     * (`activeUniqueLines`). Null/absent for a unique without variants.
     */
    variants?: UniqueVariantModel | null;
    /**
     * A unique's underlying base item (e.g. "Viper Cap" for Constricting Command),
     * synced from Path of Building alongside its mods - .dat carries no unique-to-
     * base-type link either. Shown under the item's name, same as the game's own
     * unique tooltip. Absent for anything that isn't a unique, or an unsynced one.
     */
    baseType?: string | null;
    /** Whether a weapon base/unique is two-handed (fills the off-hand). */
    twoHanded?: boolean;
    /**
     * A crop rect into a sprite atlas, used when the reference has no single-file
     * icon (notable passives, whose art lives only in the tree atlas). Null otherwise.
     */
    sprite?: ReferenceSprite | null;
    /** A notable or keystone as tooltip-core draws its tooltip. Absent for anything else. */
    node?: TooltipNode;
    /**
     * What tooltip-core draws a gem's tooltip from: the gem-extractor's own entries, the
     * gem without the fields the server leaves out. Absent for anything else.
     */
    gem?: Omit<Gem, 'nameTemplate' | 'color' | 'maxLevel'> | null;
    scaling?: GemScaling | null;
    requirement?: TooltipGemRequirement | null;
    /**
     * A base type's own defensive stats (GGPK `ArmourTypes`/`ShieldTypes`) - which of
     * Armour/Evasion/Energy Shield/Block it actually carries, each 0 when the base
     * doesn't have that defence type. Null/absent for a base GGPK has no defensive row
     * for (weapons, jewellery, ...), or for a unique with no synced base type yet -
     * .dat itself has no unique-to-base-type link, but a unique's own synced base name
     * (see `baseType` above) is a real GGPK base, so its stats resolve the same way.
     */
    armour?: ReferenceArmour | null;
    /**
     * A base type's own offensive stats (GGPK `WeaponTypes`, raw units - see
     * {@link ReferenceWeapon}). Null/absent for anything without a weapon row:
     * armour, jewellery, and caster weapons (sceptres/wands/staves). For a unique
     * weapon this resolves through its synced base type, same as `armour` above.
     */
    weapon?: ReferenceWeapon | null;
    /** The Spirit the base grants (GGPK `ItemSpirit`) - non-zero only on sceptres. */
    spirit?: number;
    /** A base's or unique's GGPK item class (e.g. "Warstaff"): which of a socketed rune's lines apply. */
    itemClass?: string | null;
    /** A rune/soul core's level requirement, or null when it has none. Absent for anything that isn't a rune. */
    levelRequirement?: number | null;
    /**
     * What tooltip-core draws a base's or a unique's item tooltip from: the base's item-extractor entry (a unique's own
     * without a synced base), with what item-core and the paper doll read of the base (absent on data from before
     * item-extractor 1.5).
     */
    item?: (TooltipItem & Partial<ReferenceItemBase>) | null;
    /** A base's implicits' mods by `Mods.Id`, as tooltip-core reads them. */
    implicitMods?: Record<string, TooltipMod>;
    /** What tooltip-core draws a rune's (soul core's, idol's) tooltip from: the rune-extractor's own entry. Absent for anything else. */
    augment?: (TooltipAugment & Partial<CoreAugment & DollAugment>) | null;
}

/** What item-core and the paper doll read of a base beside its tooltip, as the server's `ItemCatalog::coreFields` gives it. */
export type ReferenceItemBase = Omit<
    CoreBase & DollItem,
    'implicits' | 'icon' | 'twoHanded' | 'rarity' | 'tags'
> & {
    twoHanded: boolean;
    rarities: ItemRarity[] | null;
};

/** A base type's own defensive stats, mirroring the server's `IconResolver::itemArmour`. */
export interface ReferenceArmour {
    armour: number;
    evasion: number;
    energyShield: number;
    ward: number;
    block: number;
}

/**
 * A weapon base's own offensive stats, mirroring the server's `ItemCatalog::weapon`.
 * Raw GGPK units: `critical` is crit chance x 100 (500 = 5.00%), `attackTime` and
 * `reloadTime` are milliseconds, `rangeMax` is tenths of a metre, and the damage
 * range is physical only (elemental damage exists solely through local mods).
 */
export interface ReferenceWeapon {
    damageMin: number;
    damageMax: number;
    critical: number;
    attackTime: number;
    rangeMax: number;
    reloadTime: number;
}

/**
 * One of a unique's synced mod lines, structured - mirrors the server's `UniqueModLine`.
 * `key` is the template with every ranged number blanked to `#` (stable identity, used to
 * key a stored rolled value); `rolls` is empty for flavour text with nothing to roll.
 */
export interface UniqueModLine {
    key: string;
    template: string;
    rolls: { min: number; max: number }[];
    /**
     * PoB's variant tags on the line: which of the unique's variants, versions and
     * variant groups it belongs to (see `uniqueVariants.ts`). Absent on a line every
     * variant shares.
     */
    variants?: number[];
    versions?: number[];
    groups?: number[];
}

/** A rect within a sprite atlas sheet, enough to crop one icon out with CSS. */
export interface ReferenceSprite {
    /** Atlas sheet URL (version-stamped at render time). */
    url: string;
    x: number;
    y: number;
    w: number;
    h: number;
    sheetW: number;
    sheetH: number;
}

/** Resolved references keyed by "type:id". */
export type ReferenceMap = Record<string, PlanReference>;

export function refKey(type: string, id: string): string {
    return `${type}:${id}`;
}

/**
 * Every distinct reference token ({type, id}) found across the given texts. The
 * editor uses this to resolve tokens to live catalogue data - only the token (id)
 * is ever stored; icon/tooltip/flavour are always fetched fresh, never persisted.
 */
export function collectTokens(
    texts: string[],
): Array<{ type: RefType; id: string }> {
    const seen = new Set<string>();
    const tokens: Array<{ type: RefType; id: string }> = [];

    for (const text of texts) {
        const regex = tokenRegex();
        let match: RegExpExecArray | null;

        while ((match = regex.exec(text)) !== null) {
            const type = match[1] as RefType;
            const id = match[2];
            const key = refKey(type, id);

            if (!seen.has(key)) {
                seen.add(key);
                tokens.push({ type, id });
            }
        }
    }

    return tokens;
}

/** Source for the token pattern; callers build their own RegExp (own lastIndex). */
const TOKEN_SOURCE =
    '\\{\\{(gem|rune|unique|notable):([^|{}]+)\\|([^{}]*)\\}\\}';

export function tokenRegex(): RegExp {
    return new RegExp(TOKEN_SOURCE, 'g');
}

export function formatToken(ref: {
    type: string;
    id: string;
    name: string;
}): string {
    return `{{${ref.type}:${ref.id}|${ref.name}}}`;
}

/**
 * Insert a reference token over a textarea's selection, returning the new value and
 * where the caret should land (just after the token).
 */
export function insertToken(
    text: string,
    selectionStart: number,
    selectionEnd: number,
    ref: { type: string; id: string; name: string },
): { text: string; caret: number } {
    const token = formatToken(ref);
    const next =
        text.slice(0, selectionStart) + token + text.slice(selectionEnd);

    return { text: next, caret: selectionStart + token.length };
}

/** A minimal mdast/unist node shape - enough to walk and rewrite text nodes. */
interface MdNode {
    type: string;
    value?: string;
    children?: MdNode[];
    data?: unknown;
}

/**
 * A remark plugin that turns reference tokens inside text into custom `ref-chip`
 * inline elements (via `data.hName`/`hProperties`, so they survive mdast→hast and
 * map to a React component). Everything else stays plain Markdown.
 */
export function remarkRefTokens() {
    return (tree: MdNode): void => walk(tree);
}

function walk(node: MdNode): void {
    if (!Array.isArray(node.children)) {
        return;
    }

    const next: MdNode[] = [];

    for (const child of node.children) {
        if (
            child.type === 'text' &&
            typeof child.value === 'string' &&
            child.value.includes('{{')
        ) {
            next.push(...splitTokens(child.value));
        } else {
            walk(child);
            next.push(child);
        }
    }

    node.children = next;
}

function splitTokens(value: string): MdNode[] {
    const nodes: MdNode[] = [];
    const regex = tokenRegex();
    let lastIndex = 0;
    let match: RegExpExecArray | null;

    while ((match = regex.exec(value)) !== null) {
        if (match.index > lastIndex) {
            nodes.push({
                type: 'text',
                value: value.slice(lastIndex, match.index),
            });
        }

        const [, type, id, name] = match;
        nodes.push({
            type: 'refChip',
            data: {
                hName: 'ref-chip',
                hProperties: { reftype: type, refid: id, refname: name },
            },
            children: [],
        });

        lastIndex = match.index + match[0].length;
    }

    if (lastIndex < value.length) {
        nodes.push({ type: 'text', value: value.slice(lastIndex) });
    }

    return nodes;
}
