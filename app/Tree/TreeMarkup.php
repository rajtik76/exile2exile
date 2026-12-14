<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Strips the game's markup from a tree node's name or stat line, as tree-core's
 * `normalizeGggTree` does for the frontend: `[Key|Shown]` -> `Shown`, `[Key]` ->
 * `Key`, `<tag>{text}` -> `text`.
 */
final class TreeMarkup
{
    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/<[^>]+>\{([^}]+)\}/', '$1', $text);

        return (string) preg_replace('/\[(?:[^|\]]*\|)?([^\]]+)\]/', '$1', $text);
    }

    /**
     * @param  array<mixed>  $lines
     * @return list<string>
     */
    public static function plainLines(array $lines): array
    {
        return array_values(array_map(
            self::plain(...),
            array_filter($lines, is_string(...)),
        ));
    }
}
