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

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * The mods of the given ids that the data has, keyed by id.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    public function mods(array $ids): array
    {
        $mods = [];

        foreach (array_unique($ids) as $id) {
            $mod = $this->store->rememberedEntry('unique_mods', $id, fn (): array => $this->all ??= [
                ...$this->store->load('ggpk/implicit_mods.json'),
                ...$this->store->load('ggpk/unique_mods.json'),
            ]);

            if (is_array($mod)) {
                $mods[$id] = self::inRadius($mod);
            }
        }

        return $mods;
    }

    /**
     * A mod a jewel gives to the passives in its radius (`radiusPassives`), its lines in the
     * game's sentence for them; any other mod as it is.
     *
     * @param  array<string, mixed>  $mod
     * @return array<string, mixed>
     */
    public static function inRadius(array $mod): array
    {
        $kind = ['small' => 'Small', 'notable' => 'Notable'][$mod['radiusPassives'] ?? ''] ?? null;

        if ($kind === null) {
            return $mod;
        }

        foreach (['stats', 'statsMarkup'] as $lines) {
            if (is_array($mod[$lines] ?? null)) {
                $mod[$lines] = array_map(static fn (string $line): string => "{$kind} Passive Skills in Radius also grant {$line}", $mod[$lines]);
            }
        }

        // The sentence is in the lines now: who draws them must not add it again.
        unset($mod['radiusPassives']);

        return $mod;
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
