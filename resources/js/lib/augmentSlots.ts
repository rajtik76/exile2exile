/**
 * Which of a socketed augment's lines apply to the item it sits in. The rune-extractor
 * maps each slot an effect line names to its item classes (`slotClasses`, from
 * `SoulCoreStatCategories.TargetItemClasses`) and to its category (`slotIds`, its
 * `Id`), but the game data leaves the broad categories without classes: those follow
 * Path of Building (`Export/Scripts/soulcores.lua` `classMap`, `Classes/Item.lua`
 * `GetSocketedAugmentTypes`), where a base with weapon stats is a martial weapon, a
 * base with armour stats is armour and a wand, staff or sceptre is a caster weapon.
 */

/** GGPK item classes of PoB's weapon bases (`base.weapon`). */
const MARTIAL_WEAPON_CLASSES = [
    'One Hand Axe',
    'Two Hand Axe',
    'Bow',
    'Claw',
    'Crossbow',
    'Dagger',
    'Flail',
    'One Hand Mace',
    'Two Hand Mace',
    'Spear',
    'One Hand Sword',
    'Two Hand Sword',
    'Talisman',
    'Warstaff',
];

/** GGPK item classes of PoB's armour bases (`base.armour`): shields and foci too. */
const ARMOUR_CLASSES = [
    'Body Armour',
    'Boots',
    'Gloves',
    'Helmet',
    'Focus',
    'Buckler',
    'Targe',
    'CrestShield',
    'TowerShield',
];

const CASTER_CLASSES = ['Wand', 'Staff', 'Sceptre'];

/**
 * The item classes a category covers beyond those the data lists for it, by its
 * `SoulCoreStatCategories.Id`. The two combined weapon categories list only their
 * caster classes in the data; PoB has no entry for `Martial Weapon Wand or Staff`,
 * so its martial part is read from its name.
 */
const BROAD_CATEGORY_CLASSES: Record<string, readonly string[]> = {
    All: [...MARTIAL_WEAPON_CLASSES, ...ARMOUR_CLASSES, ...CASTER_CLASSES],
    'Martial Weapon': MARTIAL_WEAPON_CLASSES,
    Armour: ARMOUR_CLASSES,
    'Martial Or Caster Weapon': MARTIAL_WEAPON_CLASSES,
    'Martial Weapon Wand or Staff': MARTIAL_WEAPON_CLASSES,
};

/** The slots of `slotClasses` an item of `itemClass` is, for tooltip-core's `socketed.slots`. */
export function augmentSlots(
    itemClass: string,
    slotClasses: Record<string, readonly string[]>,
    slotIds: Record<string, string>,
): string[] {
    return Object.entries(slotClasses)
        .filter(
            ([slot, classes]) =>
                classes.includes(itemClass) ||
                (BROAD_CATEGORY_CLASSES[slotIds[slot]]?.includes(itemClass) ??
                    false),
        )
        .map(([slot]) => slot);
}
