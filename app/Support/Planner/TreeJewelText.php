<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\GameData\UniqueLines;
use App\Pob\IconResolver;
use App\Support\Markdown\RolledMods;

/**
 * The lines a tree jewel shows, which it stores beside its item, kept in step with the item
 * where a conversion changes it.
 */
final class TreeJewelText
{
    /**
     * The jewel's lines with those the item no longer has replaced by its new ones, as they
     * are where one of the old lines is not found among them: they are worded some other way.
     *
     * @param  list<string>  $shown
     * @param  list<string>  $before  the item's lines before the change (see {@see lines})
     * @param  list<string>  $after
     * @return list<string>
     */
    public static function updated(array $shown, array $before, array $after): array
    {
        $gone = self::without($before, $after);

        if (self::without($gone, $shown) !== []) {
            return $shown;
        }

        // The new lines go where the first of the old ones was.
        $first = $gone === [] ? count($shown) : min(array_map(static fn (string $line): int => (int) array_search($line, $shown, true), $gone));

        return [
            ...array_slice($shown, 0, $first),
            ...self::without($after, $before),
            ...self::without(array_slice($shown, $first), $gone),
        ];
    }

    /**
     * The lines of an item's modifiers at their values.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public static function lines(array $item, IconResolver $icons): array
    {
        $item = PlanItemSchema::canonicalItem($item);

        if ($item === null) {
            return [];
        }

        $unique = ($item['base']['type'] ?? null) === 'unique' ? $icons->resolveReference('unique', $item['base']['id']) : null;
        $rolled = RolledMods::of([['jewel' => $item]], $icons);
        $modLines = static fn (array $line, array $mod): array => isset($line['shown']) ? [$line['shown']] : $rolled->lines($line, $mod, $item);
        [$definition, $mods] = [$unique['definition'] ?? null, $unique['uniqueMods'] ?? []];

        // No jewel grants a skill: no gem to name.
        return array_merge([], ...array_map(static fn (string $lines): array => explode("\n", $lines), [
            ...UniqueLines::text($definition, $mods, [], 'implicits', $item['picks'], $modLines, $item['absentLines'] ?? []),
            ...UniqueLines::text($definition, $mods, [], 'explicits', $item['picks'], $modLines, $item['absentLines'] ?? []),
            ...array_column($item['stats'], 'text'),
        ]));
    }

    /**
     * The lines `$others` does not have, each of those taking away one alike.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $others
     * @return list<string>
     */
    private static function without(array $lines, array $others): array
    {
        foreach ($others as $other) {
            $index = array_search($other, $lines, true);

            if ($index !== false) {
                unset($lines[$index]);
            }
        }

        return array_values($lines);
    }
}
