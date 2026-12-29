<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The mods a unique's definition names, as poe2-toolkit reads them (`data.mods`: rolls,
 * lines, levels): the uniques' own mods (`unique_mods.json`, mod-extractor's records) and
 * the bases' implicits a unique takes (`implicit_mods.json`). Cached per mod, so a
 * reference needing a handful never pulls the whole set out of the cache.
 */
final class UniqueModCatalog
{
    /**
     * Every mod, kept for the callers without a cache: each lookup would decode the files again.
     *
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $all = null;

    /** @var array<string, string>|null */
    private ?array $transformed = null;

    public function __construct(private readonly GameDataStore $store, private readonly StatLineFormats $formats) {}

    /**
     * The mods of the given ids that the data has, keyed by id. One whose lines show its
     * rolls in another order than it lists them says which in `rollOrder`.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    public function mods(array $ids): array
    {
        $mods = [];

        foreach (array_unique($ids) as $id) {
            $mod = $this->store->rememberedEntry('unique_mods', $id, fn (): array => $this->all ??= array_map($this->withRollOrder(...), [
                ...$this->store->load('ggpk/implicit_mods.json'),
                ...$this->store->load('ggpk/unique_mods.json'),
            ]));

            if (is_array($mod)) {
                $mods[$id] = $mod;
            }
        }

        return $mods;
    }

    /**
     * @param  array<string, mixed>  $mod
     * @return array<string, mixed>
     */
    private function withRollOrder(array $mod): array
    {
        $ranged = array_filter($mod['rolls'] ?? [], static fn (array $roll): bool => $roll['min'] !== $roll['max']);

        if (count($ranged) < 2) {
            return $mod;
        }

        $order = [];

        foreach ($mod['stats'] as $text) {
            $byStat = array_column(array_map(static fn (int $index, array $roll): array => [$roll['stat'], $index], array_keys($ranged), $ranged), 1, 0);
            $count = (int) preg_match_all('/\(-?[\d.]+--?[\d.]+\)/', $text);
            $stats = array_find($this->formats->statsShown($text), static fn (array $stats): bool => count($stats) === $count && array_diff($stats, array_keys($byStat)) === []);
            array_push($order, ...$stats === null
                ? array_slice(array_values(array_diff(array_keys($ranged), $order)), 0, $count)
                : array_map(static fn (string $stat): int => $byStat[$stat], $stats));
        }

        return $order === array_keys($ranged) || count(array_unique($order)) !== count($ranged) ? $mod : [...$mod, 'rollOrder' => $order];
    }

    /**
     * The mods of Fists of Stone by the id of the ordinary one each takes the place of
     * (mod-extractor's `transformedFrom`).
     *
     * @return array<string, string>
     */
    public function transformed(): array
    {
        return $this->transformed ??= $this->store->remembered('transformed_mods', fn (): array => array_flip(array_filter(
            array_map(static fn (array $mod): ?string => $mod['transformedFrom'] ?? null, $this->store->load('ggpk/unique_mods.json')),
            is_string(...),
        )));
    }

    /**
     * The mod ids a definition names, its implicits' and explicits'.
     *
     * @param  array<string, mixed>  $definition
     * @return list<string>
     */
    public static function idsOf(array $definition): array
    {
        $ids = [];

        foreach ([...$definition['implicits'] ?? [], ...$definition['explicits'] ?? []] as $line) {
            if (is_string($line['id'] ?? null)) {
                $ids[] = $line['id'];
            }
        }

        return array_values(array_unique($ids));
    }
}
