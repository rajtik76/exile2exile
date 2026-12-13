<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use App\Pob\GemRequirements;
use App\Pob\Gems\PobGemStore;
use App\Pob\PobImport;
use App\Support\Planner\PlanReferences;

/**
 * The gem catalogue built from the GGPK-derived mapping: icon, socket colour, kind,
 * description, tags, tooltip art, per-level tooltip scaling and requirement ranges.
 *
 * @phpstan-type GemEntry array{name: string, icon: ?string, itemArt: ?string, color: string, type: string, description: ?string, tags: list<string>, hoverImage: ?string, lineage: bool, maxLevel: ?int, families: list<string>, weaponRequirement: ?string, tier: ?int, flavourText: ?string}
 * @phpstan-type GemTooltipArt array{title: ?string, separator: ?string, statLineBg: ?string}
 * @phpstan-type GemLevelScaling array{level: int, cost: ?int, castTime: ?float, cooldown: ?float, reservation: ?float, spellCritChance: ?float, attackCritChance: ?float, stats: list<array{text: string, min: float, max: float}>, additionalStatSets?: list<array{label: string, stats: list<array{text: string, min: float, max: float}>, attackDamage?: ?float}>, costs?: list<array{resource: string, amount: float, text: string}>, costMultiplier?: ?int, reservationMultiplier?: ?int, storedUses?: ?int, attackSpeed?: ?float, attackTime?: ?float, attackDamage?: ?float, qualityStats?: list<array{text: string, min: float, max: float}>, qualityRange?: list<string>}
 * @phpstan-type GemRangeValue array{from: float|int|null, to: float|int|null}
 * @phpstan-type GemStatRange array{from: int, to: int, stats: list<string>, additionalStatSets?: list<array{label: string, stats: list<string>, attackDamage?: GemRangeValue|null}>, costs?: list<array{resource: string, from: float, to: float, text: string}>, cooldown?: GemRangeValue|null, storedUses?: GemRangeValue|null, reservation?: GemRangeValue|null, attackSpeed?: GemRangeValue|null, attackTime?: GemRangeValue|null, attackDamage?: GemRangeValue|null, spellCritChance?: GemRangeValue|null, attackCritChance?: GemRangeValue|null}
 * @phpstan-type GemGrantedSkill array{id: string, name: ?string, description: ?string, support: bool, weaponRequirement: array{id: string, itemClasses: list<string>, text: string}|null, levels: list<GemLevelScaling>, range?: GemStatRange, qualityStats: list<array{text: string, min: float, max: float}>, qualityRange?: list<string>}
 * @phpstan-type GemScaling array{name: string, levels: list<GemLevelScaling>, qualityStats: list<array{text: string, min: float, max: float}>, range?: GemStatRange, qualityRange?: list<string>, grantedSkills?: list<GemGrantedSkill>, displayOrder?: list<int>}
 */
final class GemCatalog
{
    /**
     * Tags already surfaced elsewhere and redundant as gameplay descriptors:
     * "Support" duplicates the "Support Gem" category line.
     *
     * @var list<string>
     */
    private const array HIDDEN_GEM_TAGS = ['Support'];

    /**
     * @var array<string, GemEntry>|null
     */
    private ?array $gemIndex = null;

    /**
     * Per-level tooltip scaling from resources/poe2/ggpk/gem_scaling.json (see
     * tools/poe-data-extract and the gem-extractor package's README for the shape).
     *
     * @var array<string, GemScaling>|null
     */
    private ?array $gemScalingIndex = null;

    /**
     * @var array<string, array{name: string, levels: array<int, array{requiredLevel: int, str: int, dex: int, int: int}>}>|null
     */
    private ?array $gemRequirementsIndex = null;

    /**
     * @var array<string, true>|null
     */
    private ?array $offeredGemIds = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $tooltipArtIndex = null;

    public function __construct(
        private readonly GameDataStore $store,
        private readonly GemRequirements $gemRequirements = new GemRequirements,
        private readonly ?PobGemStore $offeredGems = null,
    ) {}

    /**
     * Every gem entry keyed by gem id, for callers that scan the whole catalogue
     * (the reference-picker search).
     *
     * @return array<string, GemEntry>
     */
    public function all(): array
    {
        return $this->gems();
    }

    /**
     * Build every gem index into the cache ahead of the first request that needs one:
     * the per-gem split of the scaling index decodes the whole multi-MB file once, too
     * close to the web workers' memory limit to leave to a request.
     */
    public function warm(): void
    {
        $this->gems();
        $this->store->rememberedEntry('gem_scaling', '', $this->gemScalingIndex(...));
        $this->store->rememberedEntry('gem_requirements', '', $this->gemRequirementsIndex(...));
    }

    /**
     * Whether the gem picker offers the gem: only gems in the synced PoB gem list, since
     * GGPK also carries gems no player can get (see {@see PobGemStore}). Before the first
     * sync every gem is offered. Read straight from the store rather than through
     * {@see GameDataStore::remembered()}, like {@see UniqueCatalog}: the list moves on
     * PoB's daily cadence, not with the GGPK data version.
     */
    public function isOffered(string $gemId): bool
    {
        if ($this->offeredGemIds === null) {
            $gems = $this->offeredGems?->read()['gems'] ?? [];
            $this->offeredGemIds = array_fill_keys($gems, true);
        }

        return $this->offeredGemIds === [] || isset($this->offeredGemIds[$gemId]);
    }

    /**
     * Web path to a gem's icon, or null when the gem is unknown or its art is missing.
     * A gem without a skill icon (some lineage supports) shows its item art instead.
     */
    public function icon(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $entry = $this->gems()[$gemId] ?? null;

        if ($entry === null) {
            return null;
        }

        return $this->store->webPathIfPresent($entry['icon'])
            ?? $this->store->webPathIfPresent($entry['itemArt']);
    }

    /**
     * Gem socket colour as a single letter: b (int), g (dex), r (str), w (white).
     */
    public function color(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return $this->gems()[$gemId]['color'] ?? null;
    }

    /**
     * Human label for a gem's kind: "Skill Gem", "Support Gem" or "Spirit Gem".
     */
    public function category(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return match ($this->gems()[$gemId]['type'] ?? null) {
            'support' => 'Support Gem',
            'spirit' => 'Spirit Gem',
            'active' => 'Skill Gem',
            default => null,
        };
    }

    /**
     * Readable gem description, bbcode already stripped by the extractor. The GGPK
     * mapping carries text for every gem kind (active/spirit from the skill
     * description, support from its support text).
     */
    public function description(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $text = $this->gems()[$gemId]['description'] ?? null;

        return is_string($text) && $text !== '' ? $text : null;
    }

    /**
     * Gem tags (e.g. attack, projectile, melee), in reference-data order.
     *
     * @return list<string>
     */
    public function tags(?string $gemId): array
    {
        if ($gemId === null || $gemId === '') {
            return [];
        }

        return $this->gems()[$gemId]['tags'] ?? [];
    }

    /**
     * The highest gem level reachable in normal play (Path of Building's natural max
     * level): 1 for a support, the length of its level progression otherwise. Every
     * range the tooltip shows ends here. Null for data extracted before the field
     * existed (an archived era), which then shows level 1 only.
     */
    public function maxLevel(?string $gemId): ?int
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return $this->gems()[$gemId]['maxLevel'] ?? null;
    }

    /**
     * A support's families ("Seal", "Increased Area of Effect"): supports sharing one
     * don't stack on a skill. Empty for a skill gem.
     *
     * @return list<string>
     */
    public function families(?string $gemId): array
    {
        if ($gemId === null || $gemId === '') {
            return [];
        }

        return $this->gems()[$gemId]['families'] ?? [];
    }

    /**
     * The weapons the gem's skill needs, as its tooltip words it ("One Hand Mace,
     * Two Hand Mace"); null for a skill any weapon can use.
     */
    public function weaponRequirement(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return $this->gems()[$gemId]['weaponRequirement'] ?? null;
    }

    /**
     * The gem's tier as its tooltip shows it ("Tier: 5"). Null when it has none, and
     * for a lineage gem, which Path of Building shows without one.
     */
    public function tier(?string $gemId): ?int
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $entry = $this->gems()[$gemId] ?? null;

        return $entry !== null && ! $entry['lineage'] && ($entry['tier'] ?? 0) > 0 ? $entry['tier'] : null;
    }

    /**
     * The gem's flavour text, one game line per text line; null when it has none.
     */
    public function flavourText(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return $this->gems()[$gemId]['flavourText'] ?? null;
    }

    /**
     * Web path to a gem's hover-art background (the SmartHover/GemHoverImage art the
     * game paints behind the tooltip, top-right). Falls back to the generic art the
     * game paints for a gem without its own (`tooltipArt.hoverFallback`).
     *
     * Specific-art coverage is genuinely sparse in the game's own data: no support
     * gem has hover art, and only a fraction of active/spirit gems do on the current
     * patch (see the gem-extractor package's README) - falling back is the expected
     * steady state for most gems, not a missing-asset bug.
     */
    public function hoverImage(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $entry = $this->gems()[$gemId] ?? null;

        if ($entry === null) {
            return null;
        }

        return $this->store->webPathIfPresent($entry['hoverImage'])
            ?? $this->tooltipArtPath('hoverFallback');
    }

    /**
     * Web paths to the art the gem tooltip is drawn with, the way Path of Building
     * draws it: the title bar (a lineage support takes its own), the section
     * separator and the band behind every other stat line. Each is null when the
     * release doesn't ship it.
     *
     * @return GemTooltipArt|null
     */
    public function tooltipArt(?string $gemId): ?array
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $entry = $this->gems()[$gemId] ?? null;

        if ($entry === null) {
            return null;
        }

        return [
            'title' => $this->tooltipArtPath($entry['lineage'] ? 'titleLineage' : 'title'),
            'separator' => $this->tooltipArtPath('separator'),
            'statLineBg' => $this->tooltipArtPath('statLineBg'),
        ];
    }

    /**
     * Per-level tooltip scaling for a gem - cost, cast time, crit chance and the
     * scaling stat lines a level-scaling slider needs, plus the quality bonus lines.
     * Null when the gem has no resolved stat set (see gem_scaling.json's own caveats).
     *
     * @return GemScaling|null
     */
    public function scaling(?string $gemId): ?array
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return $this->store->rememberedEntry('gem_scaling', $gemId, $this->gemScalingIndex(...));
    }

    /**
     * A gem's level/attribute requirement range, as the game's own tooltip shows it:
     * gem level 1 through the gem's {@see maxLevel}, the same span as its stat
     * ranges. An attribute the
     * gem never needs (weight 0 throughout) is omitted entirely, matching the
     * in-game "Requires:" line, which never lists an attribute the gem doesn't need.
     *
     * Known gap: the underlying curve rounds any requirement under 8 down to 0
     * (ported from Path of Building's own formula - see {@see GemRequirements}),
     * so a gem whose true level-1 requirement is a small nonzero value (the reference
     * tooltip shows Arc needing 4 Int at level 1) shows 0 here instead. This is a
     * known precision gap in the source data, not a bug in this method.
     *
     * @return array{level: array{int, int}, str: array{int, int}|null, dex: array{int, int}|null, int: array{int, int}|null}|null
     */
    public function requires(?string $gemId): ?array
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $curve = $this->store->rememberedEntry('gem_requirements', $gemId, $this->gemRequirementsIndex(...))['levels'] ?? null;

        if ($curve === null || $curve === []) {
            return null;
        }

        // Keyed by gem level, in curve order: the lowest level is the first entry.
        $maxLevel = $this->maxLevel($gemId) ?? 1;
        $reachable = array_filter($curve, static fn (int|string $level): bool => (int) $level <= $maxLevel, ARRAY_FILTER_USE_KEY);
        $first = reset($curve);
        $last = $reachable !== [] ? end($reachable) : $first;

        $range = static fn (int $a, int $b): array => [$a, $b];

        return [
            'level' => $range($first['requiredLevel'], $last['requiredLevel']),
            'str' => $last['str'] > 0 ? $range($first['str'], $last['str']) : null,
            'dex' => $last['dex'] > 0 ? $range($first['dex'], $last['dex']) : null,
            'int' => $last['int'] > 0 ? $range($first['int'], $last['int']) : null,
        ];
    }

    /**
     * Whether a gem of the given GGPK kind ('active', 'support', 'spirit') belongs in
     * the requested picker slot: a group's first slot is a skill (active or spirit),
     * every later slot is a support - so the two never mix.
     */
    public function matchesKind(string $type, string $gemKind): bool
    {
        return $gemKind === 'support'
            ? $type === 'support'
            : $type !== 'support';
    }

    /**
     * Build the gem index from the GGPK-derived mapping (already keyed by the
     * gem id's last path segment, matching {@see PobImport::normalizeGemId}).
     *
     * @return array<string, GemEntry>
     */
    private function gems(): array
    {
        return $this->gemIndex ??= $this->store->remembered('gems', function (): array {
            $index = [];

            foreach ($this->store->load('ggpk/gems.json') as $segment => $value) {
                $index[(string) $segment] = [
                    'name' => (string) ($value['name'] ?? ''),
                    'icon' => self::artPath($value['icon'] ?? null),
                    'itemArt' => self::artPath($value['itemArt'] ?? null),
                    'color' => (string) ($value['color'] ?? 'w'),
                    'type' => (string) ($value['kind'] ?? 'active'),
                    'description' => $value['description'] ?? null,
                    'tags' => array_values(array_filter(
                        (array) ($value['tags'] ?? []),
                        fn (mixed $tag): bool => is_string($tag) && ! in_array($tag, self::HIDDEN_GEM_TAGS, true),
                    )),
                    'hoverImage' => self::artPath($value['hoverImage'] ?? null),
                    'lineage' => ($value['lineage'] ?? false) === true,
                    'maxLevel' => is_int($value['maxLevel'] ?? null) ? $value['maxLevel'] : null,
                    'families' => array_values(array_filter(
                        array_map(static fn (mixed $family): mixed => is_array($family) ? ($family['name'] ?? null) : null, (array) ($value['families'] ?? [])),
                        is_string(...),
                    )),
                    'weaponRequirement' => is_string($value['weaponRequirement']['text'] ?? null) ? $value['weaponRequirement']['text'] : null,
                    'tier' => is_int($value['tier'] ?? null) ? $value['tier'] : null,
                    'flavourText' => is_string($value['flavourText'] ?? null) && $value['flavourText'] !== '' ? $value['flavourText'] : null,
                ];
            }

            return $index;
        });
    }

    /**
     * Web path to one of the gem tooltip's fixed art pieces (gem_tooltip_art.json,
     * keyed by role: title, titleLineage, hoverFallback, statLineBg, separator,
     * iconFrame), or null when the release doesn't ship it.
     */
    private function tooltipArtPath(string $role): ?string
    {
        $this->tooltipArtIndex ??= $this->store->remembered('gem_tooltip_art', fn (): array => array_filter(
            $this->store->load('ggpk/gem_tooltip_art.json'),
            is_string(...),
        ));

        return $this->store->webPathIfPresent($this->tooltipArtIndex[$role] ?? null);
    }

    /**
     * An art field of the mapping: the vendored PNG path, or null.
     */
    private static function artPath(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Load the per-level tooltip scaling index (resources/poe2/ggpk/gem_scaling.json),
     * already keyed by gem id and shaped exactly as {@see scaling} returns it. Only read
     * when the per-gem cache {@see GameDataStore::rememberedEntry()} misses.
     *
     * @return array<string, GemScaling>
     */
    private function gemScalingIndex(): array
    {
        /** @var array<string, GemScaling> $decoded */
        $decoded = $this->gemScalingIndex ?? $this->store->load('ggpk/gem_scaling.json');

        return $this->gemScalingIndex = $decoded;
    }

    /**
     * The per-level level/attribute requirement curve, keyed by gem id - reuses
     * {@see GemRequirements}, the same class {@see PlanReferences}
     * relies on for build-gating, so the file is parsed once per shape rather than
     * independently in both places. Cached per gem through
     * {@see GameDataStore::rememberedEntry()}, which that class doesn't do on its own.
     *
     * @return array<string, array{name: string, levels: array<int, array{requiredLevel: int, str: int, dex: int, int: int}>}>
     */
    private function gemRequirementsIndex(): array
    {
        return $this->gemRequirementsIndex ??= $this->gemRequirements->all();
    }
}
