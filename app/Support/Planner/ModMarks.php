<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * What an item knows of an explicit modifier on it and no data does (poe2-toolkit's
 * `ModMarks`): that it is fractured, crafted or was revealed by a desecration. A mark is
 * stored only where it is set. Which marks an item may have is poe2-toolkit's rule, checked
 * as the editor puts the item together: a real item an import brings is stored as it is.
 *
 * @phpstan-type Marks array{fractured?: true, crafted?: true, desecrated?: true}
 */
final class ModMarks
{
    /** @var list<string> */
    public const array KINDS = ['fractured', 'crafted', 'desecrated'];

    /**
     * The marks of a stored or posted modifier.
     *
     * @param  array<array-key, mixed>  $mod
     * @return Marks
     */
    public static function of(array $mod): array
    {
        return [
            ...(empty($mod['fractured']) ? [] : ['fractured' => true]),
            ...(empty($mod['crafted']) ? [] : ['crafted' => true]),
            ...(empty($mod['desecrated']) ? [] : ['desecrated' => true]),
        ];
    }

    /**
     * The marks of a modifier by the lines it was read off, those every one of them has. The
     * lines are taken off `$byLine`: of two worded alike, one may be marked alone.
     *
     * @param  array<string, list<list<string>>>  $byLine  the marks an item's text gives each line, by its text
     * @param  list<string>  $lines
     * @return Marks
     */
    public static function takeOfLines(array &$byLine, array $lines): array
    {
        $marks = [];

        foreach ($lines as $line) {
            $marks[] = isset($byLine[$line]) ? (array_shift($byLine[$line]) ?? []) : [];
        }

        return $marks === [] ? [] : self::of(array_fill_keys(array_intersect(self::KINDS, ...$marks), true));
    }
}
