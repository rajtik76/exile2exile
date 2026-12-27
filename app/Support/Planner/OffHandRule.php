<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * Whether an off hand may hold an item beside its set's main hand: the server-side mirror
 * of paperdoll-core's `wornEquipment`. Beside a two-handed weapon nothing, but a quiver
 * beside a bow and what a passive or a worn item lets in (Giant's Blood, Lord of the
 * Wilds, Instruments of Power, Arcane Archery); alone, anything but a quiver; beside a
 * one-hand weapon what {@see pairProblem} says. An item whose kind is not known is let
 * through.
 *
 * @phpstan-type HandKind array{itemClass: ?string, inventoryType: ?string, twoHanded: bool}
 */
final class OffHandRule
{
    /** The two-handed classes Giant's Blood wields in one hand. */
    private const array GIANTS_BLOOD_CLASSES = ['Two Hand Sword', 'Two Hand Axe', 'Two Hand Mace'];

    /** The one-hand weapons that cannot be dual wielded: beside another weapon they go only with a sceptre. */
    private const array NOT_DUAL_WIELDED = ['Wand', 'Spear', 'Flail'];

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
            return self::allowedBesideTwoHanded($main, $off, $offIsUnique, $rules)
                ? null
                : 'An off-hand cannot be used with a two-handed weapon.';
        }

        if ($off['itemClass'] === 'Quiver') {
            return 'A quiver goes only beside a bow.';
        }

        return $main === null ? null : self::pairProblem($main, $off);
    }

    /**
     * Why the two do not go together (paperdoll-core's `goTogether`): a claw goes with a
     * claw only, a sceptre with any other weapon, two other weapons when both can be dual
     * wielded, a shield or a focus with any weapon but a claw.
     *
     * @param  HandKind  $main
     * @param  HandKind  $off
     */
    private static function pairProblem(array $main, array $off): ?string
    {
        $classes = [$main['itemClass'], $off['itemClass']];

        if (in_array('Claw', $classes, true)) {
            return $classes === ['Claw', 'Claw'] ? null : 'A claw goes only with another claw.';
        }

        if ($off['inventoryType'] !== 'Weapon') {
            return $off['itemClass'] === 'Quiver' ? 'A quiver goes only beside a bow.' : null;
        }

        if (in_array('Sceptre', $classes, true)) {
            return $classes === ['Sceptre', 'Sceptre'] ? 'Two sceptres cannot be used together.' : null;
        }

        return array_intersect($classes, self::NOT_DUAL_WIELDED) === []
            ? null
            : 'A wand, a spear or a flail goes beside no other weapon but a sceptre.';
    }

    /**
     * @param  HandKind  $main
     * @param  HandKind  $off
     * @param  list<string>  $rules
     */
    private static function allowedBesideTwoHanded(array $main, array $off, bool $offIsUnique, array $rules): bool
    {
        $kind = $main['itemClass'];
        $other = $off['itemClass'];

        return ($kind === 'Bow' && $other === 'Quiver')
            || (in_array('giantsBlood', $rules, true) && in_array($kind, self::GIANTS_BLOOD_CLASSES, true) && self::pairProblem($main, $off) === null)
            || (in_array('lordOfTheWilds', $rules, true) && $kind === 'Talisman' && $other === 'Sceptre' && ! $offIsUnique)
            || (in_array('instrumentsOfPower', $rules, true) && $kind === 'Staff' && $other === 'Focus')
            || (in_array('arcaneArchery', $rules, true) && $kind === 'Bow' && $other === 'Wand');
    }
}
