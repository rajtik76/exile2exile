<?php

declare(strict_types=1);

namespace App\Filter;

/**
 * The name the filter's `Class` condition knows an equipment class by, per its GGPK id
 * (`ItemClasses.Id` => `ItemClasses.Name`). Only classes NeverSink's own filter names are
 * listed: the game rejects a whole filter over one name it does not know.
 */
final class ItemClassName
{
    private const array BY_ID = [
        'Amulet' => 'Amulets',
        'Belt' => 'Belts',
        'Body Armour' => 'Body Armours',
        'Boots' => 'Boots',
        'Bow' => 'Bows',
        'Buckler' => 'Bucklers',
        'CrestShield' => 'Crest Shields',
        'Crossbow' => 'Crossbows',
        'Dagger' => 'Daggers',
        'Focus' => 'Foci',
        'Gloves' => 'Gloves',
        'Helmet' => 'Helmets',
        'Jewel' => 'Jewels',
        'LifeFlask' => 'Life Flasks',
        'ManaFlask' => 'Mana Flasks',
        'One Hand Mace' => 'One Hand Maces',
        'One Hand Sword' => 'One Hand Swords',
        'Quiver' => 'Quivers',
        'Ring' => 'Rings',
        'Sceptre' => 'Sceptres',
        'Spear' => 'Spears',
        'Staff' => 'Staves',
        'Talisman' => 'Talismans',
        'Targe' => 'Targes',
        'TowerShield' => 'Tower Shields',
        'TrapTool' => 'Traps',
        'Two Hand Mace' => 'Two Hand Maces',
        'Two Hand Sword' => 'Two Hand Swords',
        'UtilityFlask' => 'Charms',
        'Wand' => 'Wands',
        'Warstaff' => 'Quarterstaves',
    ];

    public static function of(?string $classId): ?string
    {
        return self::BY_ID[$classId ?? ''] ?? null;
    }
}
