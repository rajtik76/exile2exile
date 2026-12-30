<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * The minion picked of the several a planned skill summons, as Path of Building has it: its
 * `id` (`skillMinion`) and the number of its own skill (`skillMinionSkill`), the `calcs` ones
 * those of PoB's Calcs tab. Each stored only where given.
 *
 * @phpstan-type Minion array{id?: string, skill?: int, calcsId?: string, calcsSkill?: int}
 */
final class GemMinion
{
    public const int MAX_ID_LENGTH = 200;

    /** Most monsters a build lists as spectres, and as tamed beasts. */
    public const int MAX_MONSTERS = 200;

    /**
     * @return Minion
     */
    public static function canonical(mixed $minion): array
    {
        $values = [];

        foreach (['id', 'calcsId'] as $key) {
            if (self::isId($minion[$key] ?? null)) {
                $values[$key] = $minion[$key];
            }
        }

        foreach (['skill', 'calcsSkill'] as $key) {
            if (is_numeric($minion[$key] ?? null) && (int) $minion[$key] > 0) {
                $values[$key] = (int) $minion[$key];
            }
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    public static function canonicalMonsters(mixed $ids): array
    {
        return array_slice(array_values(array_unique(array_filter(is_array($ids) ? $ids : [], self::isId(...)))), 0, self::MAX_MONSTERS);
    }

    private static function isId(mixed $id): bool
    {
        return is_string($id) && $id !== '' && strlen($id) <= self::MAX_ID_LENGTH;
    }
}
