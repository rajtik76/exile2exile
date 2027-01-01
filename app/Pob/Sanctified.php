<?php

declare(strict_types=1);

namespace App\Pob;

/**
 * How far sanctifying takes the values of a rare item's modifiers: "multiply the values of an
 * items modifiers by a random value ranging from 78% to 122%". As item-core's `multipliedRange`.
 */
final class Sanctified
{
    private const float LEAST = 0.78;

    private const float MOST = 1.22;

    /**
     * The mod's rolls with their ranges as wide as sanctifying makes them, rounded out. A value
     * that stands for a name or a passive, which only its raw roll says, is no amount and keeps its range.
     *
     * @param  array{rolls: list<array{stat: string, min: int, max: int}>, rawRolls?: list<array{named?: bool, passive?: bool, ...}>|null, ...}  $mod
     * @return list<array{stat: string, min: int, max: int}>
     */
    public static function rolls(array $mod): array
    {
        return array_map(static function (array $roll, int $index) use ($mod): array {
            $raw = $mod['rawRolls'][$index] ?? [];

            if (($raw['named'] ?? false) || ($raw['passive'] ?? false)) {
                return $roll;
            }

            return [
                ...$roll,
                'min' => (int) floor(min($roll['min'] * self::LEAST, $roll['min'] * self::MOST)),
                'max' => (int) ceil(max($roll['max'] * self::LEAST, $roll['max'] * self::MOST)),
            ];
        }, $mod['rolls'], array_keys($mod['rolls']));
    }
}
