<?php

declare(strict_types=1);

namespace App\Tree;

use App\Pob\Reference\LeagueReference;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Builds slim name/kind and class-override lookups from the bundled tree data
 * and caches them. Only the fields a summary needs are kept - never the multi-MB
 * geometry - so a cache read is cheap; an in-instance memo avoids re-reading
 * within a request.
 *
 * Cache keys carry the data version (derived from the committed data stamp), so a
 * data refresh rebuilds the lookups automatically. Mirrors {@see LeagueReference}.
 */
final class CachedTreeIndex implements TreeIndex
{
    /**
     * Derived-index cache schema. Bump when an index's SHAPE changes (not its data),
     * so a deploy busts caches the old code populated even though the game data - and
     * thus the data version - is unchanged. v2: classes carry `ascendancyOverrides`.
     */
    private const string CACHE_SCHEMA = 'v3';

    /** @var array<int, array{name: string, kind: string, variants: array<int, string>}>|null */
    private ?array $nodes = null;

    /** @var array<string, array{overrides: array<int, int>, ascendancies: array<string, string>, ascendancyOverrides: array<string, array<int, int>>}>|null */
    private ?array $classes = null;

    public function __construct(
        private readonly Cache $cache,
        private readonly string $dataVersion,
        private readonly string $treeDataPath,
        private readonly ?Filesystem $disk = null,
    ) {}

    #[\Override]
    public function nodes(): array
    {
        return $this->nodes ??= $this->cache->rememberForever(
            "ggg.tree.nodes:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildNodes(),
        );
    }

    #[\Override]
    public function classes(): array
    {
        return $this->classes ??= $this->cache->rememberForever(
            "ggg.tree.classes:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildClasses(),
        );
    }

    #[\Override]
    public function ascendancyName(?string $className, ?string $ascendId): ?string
    {
        if ($className === null || $ascendId === null) {
            return null;
        }

        $ascendancies = $this->ascendanciesFor($className);

        if ($ascendancies === null) {
            return null;
        }

        // The class gallery stores the display name itself, so take it as given - but
        // only when the class really carries it, never as a blind pass-through: an
        // unresolvable value must read as "no ascendancy", exactly as it does in the
        // frontend's own lookup (`resolveAscendancyName`).
        return $ascendancies[$ascendId] ?? (in_array($ascendId, $ascendancies, true) ? $ascendId : null);
    }

    /**
     * A class's ascendancy names keyed by internal id, matched case-insensitively on
     * the class name (a stored build may carry any casing), or null for an unknown class.
     *
     * @return array<string, string>|null
     */
    private function ascendanciesFor(string $className): ?array
    {
        foreach ($this->classes() as $name => $class) {
            if (strcasecmp($name, $className) === 0) {
                return $class['ascendancies'];
            }
        }

        return null;
    }

    /**
     * @return array<int, array{name: string, kind: string, variants: array<int, string>}>
     */
    private function buildNodes(): array
    {
        $index = [];
        $tree = $this->readJson($this->treeDataPath);
        $effects = is_array($tree['skillOverrides'] ?? null) ? $tree['skillOverrides'] : [];

        foreach ($tree['nodes'] ?? [] as $id => $node) {
            if (! is_numeric($id) || ! is_array($node)) {
                continue;
            }

            $variants = [];

            foreach ($node['variantEffects'] ?? [] as $variant) {
                $effect = (int) ($variant['effect'] ?? 0);
                $variants[$effect] = (string) ($effects[$effect]['name'] ?? $node['name'] ?? '');
            }

            $index[(int) $id] = [
                'name' => (string) ($node['name'] ?? ''),
                'kind' => $this->kind($node),
                'variants' => $variants,
            ];
        }

        return $index;
    }

    /**
     * @return array<string, array{overrides: array<int, int>, ascendancies: array<string, string>, ascendancyOverrides: array<string, array<int, int>>}>
     */
    private function buildClasses(): array
    {
        $index = [];

        foreach ($this->readJson($this->treeDataPath)['classes'] ?? [] as $class) {
            if (! is_array($class) || ! isset($class['name'])) {
                continue;
            }

            $overrides = [];
            foreach ($class['overridePairs'] ?? [] as $base => $target) {
                $overrides[(int) $base] = (int) $target;
            }

            $ascendancies = [];
            $ascendancyOverrides = [];
            foreach ($class['ascendancies'] ?? [] as $ascendancy) {
                if (isset($ascendancy['id'], $ascendancy['name'])) {
                    $ascendancies[(string) $ascendancy['id']] = (string) $ascendancy['name'];

                    foreach ($ascendancy['overridePairs'] ?? [] as $base => $target) {
                        $ascendancyOverrides[(string) $ascendancy['name']][(int) $base] = (int) $target;
                    }
                }
            }

            $index[(string) $class['name']] = [
                'overrides' => $overrides,
                'ascendancies' => $ascendancies,
                'ascendancyOverrides' => $ascendancyOverrides,
            ];
        }

        return $index;
    }

    /**
     * The renderer keeps a node's kind from its base flags even when a class
     * overrides the label, so we classify by the base node exactly as it does.
     *
     * @param  array<string, mixed>  $node
     */
    private function kind(array $node): string
    {
        return match (true) {
            ! empty($node['isKeystone']) => 'keystone',
            ! empty($node['isNotable']) => 'notable',
            ! empty($node['isMastery']) => 'mastery',
            ! empty($node['isJewelSocket']) => 'jewel',
            ! empty($node['isGenericAttribute']) => 'attribute',
            default => 'small',
        };
    }

    /**
     * @return array<mixed>
     */
    private function readJson(string $path): array
    {
        $disk = $this->disk ?? Storage::disk('game-data');

        if (! $disk->exists($path)) {
            return [];
        }

        $decoded = json_decode((string) $disk->get($path), true);

        return is_array($decoded) ? $decoded : [];
    }
}
