<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * How many of a unique jewel a passive tree may hold: the jewel's own limit in the game's
 * data, and the one the Historic jewels share, which the data does not give them.
 *
 * @phpstan-type JewelLimit array{group: string, count: int}
 */
final readonly class JewelLimits
{
    /** The base of the Historic jewels, and of them alone. */
    private const string HISTORIC_BASE = 'Metadata/Items/Jewels/JewelTimeless';

    /** What the Historic jewels count as together: "You can only have one Historic Jewel socketed." */
    private const string HISTORIC = 'Historic';

    public function __construct(private ItemCatalog $items) {}

    /**
     * The limit of a unique jewel by its id and its base's; `group` is what counts
     * towards it together. Null for a jewel without one.
     *
     * @return JewelLimit|null
     */
    public function of(string $unique, ?string $base): ?array
    {
        if ($base === self::HISTORIC_BASE) {
            return ['group' => self::HISTORIC, 'count' => 1];
        }

        $count = $this->items->jewelLimit($unique);

        return $count !== null ? ['group' => $unique, 'count' => $count] : null;
    }
}
