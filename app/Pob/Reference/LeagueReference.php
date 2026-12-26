<?php

declare(strict_types=1);

namespace App\Pob\Reference;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Builds slim node/gem id sets from the bundled game data and caches them. Only
 * the ids are kept (a few hundred KB), never the multi-MB source files, so a
 * cache read is cheap; an in-instance memo avoids re-reading within a request.
 *
 * Cache keys carry the data version (derived from the committed data stamp), so a
 * data refresh rebuilds the sets automatically.
 */
final class LeagueReference implements BuildReference
{
    /**
     * Derived-index cache schema. Bump when an index's SHAPE changes (not its data),
     * so a deploy busts caches the old code populated even though the game data - and
     * thus the data version - is unchanged.
     */
    public const string CACHE_SCHEMA = 'v1';

    /** @var array<int, true>|null */
    private ?array $nodes = null;

    /** @var array<int, true>|null */
    private ?array $questRewards = null;

    /** @var array<string, true>|null */
    private ?array $gems = null;

    public function __construct(
        private readonly Cache $cache,
        private readonly string $dataVersion,
        private readonly string $treeDataPath,
        private readonly string $gemDataPath,
        private readonly string $questRewardsPath,
    ) {}

    public function passiveNodeIds(): array
    {
        return $this->nodes ??= $this->cache->rememberForever(
            "ggg.ref.nodes:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildNodeSet(),
        );
    }

    /** Empty until the tree extract ships the list; the live data may predate it. */
    public function questRewardNodeIds(): array
    {
        return $this->questRewards ??= array_fill_keys(
            array_map(intval(...), array_column($this->readJson($this->questRewardsPath), 'skill')),
            true,
        );
    }

    public function gemIds(): array
    {
        return $this->gems ??= $this->cache->rememberForever(
            "ggg.ref.gems:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildGemSet(),
        );
    }

    /**
     * @return array<int, true>
     */
    private function buildNodeSet(): array
    {
        $data = $this->readJson($this->treeDataPath);
        $set = [];

        foreach (array_keys($data['nodes'] ?? []) as $id) {
            if (is_numeric($id)) {
                $set[(int) $id] = true;
            }
        }

        return $set;
    }

    /**
     * @return array<string, true>
     */
    private function buildGemSet(): array
    {
        $set = [];

        foreach (array_keys($this->readJson($this->gemDataPath)) as $key) {
            $key = (string) $key;
            $slash = strrpos($key, '/');
            $segment = $slash === false ? $key : substr($key, $slash + 1);
            $set[$segment] = true;
        }

        return $set;
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $path): array
    {
        $disk = Storage::disk('game-data');

        if (! $disk->exists($path)) {
            return [];
        }

        $decoded = json_decode((string) $disk->get($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
