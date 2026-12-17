<?php

declare(strict_types=1);

namespace App\Filter\Neversink;

use App\Filter\Action;
use App\Filter\StyleTheme;

/**
 * A {@see StyleTheme} whose looks are NeverSink's own, pulled from the loaded filter body by
 * {@see NeversinkStyleExtractor}. Each visual tier (1 = most important) maps to a NeverSink
 * block marker (e.g. `$type->currency $tier->s`); the actions returned are NeverSink's exact
 * styling lines, so an override block styled through this looks 1:1 like NeverSink.
 *
 * This is the seam that lets the existing economy / build-aware block builders emit their
 * overrides in NeverSink's visual language without knowing anything about it.
 */
final readonly class NeversinkStyleTheme implements StyleTheme
{
    /** Currency price tier (1 = dearest) to the NeverSink currency markers to style it like. */
    public const array CURRENCY_LADDER = [
        ['$type->currency $tier->s', '$type->currency $tier->a'],
        ['$type->currency $tier->a', '$type->currency $tier->b'],
        ['$type->currency $tier->b', '$type->currency $tier->c'],
        ['$type->currency $tier->c', '$type->currency $tier->d'],
        ['$type->currency $tier->d', '$type->currency $tier->e', '$type->currency $tier->c'],
    ];

    /** Unique price tier (1 = dearest) to the NeverSink unique markers to style it like. */
    public const array UNIQUE_LADDER = [
        ['$type->uniques $tier->t1'],
        ['$type->uniques $tier->t2', '$type->uniques $tier->t1'],
        ['$type->uniques $tier->t3', '$type->uniques $tier->t2'],
        ['$type->uniques $tier->t3', '$type->uniques $tier->t2'],
        ['$type->uniques $tier->t3', '$type->uniques $tier->t2'],
    ];

    /** Build-overlay visual tiers: wanted mods loudest, base upgrades a notch below. */
    public const array BUILD_LADDER = [
        ['$type->currency $tier->s', '$type->uniques $tier->t1'],
        ['$type->uniques $tier->t2', '$type->currency $tier->b'],
    ];

    /** Every ladder the filter generator styles through, by name. */
    public const array LADDERS = [
        'currency' => self::CURRENCY_LADDER,
        'unique' => self::UNIQUE_LADDER,
        'build' => self::BUILD_LADDER,
    ];

    public static function currency(NeversinkStyleExtractor $extractor): self
    {
        return new self($extractor, self::CURRENCY_LADDER);
    }

    public static function unique(NeversinkStyleExtractor $extractor): self
    {
        return new self($extractor, self::UNIQUE_LADDER);
    }

    public static function build(NeversinkStyleExtractor $extractor): self
    {
        return new self($extractor, self::BUILD_LADDER);
    }

    /**
     * @param  list<list<string>>  $markerLadder  per visual tier (index 0 = tier 1), the list
     *                                            of NeverSink markers to try, most-preferred
     *                                            first, falling back when a strictness level
     *                                            dropped the specific block.
     */
    public function __construct(
        private NeversinkStyleExtractor $extractor,
        private array $markerLadder,
    ) {}

    public function styleFor(int $tier): array
    {
        $index = max(1, min($tier, count($this->markerLadder))) - 1;

        /** @var list<Action> $style */
        $style = $this->extractor->firstStyle($this->markerLadder[$index] ?? []);

        return $style;
    }
}
