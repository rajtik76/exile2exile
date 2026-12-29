<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

/**
 * The tags of a modifier by those its item's text words. The game words no tag without a
 * display text, `defences` and `elemental_damage` among them, though a Catalyst and other
 * modifiers raise by both.
 */
final class WordedTags
{
    private const array DEFENCES = ['armour', 'evasion', 'energy_shield'];

    private const array ELEMENTAL_DAMAGE = ['elemental', 'damage'];

    /**
     * The tags with the unworded ones they imply: every modifier of the game with one of
     * the defences has `defences`, and `elemental_damage` is on just those with both of its words.
     *
     * @param  list<string>  $tags
     * @return list<string>
     */
    public static function withUnworded(array $tags): array
    {
        return array_values(array_unique([
            ...$tags,
            ...(array_intersect(self::DEFENCES, $tags) === [] ? [] : ['defences']),
            ...(array_diff(self::ELEMENTAL_DAMAGE, $tags) === [] ? ['elemental_damage'] : []),
        ]));
    }
}
