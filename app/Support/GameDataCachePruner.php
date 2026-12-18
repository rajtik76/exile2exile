<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Controllers\SharedTreeController;
use App\Pob\GameData\GameDataStore;
use App\Pob\ModCatalogue;
use App\Pob\Reference\LeagueReference;
use App\Tree\CachedTreeIndex;
use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\Connections\PredisConnection;
use Predis\Command\Processor\KeyPrefixProcessor;
use Redis;

/**
 * Deletes the forever-cached game-data entries of every data version and cache schema
 * other than the live ones, which nothing reads once a release or a schema bump has
 * moved the keys on. The data versions of staged releases count as live too: their
 * caches are warmed before CI validates them, and must still be there once they go live.
 */
final readonly class GameDataCachePruner
{
    private const int SCAN_CHUNK = 1000;

    /**
     * @param  list<string>  $stagedVersions  data versions of releases staged but not live
     */
    public function __construct(
        private Cache $cache,
        private string $dataVersion,
        private array $stagedVersions = [],
    ) {}

    /**
     * Delete the stale entries and return how many went. Only a Redis store can be
     * listed by key; any other store is left alone. Null when the live data version
     * is unknown: every real key would then look stale.
     */
    public function prune(): ?int
    {
        if ($this->dataVersion === TreeDataVersion::UNVERSIONED) {
            return null;
        }

        $store = $this->cache->getStore();

        if (! $store instanceof RedisStore) {
            return 0;
        }

        $connection = $store->connection();

        if (! $connection instanceof PhpRedisConnection && ! $connection instanceof PredisConnection) {
            return 0;
        }

        $cachePrefix = $store->getPrefix();
        $connectionPrefix = $this->connectionPrefix($connection);
        $deleted = 0;

        foreach ($this->scanChunks($connection, $connectionPrefix, $cachePrefix) as $fullKeys) {
            $stale = [];

            foreach ($fullKeys as $fullKey) {
                $key = substr($fullKey, strlen($connectionPrefix.$cachePrefix));

                if ($this->isStale($key)) {
                    $stale[] = $cachePrefix.$key;
                }
            }

            if ($stale !== []) {
                $deleted += (int) $connection->del(...$stale);
            }
        }

        return $deleted;
    }

    /**
     * Whether a cache key (without the store prefix) belongs to a game-data namespace
     * but carries a data version or schema other than a live one. A key is live when
     * one of its namespace's markers is followed by `:` or the key's end, so `v1` never
     * passes for `v10`.
     */
    public function isStale(string $key): bool
    {
        foreach ($this->liveMarkers() as $namespace => $markers) {
            if (! str_starts_with($key, $namespace)) {
                continue;
            }

            foreach ($markers as $marker) {
                $position = strpos($key, $marker);

                if ($position !== false && ($key[$position + strlen($marker)] ?? ':') === ':') {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * The game-data key namespaces, each with the substrings only its live keys carry.
     *
     * @return array<string, list<string>>
     */
    private function liveMarkers(): array
    {
        $markers = [];

        foreach (array_unique([$this->dataVersion, ...$this->stagedVersions]) as $stamp) {
            $markers['icons.'][] = ":{$stamp}:".GameDataStore::CACHE_SCHEMA;
            $markers['mods.'][] = ":{$stamp}:".ModCatalogue::CACHE_SCHEMA;
            $markers['ggg.tree.'][] = ":{$stamp}:".CachedTreeIndex::CACHE_SCHEMA;
            $markers['ggg.ref.'][] = ":{$stamp}:".LeagueReference::CACHE_SCHEMA;
            $markers['tree.summary:'][] = 'tree.summary:v'.SharedTreeController::SUMMARY_VERSION.":{$stamp}";
        }

        return $markers;
    }

    /**
     * Full key names (connection prefix included) under the cache prefix, chunk by chunk.
     *
     * @return iterable<list<string>>
     */
    private function scanChunks(PhpRedisConnection|PredisConnection $connection, string $connectionPrefix, string $cachePrefix): iterable
    {
        // PhpRedis prepends its own prefix to the pattern when SCAN_PREFIX is on; Predis never does.
        $pattern = $connection instanceof PhpRedisConnection
            && ((int) $connection->client()->getOption(Redis::OPT_SCAN) & Redis::SCAN_PREFIX) !== 0
                ? $cachePrefix.'*'
                : $connectionPrefix.$cachePrefix.'*';

        // PhpRedis 6.1+ starts (and ends) a scan at a null cursor, older clients and Predis at '0'.
        $initialCursor = $connection instanceof PhpRedisConnection && version_compare((string) phpversion('redis'), '6.1.0', '>=')
            ? null
            : '0';

        $cursor = $initialCursor;

        do {
            $result = $connection->scan($cursor, ['match' => $pattern, 'count' => self::SCAN_CHUNK]);

            if (! is_array($result) || ! is_array($result[1] ?? null)) {
                return;
            }

            [$cursor, $keys] = $result;

            if ($keys !== []) {
                yield array_values(array_unique($keys));
            }
        } while ((string) $cursor !== (string) $initialCursor);
    }

    /** The prefix the client itself puts on every key, which SCAN returns but DEL adds again. */
    private function connectionPrefix(PhpRedisConnection|PredisConnection $connection): string
    {
        if ($connection instanceof PhpRedisConnection) {
            return (string) $connection->client()->getOption(Redis::OPT_PREFIX);
        }

        $processor = $connection->client()->getOptions()->prefix;

        return $processor instanceof KeyPrefixProcessor ? $processor->getPrefix() : '';
    }
}
