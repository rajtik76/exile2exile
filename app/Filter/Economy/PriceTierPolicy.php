<?php

declare(strict_types=1);

namespace App\Filter\Economy;

use InvalidArgumentException;

/**
 * Maps an item's price (in Divine Orbs) to a visual tier via an ascending ladder of
 * breakpoints. Tier 1 is the top (dearest); a price below the lowest breakpoint returns
 * null - "not valuable enough to surface". This is the algorithmic stand-in for
 * NeverSink's hand-maintained economy tierlists: the breakpoints are the whole policy, so
 * they can be tuned or swapped (a future percentile mode) without touching the generator.
 */
final readonly class PriceTierPolicy
{
    /**
     * @param  list<float>  $breakpoints  ascending Divine thresholds; index 0 is the floor
     */
    public function __construct(private array $breakpoints)
    {
        if ($breakpoints === []) {
            throw new InvalidArgumentException('A price tier policy needs at least one breakpoint.');
        }

        $sorted = $breakpoints;
        sort($sorted);

        if ($sorted !== $breakpoints) {
            throw new InvalidArgumentException('Price tier breakpoints must be in ascending order.');
        }
    }

    /**
     * A quarter of a Divine is worth a highlight, a whole one the loudest: NeverSink gives the
     * Divine Orb itself that look. In Divine, as Exalted loses its worth over a league.
     */
    public static function default(): self
    {
        return new self([0.25, 1.0]);
    }

    public function tierCount(): int
    {
        return count($this->breakpoints);
    }

    /**
     * The price at which an item reaches a given tier (1 = dearest). Used to work out how
     * large a stack of a cheaper currency must be for its total value to reach that tier.
     */
    public function floorFor(int $tier): float
    {
        $count = count($this->breakpoints);
        $index = $count - max(1, min($tier, $count));

        return $this->breakpoints[$index];
    }

    /**
     * The tier a price falls into: 1 (dearest) down to {@see tierCount()}, or null when it
     * sits below the floor. The highest breakpoint the price meets wins.
     */
    public function tierOf(float $price): ?int
    {
        $count = count($this->breakpoints);

        for ($index = $count - 1; $index >= 0; $index--) {
            if ($price >= $this->breakpoints[$index]) {
                return $count - $index;
            }
        }

        return null;
    }
}
