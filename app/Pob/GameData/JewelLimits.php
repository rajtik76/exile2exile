<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * How many of a unique jewel a passive tree may hold: the game's own limits by the jewel's
 * name (`jewel_limits.json`), and the one the Historic jewels share. Data from before the
 * file has no limits but that one.
 *
 * @phpstan-type JewelLimit array{group: string, count: int}
 */
final class JewelLimits
{
    /** The base of the Historic jewels, and of them alone. */
    private const string HISTORIC_BASE = 'Timeless Jewel';

    /** What the Historic jewels count as together: "You can only have one Historic Jewel socketed." */
    private const string HISTORIC = 'Historic';

    /** @var array<array-key, mixed>|null */
    private ?array $limits = null;

    public function __construct(private readonly GameDataStore $data) {}

    /**
     * The limit of a unique jewel by its shown name and its base; `group` is what counts
     * towards it together. Null for a jewel without one.
     *
     * @return JewelLimit|null
     */
    public function of(string $unique, ?string $base): ?array
    {
        if ($base === self::HISTORIC_BASE) {
            return ['group' => self::HISTORIC, 'count' => 1];
        }

        $this->limits ??= $this->data->load('ggpk/jewel_limits.json');
        $count = $this->limits[$unique] ?? null;

        return is_int($count) ? ['group' => $unique, 'count' => $count] : null;
    }
}
