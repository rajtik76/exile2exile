<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * Labels that tell apart offered gems sharing a name and type (the weapon default
 * attacks, an item's or an ascendancy's copy of a gem), read from the gem-extractor's
 * `weaponPairs`, `weaponRequirement` and `origins`.
 */
final class GemVariants
{
    /**
     * `weaponPairs` hand values that hold no weapon class of their own.
     *
     * @var list<string>
     */
    private const array OPEN_HANDS = ['Any', 'Unarmed'];

    /**
     * A label per gem id, only for gems whose name and type another offered gem shares.
     * Each group takes the first way of labelling that gives every gem in it a different
     * label: by weapons, then by weapon requirement (every gem labelled), then by origin
     * (the gem a player gets as a gem left unlabelled), then by weapon requirement and
     * origin together (two Parry gems of the same swords). A group none tells apart gets
     * no labels.
     *
     * @param  array<string, array<string, mixed>>  $gems  gems.json keyed by gem id
     * @return array<string, string>
     */
    public static function labels(array $gems): array
    {
        $groups = [];

        foreach ($gems as $id => $gem) {
            if (GemCatalog::isObtainable($gem)) {
                $groups[($gem['name'] ?? '')."\0".GemCatalog::typeOf($gem)][(string) $id] = $gem;
            }
        }

        $labels = [];

        foreach ($groups as $group) {
            if (count($group) > 1) {
                $labels += self::groupLabels($group);
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, array<string, mixed>>  $group
     * @return array<string, string>
     */
    private static function groupLabels(array $group): array
    {
        $ways = [
            [self::handsLabel(...), false],
            [self::weaponLabel(...), false],
            [self::originLabel(...), true],
            [self::weaponAndOriginLabel(...), false],
        ];

        foreach ($ways as [$label, $allowsUnlabelled]) {
            $candidates = array_map($label, $group);
            $distinct = count(array_unique($candidates, SORT_REGULAR)) === count($candidates);

            if ($distinct && ($allowsUnlabelled || ! in_array(null, $candidates, true))) {
                return array_filter($candidates, is_string(...));
            }
        }

        return [];
    }

    /**
     * A weapon default attack by the weapons it is used with: both hands armed, a
     * main-hand weapon with the off hand left empty, or just the main-hand weapon.
     *
     * @param  array<string, mixed>  $gem
     */
    private static function handsLabel(array $gem): ?string
    {
        /** @var list<array{mainHand: string, offHand: string}> $pairs */
        $pairs = $gem['weaponPairs'] ?? [];
        $armed = array_values(array_filter(
            $pairs,
            fn (array $pair): bool => ! in_array($pair['mainHand'], self::OPEN_HANDS, true),
        ));

        if ($armed === []) {
            return null;
        }

        $dual = array_filter($pairs, fn (array $pair): bool => in_array($pair['offHand'], self::OPEN_HANDS, true)
            || in_array($pair['mainHand'], self::OPEN_HANDS, true)) === [];

        if ($dual) {
            return 'Dual wield';
        }

        $emptyOffHand = array_filter($armed, fn (array $pair): bool => $pair['offHand'] !== 'Unarmed') === [];

        return $emptyOffHand ? "{$armed[0]['mainHand']}, empty off hand" : $armed[0]['mainHand'];
    }

    /**
     * @param  array<string, mixed>  $gem
     */
    private static function weaponLabel(array $gem): ?string
    {
        $text = $gem['weaponRequirement']['text'] ?? null;

        return is_string($text) ? $text : null;
    }

    /**
     * The origin goes first: the picker cuts a long label at its end.
     *
     * @param  array<string, mixed>  $gem
     */
    private static function weaponAndOriginLabel(array $gem): ?string
    {
        $weapon = self::weaponLabel($gem);
        $origin = self::originLabel($gem);

        return $weapon === null || $origin === null ? $weapon : "{$origin}: {$weapon}";
    }

    /**
     * Where a copy that is no gem of its own comes from; a gem a player can get as a gem
     * takes none.
     *
     * @param  array<string, mixed>  $gem
     */
    private static function originLabel(array $gem): ?string
    {
        /** @var list<string> $origins */
        $origins = $gem['origins'] ?? [];

        return match (true) {
            in_array('passive', $origins, true) => 'Ascendancy',
            $origins === ['itemMod'] => 'Item modifier',
            $origins === ['itemBase'] => 'Item base',
            array_diff($origins, ['itemMod', 'itemBase']) === [] && $origins !== [] => 'Item',
            default => null,
        };
    }
}
