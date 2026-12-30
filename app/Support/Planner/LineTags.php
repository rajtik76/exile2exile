<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * The tags Path of Building's own text gives a line that is kept as text, by which it counts
 * items for some jewels. A modifier the data knows has
 * its tags there; a coin's, or one of a unique past those its definition has, is known by its text alone.
 */
final class LineTags
{
    public const int MAX_TAGS = 40;

    public const int MAX_LENGTH = 80;

    /**
     * The tags of a stored or posted line; none for one of a known modifier.
     *
     * @param  array<array-key, mixed>  $stat
     * @return array{tags?: list<string>}
     */
    public static function of(array $stat): array
    {
        $tags = is_array($stat['tags'] ?? null) && ($stat['modId'] ?? null) === null ? $stat['tags'] : [];
        $tags = array_values(array_filter($tags, static fn (mixed $tag): bool => is_string($tag) && strlen($tag) <= self::MAX_LENGTH && preg_match('/^\w+$/', $tag) === 1));

        return $tags === [] ? [] : ['tags' => array_slice($tags, 0, self::MAX_TAGS)];
    }
}
