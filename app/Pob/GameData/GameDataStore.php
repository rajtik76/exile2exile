<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Shared access to the vendored GGPK-derived data files: JSON loading, icon web-path
 * mapping and the cross-request cache the derived catalogue indices are built into.
 */
final readonly class GameDataStore
{
    /**
     * Public web base for locally vendored icons (mirrors the Art/** tree from the GGPK).
     */
    private const string ICON_WEB_BASE = '/icons/poe2';

    /**
     * Derived-index cache schema. Bump when an index's SHAPE changes (not its data),
     * so a deploy busts caches the old code populated even though the game data - and
     * thus the data version - is unchanged. v2: notables carry a `keystone` flag. v3:
     * gems carry `hoverImage`, plus the new `gem_scaling` index. v4: items carry
     * `armour` (base defensive stats from GGPK `ArmourTypes`/`ShieldTypes`). v5: gems
     * carry `requires` (the level/attribute range, capped at the character level cap,
     * plus the new `gem_requirements` index). v7: art fields are the vendored PNG paths
     * as written by the extractor, gems carry `itemArt` and `lineage`. v8: notables
     * carry their keyword markup, flavour text and anointment recipe. v9: gems carry
     * the extractor's own entry for tooltip-core in place of the tooltip's own fields,
     * notables their ascendancy id. v10: that gem entry's art is the web path of a
     * shipped file (an era's own icon base included) or null. v11: runes carry the
     * rune-extractor's own entry for tooltip-core and no longer prefix bonded effects.
     * v12: tower shields, crest shields and targes carry the Shield category. v13: the
     * tooltip gem entry carries `skillTypes` and `supportRule`. v14: it carries
     * `supportRequirement`. v15: it carries `req`. v16: gems carry
     * `offered`. v17: gems carry `variant`. v18: items carry the tooltip-core item and
     * their implicits' mods. v19: the tooltip item carries `flask` and `grantedSkills`. v20: and `tags`, `modDomain`. v21: no `modDomain`. v22: trap tools carry the Trap category. v23: categories are item-extractor's `gearCategory`. v24: an unknown implicit id is left out. v25: the tooltip item carries item-core's and the paper doll's base fields.  v26: the uniques are poe2-toolkit definitions, their mods cached per id. v27: the tooltip item carries its base's rows (baseVariants) and modDomain. v28: and a unique's art variants. v32: items carry `canBeCorrupted`, jewellery no
     * desecration tag; a gem's `type` is `active`, `support` or `meta`. v33: notables
     * carry the node they sit on and include the ones that replace another. v34: the
     * tooltip gem entry carries `type`, `origins`, `maxSupportSockets` and `socketArt`. v35: and
     * `ascendancies`. v38: and `minLevel`, `maxLevel` and `maxQuality`; the tooltip item carries `canBeTwiceCorrupted`. v39: and
     * `canBeFractured`, `limit` and `origin`; notables carry `passive`; implicits' mods `tagIds` and
     * their rolls' flags, items `unmodifiable`. v41: a base's rows their own `dropLevel`.
     */
    public const string CACHE_SCHEMA = 'v41';

    /**
     * The derived catalogue indices are built from multi-MB GGPK JSON. When a cache is
     * given (the container binding passes one, keyed by the data version) each index
     * is built once and reused across requests, so a reference search / resolve no
     * longer re-parses the source every time. Container-free callers (unit tests, the
     * import path) pass no cache and simply build in-process.
     */
    public function __construct(
        private ?Cache $cache = null,
        private string $dataVersion = 'dev',
        private ?Filesystem $disk = null,
        private string $iconWebBase = self::ICON_WEB_BASE,
    ) {}

    /**
     * Build a derived index once, caching it across requests (keyed by the data
     * version) when a cache is available; otherwise build in-process every call. Kept
     * forever unless `$seconds` is given, which a key made of user input needs.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $build
     * @return TValue
     */
    public function remembered(string $key, Closure $build, ?int $seconds = null): mixed
    {
        if ($this->cache === null) {
            return $build();
        }

        return $this->cache->remember("icons.{$key}:{$this->dataVersion}:".self::CACHE_SCHEMA, $seconds, $build);
    }

    /**
     * One entry of a large derived index, cached per entry rather than as one blob, so a
     * request needing a single gem never pulls the whole index out of the cache (the gem
     * scaling index alone unpacks to ~60 MB). On the first miss the index is built once
     * and written out entry by entry, then marked complete: from then on a missing entry
     * means an unknown id, answered without rebuilding. Without a cache, the entry is
     * read straight from `$build`, which the caller memoises.
     *
     * @template TValue
     *
     * @param  Closure(): array<string, TValue>  $build
     * @return TValue|null
     */
    public function rememberedEntry(string $key, string $id, Closure $build): mixed
    {
        if ($this->cache === null) {
            return $build()[$id] ?? null;
        }

        $version = "{$this->dataVersion}:".self::CACHE_SCHEMA;
        $entryKey = static fn (string $entryId): string => "icons.{$key}.entry:{$version}:{$entryId}";

        $entry = $this->cache->get($entryKey($id));

        if ($entry !== null || $this->cache->has("icons.{$key}.split:{$version}")) {
            return $entry;
        }

        $index = $build();
        $entries = [];

        foreach ($index as $entryId => $value) {
            $entries[$entryKey((string) $entryId)] = $value;
        }

        $this->cache->putMany($entries);
        $this->cache->forever("icons.{$key}.split:{$version}", true);

        return $index[$id] ?? null;
    }

    /**
     * Map an Art/** relative path to its web path, but only if the file is vendored.
     */
    public function webPathIfPresent(?string $relative): ?string
    {
        if ($relative === null) {
            return null;
        }

        return $this->disk()->exists('public/icons/poe2/'.$relative)
            ? $this->iconWebBase.'/'.$relative
            : null;
    }

    /**
     * @return array<array-key, array<string, mixed>>
     */
    public function load(string $file): array
    {
        return $this->loadJson('resources/poe2/'.$file);
    }

    /**
     * Decode a JSON file addressed relative to the project root (unlike {@see load},
     * which is scoped to the vendored `resources/poe2` data dir).
     *
     * @return array<array-key, mixed>
     */
    public function loadJson(string $relative): array
    {
        $disk = $this->disk();

        if (! $disk->exists($relative)) {
            return [];
        }

        $decoded = json_decode((string) $disk->get($relative), true);

        return is_array($decoded) ? $decoded : [];
    }

    public function has(string $relative): bool
    {
        return $this->disk()->exists($relative);
    }

    /**
     * The absolute path of a file addressed relative to the project root.
     */
    public function path(string $relative): string
    {
        return $this->disk()->path($relative);
    }

    private function disk(): Filesystem
    {
        return $this->disk ?? Storage::disk('game-data');
    }
}
