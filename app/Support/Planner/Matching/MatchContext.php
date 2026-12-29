<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\ModCatalogue;

/**
 * The running state of one item's reverse-match: the affixes assigned so far, the
 * per-generation-type counts and the mutual-exclusion families already claimed.
 * Mutated in place as the matcher and the aggregate splitter place lines.
 */
final class MatchContext
{
    /**
     * The literal rendered line(s) are kept alongside the matched id/values, so the
     * caller can freeze a full snapshot instead of a live reference (see
     * {@see ModCatalogue::modSnapshot}). `shown` is the item's wording, `text` that of the roll.
     *
     * @var list<array{modId: string, values: list<int|float>, text: string, shown?: string}>
     */
    public array $stats = [];

    /** @var array<string, int> */
    public array $counts = ['prefix' => 0, 'suffix' => 0];

    /** @var list<string> */
    public array $families = [];

    /**
     * The lines a split explained whole beside its own, by wording and value: each still has
     * its turn, in a later split too, and would count twice. Gone once that turn comes.
     *
     * @var array<int, array{string, int|float}>
     */
    public array $explained = [];

    /**
     * Whether an item may have these many affixes: each type within its limit, and both
     * together within `total` where the item has one (a corrupted jewel).
     *
     * @param  array<string, int>  $counts
     * @param  array{prefix: int, suffix: int, total?: int}  $limits
     */
    public static function fits(array $counts, array $limits): bool
    {
        $prefixes = $counts['prefix'] ?? 0;
        $suffixes = $counts['suffix'] ?? 0;

        return $prefixes <= $limits['prefix'] && $suffixes <= $limits['suffix']
            && $prefixes + $suffixes <= ($limits['total'] ?? PHP_INT_MAX);
    }

    /**
     * Whether one more affix of the type fits.
     *
     * @param  array{prefix: int, suffix: int, total?: int}  $limits
     */
    public function takes(string $type, array $limits): bool
    {
        return self::fits([...$this->counts, $type => ($this->counts[$type] ?? 0) + 1], $limits);
    }
}
