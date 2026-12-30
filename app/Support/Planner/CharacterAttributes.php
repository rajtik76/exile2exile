<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * A character's Strength, Dexterity and Intelligence, gear and tree counted in, as Path of
 * Building had them when the build was imported.
 *
 * @phpstan-type Attributes array{str: int, dex: int, int: int}
 */
final class CharacterAttributes
{
    /** Each by the name Path of Building saves it under. */
    public const array POB_STATS = ['str' => 'Str', 'dex' => 'Dex', 'int' => 'Int'];

    public const int MAX = 100000;

    /**
     * @return Attributes|null null where they are not known: no character has none of all three
     */
    public static function canonical(mixed $attributes): ?array
    {
        $of = static fn (string $key): int => is_array($attributes) && is_numeric($attributes[$key] ?? null)
            ? max(0, min(self::MAX, (int) $attributes[$key]))
            : 0;
        $kept = ['str' => $of('str'), 'dex' => $of('dex'), 'int' => $of('int')];

        return array_sum($kept) === 0 ? null : $kept;
    }
}
