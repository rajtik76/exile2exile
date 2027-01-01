import { fixedLevel } from '@poe2-toolkit/gem-core';
import type { LimitedGem } from '@poe2-toolkit/gem-core';
import type { Tooltip } from '@poe2-toolkit/tooltip-core';
import { plainText } from '@poe2-toolkit/tree-core';
import { INSTILLED } from '@/lib/itemTooltip';
import type { PlanReference } from '@/lib/planReferences';
import { WEAPON_SET_SLOTS, WEAPON_SETS } from '@/types/planner';
import type {
    ItemPlan,
    ItemSlot,
    PlanGroup,
    WeaponSetNumber,
} from '@/types/planner';

/**
 * The levels a phase's items, jewels and passives add to its skills ("+3 to Level of all
 * Spell Skills"), and which of them a skill gets: by the rules of Path of Building.
 */

type Attribute = 'str' | 'dex' | 'int';

/** One such line: how many levels, and the skills it names. */
export interface SkillLevelBonus {
    levels: number;
    /** What each skill it applies to has to be ("Fire", "Spell"), or the name of one; empty for all. */
    of: string;
    /** The attribute the gem has to require. */
    attribute?: Attribute;
}

/** A passive that adds levels, as the server lists them (`App\Tree\TreeIndex::skillLevelPassives`). */
export interface SkillLevelPassive {
    skill: number;
    name: string;
    stats: string[];
    /** A variant node's effects, the first of them the one it has until one is picked. */
    options: { effect: number; stats: string[] }[];
}

const LINE =
    /^([+-]\d+) to Level of (?:all )?(.*?) ?(?:Skill Gems|Skills|Gems)(?: with an? (Strength|Dexterity|Intelligence) requirement)?$/;

const ATTRIBUTES: Readonly<Record<string, Attribute>> = {
    Strength: 'str',
    Dexterity: 'dex',
    Intelligence: 'int',
};

const ELEMENTS = ['Fire', 'Cold', 'Lightning'];

/** The bonuses among stat lines; every other line is left out. */
export function skillLevelBonuses(lines: readonly string[]): SkillLevelBonus[] {
    return lines.flatMap((text) =>
        text.split('\n').flatMap((line) => {
            const match = LINE.exec(plainText(line).trim());

            if (!match) {
                return [];
            }

            const [, levels, of, attribute] = match;

            return {
                levels: Number(levels),
                of,
                ...(attribute && { attribute: ATTRIBUTES[attribute] }),
            };
        }),
    );
}

/** A tooltip's lines as plain text. */
export function tooltipLines({ sections }: Tooltip): string[] {
    return sections.flat().map((line) =>
        line
            .filter(({ edge }) => edge === undefined)
            .map(({ text }) => text)
            .join(''),
    );
}

/** Whether the group has a gem whose own level is known: only to one can levels be added. */
export function hasOwnLevel({ gems }: { gems: readonly ItemSlot[] }): boolean {
    return gems.some(({ level }) => level !== undefined);
}

/** The weapon set shown until one is picked: the first that holds a weapon. */
export function firstWeaponSet(
    slots: Readonly<Record<string, ItemPlan>>,
): WeaponSetNumber {
    return (
        WEAPON_SETS.find((set) =>
            WEAPON_SET_SLOTS[set].some(({ key }) => key in slots),
        ) ?? 1
    );
}

/** The phase's items that count with the weapon set: all but the weapons of the others. */
export function countedItems(
    slots: Readonly<Record<string, ItemPlan>>,
    weaponSet: WeaponSetNumber,
): ItemPlan[] {
    const others = new Set(
        WEAPON_SETS.filter((set) => set !== weaponSet).flatMap((set) =>
            WEAPON_SET_SLOTS[set].map(({ key }) => key),
        ),
    );

    return Object.entries(slots).flatMap(([key, item]) =>
        others.has(key) ? [] : [item],
    );
}

/**
 * The stat lines of the phase's passives that add levels: those allocated for the weapon
 * set, those its amulet is instilled with and those a jewel allocates, each once.
 */
export function passiveLevelLines(
    passives: readonly SkillLevelPassive[],
    { allocation }: Pick<PlanGroup, 'allocation'>,
    items: readonly ItemPlan[],
    weaponSet: WeaponSetNumber,
): string[] {
    const active = activeNodes(allocation, weaponSet);
    const instilled = items.flatMap(({ enchants = [] }) =>
        enchants.flatMap(({ id, values }) =>
            id.startsWith(INSTILLED) ? values : [],
        ),
    );
    // An older plan has what its amulet is instilled with as text.
    const lines = new Set([
        ...jewelLines({ allocation }, weaponSet),
        ...items.flatMap(({ stats }) =>
            stats.flatMap(({ text }) => text.split('\n')),
        ),
    ]);

    return passives
        .filter(
            ({ skill, name }) =>
                active.has(skill) ||
                instilled.includes(skill) ||
                lines.has(`Allocates ${name}`),
        )
        .flatMap(({ skill, stats, options }) => {
            const pick = allocation?.variantChoices?.[skill];
            const option =
                options.find(({ effect }) => effect === pick) ?? options[0];

            return option ? option.stats : stats;
        });
}

/** The lines of the jewels in the phase's allocated sockets. */
export function jewelLines(
    { allocation }: Pick<PlanGroup, 'allocation'>,
    weaponSet: WeaponSetNumber,
): string[] {
    const active = activeNodes(allocation, weaponSet);

    return Object.entries(allocation?.jewels ?? {}).flatMap(([node, jewel]) =>
        active.has(Number(node)) ? jewel.mods : [],
    );
}

/** The nodes that count with the weapon set: all but those of another one. */
function activeNodes(
    allocation: PlanGroup['allocation'],
    weaponSet: WeaponSetNumber,
): ReadonlySet<number> {
    return new Set(
        (allocation?.allocated ?? []).filter(
            (node) =>
                (allocation?.weaponSets?.[node] ?? weaponSet) === weaponSet,
        ),
    );
}

/** Whether the bonus is for this gem's skill. */
function appliesTo(
    { of, attribute }: SkillLevelBonus,
    gem: NonNullable<PlanReference['gem']>,
    corrupted: boolean,
): boolean {
    if (attribute !== undefined && !(gem.req?.[attribute] > 0)) {
        return false;
    }

    return (
        of === '' ||
        of === gem.name ||
        of.split(' ').every((word) => {
            if (word === 'Corrupted') {
                return corrupted;
            }

            return word === 'Elemental'
                ? ELEMENTS.some((element) => gem.tags.includes(element))
                : gem.tags.includes(word);
        })
    );
}

/**
 * The levels the bonuses add to a planned gem, held to the levels its skill has data of,
 * but for a gem of one fixed level: its tooltip lists them, its values stay. 0 for a support,
 * a gem without a level given and a skill of a single level the data does not call fixed (an
 * older era's).
 */
export function levelFromGlobalModifiers(
    { level, corrupted = false, levelFromCorruption = 0 }: ItemSlot,
    reference: PlanReference | undefined,
    bonuses: readonly SkillLevelBonus[],
): number {
    const gem = reference?.gem;
    const levels = (reference?.scaling?.levels ?? []).map(
        (entry) => entry.level,
    );

    if (
        !gem ||
        gem.kind === 'support' ||
        level === undefined ||
        levels.length === 0
    ) {
        return 0;
    }

    const own = level + (corrupted ? levelFromCorruption : 0);
    const added = bonuses
        .filter((bonus) => appliesTo(bonus, gem, corrupted))
        .reduce((sum, bonus) => sum + bonus.levels, 0);

    if (levels.length === 1) {
        const limits: Partial<LimitedGem> = gem;

        return fixedLevel(limits) === undefined ? 0 : added;
    }

    return (
        Math.min(
            Math.max(own + added, Math.min(...levels)),
            Math.max(own, ...levels),
        ) - own
    );
}
