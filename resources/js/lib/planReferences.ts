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
import type { UniqueVariantModel } from '@/lib/uniqueVariants';

export type RefType = 'gem' | 'rune' | 'unique' | 'notable' | 'base';

/**
 * The fixed art a gem tooltip is drawn with, as Path of Building draws it (web
 * paths; null when the release doesn't ship a piece).
 */
export interface GemTooltipArt {
    /** The title bar - a lineage support has its own. */
    title: string | null;
    /** The line between tooltip sections. */
    separator: string | null;
    /** The band behind every other stat line. */
    statLineBg: string | null;
}

export interface PlanReference {
    type: RefType;
    id: string;
    name: string;
    icon?: string | null;
    category?: string | null;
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
    /** A notable's name and stat lines with the game's keyword links, where it has any. */
    nameMarkup?: string | null;
    statsMarkup?: string[] | null;
    /** The short names of the items that anoint a notable ("Ire"). */
    recipe?: string[];
    /**
     * A gem's hover-art background (the game's own SmartHover/GemHoverImage art,
     * painted behind the tooltip header), or the game's generic art for a gem
     * without its own. Absent for anything that isn't a gem.
     */
    hoverImage?: string | null;
    /** The art a gem's tooltip is drawn with. Absent for anything that isn't a gem. */
    tooltipArt?: GemTooltipArt | null;
    /** A support's families ("Seal"), which don't stack on one skill. Absent for anything that isn't a gem. */
    families?: string[];
    /** The weapons a gem's skill needs ("One Hand Mace, Two Hand Mace"); null for any weapon. */
    weaponRequirement?: string | null;
    /** A gem's tier ("Tier: 5"); null when it has none or is a lineage gem. */
    tier?: number | null;
    /** A gem's per-level tooltip scaling (cost, cast time, crit, stat lines, quality). Absent for anything that isn't a gem. */
    scaling?: GemScaling | null;
    /**
     * A gem's level/attribute requirement range, as the game's own tooltip shows it -
     * the first through the last level of its requirement curve. `str`/`dex`/`int` are null when the gem
     * never needs that attribute (weight 0 throughout), matching the in-game
     * "Requires:" line, which omits an attribute the gem doesn't need. Absent for
     * anything that isn't a gem.
     */
    requires?: GemRequires | null;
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
    /** A rune/soul core's level requirement, or null when it has none. Absent for anything that isn't a rune. */
    levelRequirement?: number | null;
}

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

/** Per-level tooltip scaling for a gem, mirroring the server's `IconResolver::gemScaling`. */
/** What a skill scales with level: the gem's own skill and every skill it grants share this shape. */
export interface GemSkillScaling {
    levels: GemScalingLevel[];
    qualityStats: GemScalingStat[];
    /** The stat lines across level 1 to the gem's max level, each changing number as "(low-high)"; absent for a skill with one level in reach (every support) and in older data. */
    range?: GemScalingRange;
    /** The quality bonus lines across quality 0 to 20 ("Chains +(0-2) times"); absent in older data. */
    qualityRange?: string[];
}

export interface GemScaling extends GemSkillScaling {
    name: string;
    /** The further skills the gem grants (Arcane Parry's Arcane Wave); absent in older data. */
    grantedSkills?: GemGrantedSkill[];
    /** The order the game lists the gem's skills in: 0 is the gem's own skill, k is `grantedSkills[k - 1]`. */
    displayOrder?: number[];
}

/** A further skill a gem grants besides its own. */
export interface GemGrantedSkill extends GemSkillScaling {
    id: string;
    /** Null for a granted support, which the game lists without a heading. */
    name: string | null;
    description: string | null;
    support: boolean;
    weaponRequirement: {
        id: string;
        itemClasses: string[];
        text: string;
    } | null;
}

/** Both ends of a value across a skill's level range; null ends where the skill has no such value. */
export interface GemRangeValue {
    from: number | null;
    to: number | null;
}

/** A skill's stat lines and header values across its level range, as the extractor renders them. */
export interface GemScalingRange {
    from: number;
    to: number;
    stats: string[];
    additionalStatSets?: {
        label: string;
        stats: string[];
        attackDamage?: GemRangeValue | null;
    }[];
    /** Each resource the skill costs, its text already in the game's words ("(8-81) Mana"). */
    costs?: { resource: string; from: number; to: number; text: string }[];
    cooldown?: GemRangeValue | null;
    storedUses?: GemRangeValue | null;
    reservation?: GemRangeValue | null;
    attackSpeed?: GemRangeValue | null;
    attackTime?: GemRangeValue | null;
    attackDamage?: GemRangeValue | null;
    spellCritChance?: GemRangeValue | null;
    attackCritChance?: GemRangeValue | null;
}

export interface GemScalingLevel {
    level: number;
    cost: number | null;
    castTime: number | null;
    cooldown: number | null;
    reservation: number | null;
    spellCritChance: number | null;
    attackCritChance: number | null;
    stats: GemScalingStat[];
    /** The gem's further labelled stat sets at this level (Ice Nova's "Cold-Infused"); absent in data extracted before they were exported. */
    additionalStatSets?: GemScalingStatSet[];
    /** What casting costs at this level, one entry per resource ("7 Mana", "6 Mana per second"); absent in older data. */
    costs?: GemCost[];
    /** A support's cost multiplier in percent (120 = 120%), null when it doesn't change costs. */
    costMultiplier?: number | null;
    /** A support's reservation multiplier in percent, null when it doesn't change reservation. */
    reservationMultiplier?: number | null;
    /** How many uses the skill stores against its cooldown; null where it has no cooldown. */
    storedUses?: number | null;
    /** The quality bonus lines at this level (quality 20); absent in older data. */
    qualityStats?: GemScalingStat[];
    /** The quality bonus lines at this level across quality 0 to 20; absent in older data. */
    qualityRange?: string[];
    /** An attack's speed against its weapon in percent ("80% of base"); null where the level has none. */
    attackSpeed?: number | null;
    /** An attack's fixed time in seconds; null where the level has none. */
    attackTime?: number | null;
    /** An attack's damage against its weapon in percent ("150% of base"); null where the level has none. */
    attackDamage?: number | null;
}

/** One resource a gem level costs: `amount` per use (per second for a per-second cost) and the game's own text for it. */
export interface GemCost {
    resource: string;
    amount: number;
    text: string;
}

/** One labelled extra stat set of a gem level, shown under its own heading in the tooltip. */
export interface GemScalingStatSet {
    label: string;
    stats: GemScalingStat[];
    /** The set's own attack damage in percent ("Collision" 131%); null where it has none. */
    attackDamage?: number | null;
}

/** One scaling stat line, already translated to text; `min`/`max` are the raw values a level-scaling slider needs. */
export interface GemScalingStat {
    text: string;
    min: number;
    max: number;
}

/** A gem's level/attribute requirement range, mirroring the server's `IconResolver::gemRequires`. */
export interface GemRequires {
    level: [number, number];
    str: [number, number] | null;
    dex: [number, number] | null;
    int: [number, number] | null;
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
