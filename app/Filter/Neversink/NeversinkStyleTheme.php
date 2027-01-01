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
    /** Price tier of a stackable (1 = dearest) to the NeverSink currency markers to style it like. */
    public const array CURRENCY_LADDER = [
        ['$type->currency $tier->s', '$type->currency $tier->a'],
        ['$type->currency $tier->a', '$type->currency $tier->b'],
    ];

    /** Unique price tier (1 = dearest) to the NeverSink unique markers to style it like. */
    public const array UNIQUE_LADDER = [
        ['$type->uniques $tier->t1'],
        ['$type->uniques $tier->t2', '$type->uniques $tier->t1'],
    ];

    /**
     * Build-overlay visual tiers, each the look NeverSink gives the same kind of drop: an
     * identified item with sought-after mods, then an unidentified rare of a high and of a low
     * tier. The jewellery markers, as the gear ones are missing from the strict files.
     */
    public const array BUILD_LADDER = [
        ['$type->exoticmods $tier->cmboots', '$type->exoticmods $tier->cmamulets'],
        ['$type->ut->rare $tier->j3a', '$type->ut->rare $tier->j4a'],
        ['$type->ut->rare $tier->j2a', '$type->ut->rare $tier->j3a'],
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
