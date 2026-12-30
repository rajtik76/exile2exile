<?php

declare(strict_types=1);

namespace App\Pob;

/**
 * How far sanctifying takes the values of a rare item's modifiers: "multiply the values of an
 * items modifiers by a random value ranging from 78% to 122%". As item-core's `rangesOf`.
 */
final class Sanctified
{
    private const float LEAST = 0.78;

    private const float MOST = 1.22;

    /**
     * The rolls with their ranges as wide as sanctifying makes them, rounded out.
     *
     * @param  list<array{stat: string, min: int|float, max: int|float, ...}>  $rolls
     * @return list<array{stat: string, min: int, max: int, ...}>
     */
    public static function rolls(array $rolls): array
    {
        return array_map(static fn (array $roll): array => [
            ...$roll,
            'min' => (int) floor(min($roll['min'] * self::LEAST, $roll['min'] * self::MOST)),
            'max' => (int) ceil(max($roll['max'] * self::LEAST, $roll['max'] * self::MOST)),
        ], $rolls);
    }
}
