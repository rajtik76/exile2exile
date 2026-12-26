<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * Whether an off hand may hold an item beside its set's main hand: the server-side mirror
 * of paperdoll-core's rule, which follows Path of Building (`IsItemValidForSlot`,
 * `CalcSetup`). Beside a two-handed weapon nothing, but a quiver beside a bow and what a
 * passive or a worn item lets in (Giant's Blood, Lord of the Wilds, Instruments of Power,
 * Arcane Archery); beside a one-hand weapon or none, no quiver, and no one-hand weapon
 * beside a wand or a sceptre, but a sceptre beside any other than a sceptre, as the game
 * says. An item whose kind is not known is let through.
 *
 * @phpstan-type HandKind array{itemClass: ?string, inventoryType: ?string, twoHanded: bool}
 */
final class OffHandRule
{
    /** The two-handed classes Giant's Blood wields in one hand. */
    private const array GIANTS_BLOOD_CLASSES = ['Two Hand Sword', 'Two Hand Axe', 'Two Hand Mace'];

    /** The main hands beside which no one-hand weapon goes in the off hand. */
    private const array NO_WEAPON_BESIDE = ['Wand', 'Sceptre'];

    /** The stats of an item's mods that let an off hand in as a passive does (Treefingers, The Bringer of Rain). */
    private const array ITEM_RULES = [
        'can_wield_2h_axe_sword_mace_in_one_hand' => 'giantsBlood',
        'keystone_giants_blood' => 'giantsBlood',
    ];

    /**
     * The rules the mods of the worn items give, by the stats they roll.
     *
     * @param  list<string>  $stats
     * @return list<string>
     */
    public static function givenBy(array $stats): array
    {
        return array_values(array_unique(array_intersect_key(self::ITEM_RULES, array_flip($stats))));
    }

    /**
     * Why the off hand may not hold `$off` beside `$main`, or null when it may.
     *
     * @param  HandKind|null  $main  the main hand's item, null for an empty or unknown one
     * @param  HandKind|null  $off  the off hand's item, null for an unknown one
     * @param  list<string>  $rules  what lets an off hand in, by tree-core's names: the phase's passives', its items'
     */
    public static function problem(?array $main, ?array $off, bool $offIsUnique, array $rules): ?string
    {
        if ($off === null) {
            return null;
        }

        if ($main !== null && $main['twoHanded']) {
            return self::allowedBesideTwoHanded((string) $main['itemClass'], (string) $off['itemClass'], $offIsUnique, $rules)
                ? null
                : 'An off-hand cannot be used with a two-handed weapon.';
        }

        if ($off['itemClass'] === 'Quiver') {
            return 'A quiver goes only beside a bow.';
        }

        if ($off['itemClass'] === 'Sceptre') {
            return ($main['itemClass'] ?? null) === 'Sceptre' ? 'Two sceptres cannot be used together.' : null;
        }

        if ($off['inventoryType'] === 'Weapon' && in_array($main['itemClass'] ?? null, self::NO_WEAPON_BESIDE, true)) {
            return 'A weapon cannot be used in the off-hand beside a wand or a sceptre.';
        }

        return null;
    }

    /**
     * @param  list<string>  $rules
     */
    private static function allowedBesideTwoHanded(string $main, string $off, bool $offIsUnique, array $rules): bool
    {
        return ($main === 'Bow' && $off === 'Quiver')
            || (in_array('giantsBlood', $rules, true) && in_array($main, self::GIANTS_BLOOD_CLASSES, true) && $off !== 'Quiver')
            || (in_array('lordOfTheWilds', $rules, true) && $main === 'Talisman' && $off === 'Sceptre' && ! $offIsUnique)
            || (in_array('instrumentsOfPower', $rules, true) && $main === 'Staff' && $off === 'Focus')
            || (in_array('arcaneArchery', $rules, true) && $main === 'Bow' && $off === 'Wand');
    }
}
