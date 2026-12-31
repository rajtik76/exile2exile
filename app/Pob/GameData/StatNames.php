<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * What the game calls the values of a stat that picks something by its number: the skill of
 * Prism of Belief, the keystone of Flesh Crucible, the legacies of Mageblood, the affinities
 * of Pale Sovereign's Demand (`stat_names.json`, see tools/poe-data-extract/stat-names.mjs).
 */
final class StatNames
{
    /** @var array<array-key, mixed>|null */
    private ?array $names = null;

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * The names by value; none for any other stat, and in data from before the names.
     *
     * @return array<int, string>
     */
    public function of(string $stat): array
    {
        $this->names ??= $this->store->load('ggpk/stat_names.json');
        $names = [];

        foreach (is_array($this->names[$stat] ?? null) ? $this->names[$stat] : [] as $value => $name) {
            $names[(int) $value] = (string) $name;
        }

        return $names;
    }
}
