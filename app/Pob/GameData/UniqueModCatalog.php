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
     * What the id of every Vaal modifier has (UniqueMutatedVaal..., UniqueMutatedUnaffectedByBleed1):
     * what a page asks for them by, without the data. The tag tells whether one is.
     */
    public const string VAAL_ID = 'UniqueMutated';

    /** How many of a unique's modifiers a Vaal Cultivation Orb replaces at most. */
    public const int MAX_VAAL = 2;

    /** The tag of a Vaal modifier (mod-extractor's `isVaalUnique`). */
    public const string VAAL_TAG = 'mutatedunique_vaal';

    /**
     * Every mod, kept for the callers without a cache: each lookup would decode the files again.
     *
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $all = null;

    /** @var array<string, string>|null */
    private ?array $transformed = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $vaal = null;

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
     * The modifier a Vaal one is on the other hands, at the top of its range: that of Fists of
     * Stone for an ordinary one, the ordinary one for theirs. Null for one that has none.
     *
     * @return array{id: string, values: list<int|float>}|null
     */
    public function vaalTwin(string $id): ?array
    {
        $twin = $this->mods([$id])[$id]['transformedFrom'] ?? $this->transformed()[$id] ?? null;
        $record = $twin === null ? null : $this->mods([$twin])[$twin] ?? null;

        return $record === null ? null : ['id' => $twin, 'values' => array_column($record['rolls'], 'max')];
    }

    /**
     * The modifiers a Vaal Cultivation Orb puts on a unique, by id: those of Fists of Stone,
     * or those of any other item. Their lines have every range written, as a text gives them:
     * the data words a roll of -30 to 30 by its highest value alone.
     *
     * @return array<string, array<string, mixed>>
     */
    public function vaal(bool $isTransformed): array
    {
        $this->vaal ??= $this->store->remembered('vaal_mods', fn (): array => array_map(
            fn (array $mod): array => $this->withRollOrder(['stats' => self::rangedStats($mod)] + $mod),
            array_filter($this->store->load('ggpk/unique_mods.json'), self::isVaal(...)),
        ));

        return array_filter($this->vaal, static fn (array $mod): bool => is_string($mod['transformedFrom'] ?? null) === $isTransformed);
    }

    /**
     * @param  array<string, mixed>  $mod
     * @return list<string>
     */
    private static function rangedStats(array $mod): array
    {
        $roll = count($mod['rolls']) === 1 ? $mod['rolls'][0] : null;

        if (! isset($roll['displayMin'], $roll['displayMax']) || $roll['displayMin'] >= 0 || $roll['displayMax'] <= 0) {
            return $mod['stats'];
        }

        return array_values(array_map(static fn (string $line): string => str_contains($line, '(') ? $line : (string) preg_replace('/\d+(?:\.\d+)?/', "({$roll['displayMin']}-{$roll['displayMax']})", $line, 1), $mod['stats']));
    }

    /**
     * @param  array<string, mixed>  $mod
     */
    public static function isVaal(array $mod): bool
    {
        return in_array(self::VAAL_TAG, $mod['tagIds'] ?? [], true);
    }

    /**
     * A definition with the Vaal modifiers an item of it has among its lines, each after the
     * item's own modifier it follows. Those it replaced are the item's absent lines.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<array-key, mixed>  $itemMods  the item's `uniqueMods`, as stored or as posted
     * @return array<string, mixed>
     */
    public function withVaal(array $definition, array $itemMods): array
    {
        $own = array_flip(self::idsOf($definition));
        $explicits = array_values($definition['explicits'] ?? []);
        $previous = null;

        foreach ($itemMods as $mod) {
            $id = is_array($mod) && is_string($mod['id'] ?? null) ? $mod['id'] : '';

            if (! isset($own[$id])) {
                if (! str_contains($id, self::VAAL_ID) || ! self::isVaal($this->mods([$id])[$id] ?? [])) {
                    continue;
                }

                $after = $previous === null ? null : array_find_key(array_reverse($explicits, true), static fn (array $line): bool => ($line['id'] ?? null) === $previous);
                array_splice($explicits, $after === null ? 0 : $after + 1, 0, [['id' => $id]]);
                $own[$id] = true;
            }

            $previous = $id;
        }

        return ['explicits' => $explicits] + $definition;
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
