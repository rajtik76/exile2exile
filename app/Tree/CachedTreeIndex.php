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
     * v4: classes drop `ascendancies` (names come from the ClassCatalog). v5: off hand
     * rule grants. v6: nodes carry `ascendancy`.
     * v7: and `costsPoint`. v9: and `jewelSocket`.
     */
    public const string CACHE_SCHEMA = 'v9';

    /** tree-core's (and PoB's) `AdditionalWeaponSet` stat line. */
    private const string ADDITIONAL_WEAPON_SET = '/^gain an additional weapon set$/i';

    /** PoB's `AdditionalRingSlot` stat line. */
    private const string ADDITIONAL_RING_SLOT = '/^\+1 ring slot$/i';

    /** tree-core's `CHARM_SLOTS` stat line. */
    private const string CHARM_SLOTS = '/^\+(\d+) charm slots?$/i';

    private const string SKILL_LEVELS = '/^[+-]\d+ to level of /i';

    /**
     * Each passive that lets an off hand beside a two-handed weapon by the stat the game
     * gives it with: tree-core's `EQUIPMENT_RULES`.
     *
     * @var array<string, string>
     */
    private const array OFF_HAND_RULE_STATS = [
        'giantsBlood' => 'keystone_giants_blood',
        'lordOfTheWilds' => 'keystone_lord_of_the_wilds',
        'instrumentsOfPower' => 'can_equip_staff_with_focus',
        'arcaneArchery' => 'keystone_arcane_archery',
    ];

    /** @var array<int, array{name: string, kind: string, ascendancy: bool, costsPoint: bool, jewelSocket: ?string, variants: array<int, string>}>|null */
    private ?array $nodes = null;

    /** @var array<string, array{overrides: array<int, int>, ascendancyOverrides: array<string, array<int, int>>}>|null */
    private ?array $classes = null;

    /** @var array<int, true|list<int>>|null */
    private ?array $weaponSetGrants = null;

    /** @var array<int, true|list<int>>|null */
    private ?array $ringSlotGrants = null;

    /** @var array<int, int|array<int, int>>|null */
    private ?array $charmSlotGrants = null;

    /** @var array<string, array<int, true|list<int>>>|null */
    private ?array $offHandRuleGrants = null;

    /** @var array<int, true|list<int>>|null */
    private ?array $tattooGrants = null;

    /** @var array<int, array{name: string, stats: list<string>}>|null */
    private ?array $questRewards = null;

    /** @var array<int, string>|null */
    private ?array $attributeOptions = null;

    /** @var list<array{skill: int, name: string, stats: list<string>, options: list<array{effect: int, stats: list<string>}>}>|null */
    private ?array $skillLevelPassives = null;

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
    public function weaponSetGrants(): array
    {
        return $this->weaponSetGrants ??= $this->cache->rememberForever(
            "ggg.tree.weapon-set-grants:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildGrants(self::ADDITIONAL_WEAPON_SET),
        );
    }

    #[\Override]
    public function ringSlotGrants(): array
    {
        return $this->ringSlotGrants ??= $this->cache->rememberForever(
            "ggg.tree.ring-slot-grants:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildGrants(self::ADDITIONAL_RING_SLOT),
        );
    }

    #[\Override]
    public function charmSlotGrants(): array
    {
        return $this->charmSlotGrants ??= $this->cache->rememberForever(
            "ggg.tree.charm-slot-grants:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildCharmSlotGrants(),
        );
    }

    #[\Override]
    public function offHandRuleGrants(): array
    {
        return $this->offHandRuleGrants ??= $this->cache->rememberForever(
            "ggg.tree.off-hand-rule-grants:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => array_map($this->buildStatGrants(...), self::OFF_HAND_RULE_STATS),
        );
    }

    #[\Override]
    public function tattooGrants(): array
    {
        return $this->tattooGrants ??= $this->cache->rememberForever(
            "ggg.tree.tattoo-grants:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildStatGrants('enable_chakras'),
        );
    }

    #[\Override]
    public function questRewards(): array
    {
        return $this->questRewards ??= $this->cache->rememberForever(
            "ggg.tree.quest-rewards:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildQuestRewards(),
        );
    }

    #[\Override]
    public function attributeOptions(): array
    {
        return $this->attributeOptions ??= $this->cache->rememberForever(
            "ggg.tree.attribute-options:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildAttributeOptions(),
        );
    }

    #[\Override]
    public function skillLevelPassives(): array
    {
        return $this->skillLevelPassives ??= $this->cache->rememberForever(
            "ggg.tree.skill-level-passives:{$this->dataVersion}:".self::CACHE_SCHEMA,
            fn (): array => $this->buildSkillLevelPassives(),
        );
    }

    /**
     * @return list<array{skill: int, name: string, stats: list<string>, options: list<array{effect: int, stats: list<string>}>}>
     */
    private function buildSkillLevelPassives(): array
    {
        $nodes = $this->readJson($this->treeDataPath)['nodes'] ?? [];
        $passives = [];

        foreach (array_intersect_key($nodes, $this->buildGrants(self::SKILL_LEVELS)) as $id => $node) {
            $passives[] = [
                'skill' => (int) $id,
                'name' => (string) ($node['name'] ?? ''),
                'stats' => array_values($node['stats'] ?? []),
                'options' => array_map(
                    static fn (array $variant): array => ['effect' => (int) ($variant['effect'] ?? 0), 'stats' => array_values($variant['stats'] ?? [])],
                    array_values($node['variantEffects'] ?? []),
                ),
            ];
        }

        return $passives;
    }

    /**
     * @return array<int, string>
     */
    private function buildAttributeOptions(): array
    {
        $tree = $this->readJson($this->treeDataPath);
        $options = [];

        foreach ($tree['extraAttributeOptions'] ?? [] as $option) {
            $effect = (int) $option['effect'];
            $options[$effect] = (string) $tree['skillOverrides'][$effect]['name'];
        }

        return $options;
    }

    /**
     * @return array<int, array{name: string, stats: list<string>}>
     */
    private function buildQuestRewards(): array
    {
        $rewards = [];

        foreach ($this->readJson($this->treeDataPath)['questRewards'] ?? [] as $reward) {
            $rewards[(int) $reward['skill']] = ['name' => (string) $reward['name'], 'stats' => array_values($reward['stats'] ?? [])];
        }

        return $rewards;
    }

    /**
     * @return array<int, int|array<int, int>>
     */
    private function buildCharmSlotGrants(): array
    {
        $tree = $this->readJson($this->treeDataPath);
        $grants = [];

        foreach ($tree['nodes'] ?? [] as $id => $node) {
            if (! is_numeric($id) || ! is_array($node)) {
                continue;
            }

            $variants = ($node['isMultipleChoiceVariant'] ?? false) === true ? $node['variantEffects'] ?? [] : null;
            $grants[(int) $id] = $variants === null
                ? $this->charmSlotsOf($node)
                : array_filter(array_combine(
                    array_map(static fn (array $variant): int => (int) ($variant['effect'] ?? 0), $variants),
                    array_map($this->charmSlotsOf(...), $variants),
                ));
        }

        foreach ($tree['questRewards'] ?? [] as $reward) {
            $grants[(int) ($reward['skill'] ?? 0)] = $this->charmSlotsOf($reward);
        }

        return array_filter($grants);
    }

    /**
     * @param  array<mixed>  $source  a node, a variant's effect or a quest reward
     */
    private function charmSlotsOf(array $source): int
    {
        $slots = 0;

        foreach ($source['stats'] ?? [] as $stat) {
            foreach (explode("\n", (string) $stat) as $line) {
                $slots += preg_match(self::CHARM_SLOTS, trim($line), $match) === 1 ? (int) $match[1] : 0;
            }
        }

        return $slots;
    }

    /**
     * The nodes with the stat `$stat` (tree-extractor's `statIds`): `true` for a node whose
     * own stats have it, or the effect ids that do for a variant node.
     *
     * @return array<int, true|list<int>>
     */
    private function buildStatGrants(string $stat): array
    {
        $grants = [];

        foreach ($this->readJson($this->treeDataPath)['nodes'] ?? [] as $id => $node) {
            if (! is_numeric($id) || ! is_array($node)) {
                continue;
            }

            $effects = array_values(array_map(
                static fn (array $variant): int => (int) ($variant['effect'] ?? 0),
                array_filter($node['variantEffects'] ?? [], static fn (mixed $variant): bool => is_array($variant) && in_array($stat, $variant['statIds'] ?? [], true)),
            ));

            if ($effects !== []) {
                $grants[(int) $id] = $effects;
            } elseif (in_array($stat, $node['statIds'] ?? [], true)) {
                $grants[(int) $id] = true;
            }
        }

        return $grants;
    }

    /**
     * The nodes with a stat line matching `$pattern`: `true` for a node whose own stats
     * do, or the matching effect ids of a variant node.
     *
     * @return array<int, true|list<int>>
     */
    private function buildGrants(string $pattern): array
    {
        $grants = [];

        foreach ($this->readJson($this->treeDataPath)['nodes'] ?? [] as $id => $node) {
            if (! is_numeric($id) || ! is_array($node)) {
                continue;
            }

            if (($node['isMultipleChoiceVariant'] ?? false) === true) {
                $effects = [];

                foreach ($node['variantEffects'] ?? [] as $variant) {
                    if ($this->hasStatLine($variant['stats'] ?? [], $pattern)) {
                        $effects[] = (int) ($variant['effect'] ?? 0);
                    }
                }

                if ($effects !== []) {
                    $grants[(int) $id] = $effects;
                }
            } elseif ($this->hasStatLine($node['stats'] ?? [], $pattern)) {
                $grants[(int) $id] = true;
            }
        }

        return $grants;
    }

    /**
     * Whether a stat line (a multi-line stat split into its lines) matches `$pattern`,
     * as tree-core's `effectiveStatLines` reads them.
     *
     * @param  array<mixed>  $stats
     */
    private function hasStatLine(array $stats, string $pattern): bool
    {
        foreach ($stats as $stat) {
            foreach (explode("\n", (string) $stat) as $line) {
                if (preg_match($pattern, trim($line)) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array<int, array{name: string, kind: string, ascendancy: bool, costsPoint: bool, jewelSocket: ?string, variants: array<int, string>}>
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
                'ascendancy' => isset($node['ascendancyId']),
                'costsPoint' => empty($node['isAscendancyStart']) && empty($node['isFreeAllocate']) && ! isset($node['classStartIndex'])
                    && ! (isset($node['ascendancyId']) && ! empty($node['isMultipleChoiceOption'])),
                'jewelSocket' => $this->jewelSocket($node),
                'variants' => $variants,
            ];
        }

        return $index;
    }

    /**
     * @return array<string, array{overrides: array<int, int>, ascendancyOverrides: array<string, array<int, int>>}>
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

            $ascendancyOverrides = [];
            foreach ($class['ascendancies'] ?? [] as $ascendancy) {
                if (isset($ascendancy['name'])) {
                    foreach ($ascendancy['overridePairs'] ?? [] as $base => $target) {
                        $ascendancyOverrides[(string) $ascendancy['name']][(int) $base] = (int) $target;
                    }
                }
            }

            $index[(string) $class['name']] = [
                'overrides' => $overrides,
                'ascendancyOverrides' => $ascendancyOverrides,
            ];
        }

        return $index;
    }

    /**
     * Which jewels the node takes ({@see TreeIndex::nodes}), null for one that takes none.
     *
     * @param  array<string, mixed>  $node
     */
    private function jewelSocket(array $node): ?string
    {
        return match (true) {
            ! empty($node['containJewelSocket']) => TreeIndex::BASIC_JEWELS,
            empty($node['isJewelSocket']) => null,
            ! empty($node['sinister']) => TreeIndex::NON_UNIQUE_JEWELS,
            default => TreeIndex::ANY_JEWEL,
        };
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
            ! empty($node['isAscendancyStart']) => 'start',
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
