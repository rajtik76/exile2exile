<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use App\Pob\GemRequirements;
use App\Pob\MetadataPath;
use App\Pob\PobName;
use App\Support\Planner\PlanReferences;

/**
 * The gem catalogue built from the GGPK-derived mapping: icon, socket colour, kind,
 * description and tags, plus what tooltip-core draws a gem's tooltip from: the
 * gem-extractor's own entries for the gem, its per-level scaling and its
 * requirement curve, passed through as they are.
 *
 * @phpstan-type TooltipGem array<string, mixed>
 * @phpstan-type SkillGem array{name: string, skillName: ?string, icon: ?string, maxLevel: int}
 * @phpstan-type GemEntry array{name: string, icon: ?string, itemArt: ?string, color: string, type: string, description: ?string, tags: list<string>, offered: bool, variant: ?string, tooltip: TooltipGem}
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
     * The gem-extractor `Gem` fields the browser reads: tooltip-core's gem tooltip (its
     * `TooltipGem`), then gem-core's rules and the skills window (its `PanelGem`).
     *
     * @var array<string, true>
     */
    private const array TOOLTIP_GEM_FIELDS = [
        'name' => true, 'kind' => true, 'req' => true, 'tags' => true, 'tagsMarkup' => true,
        'description' => true, 'descriptionMarkup' => true, 'hoverImage' => true,
        'icon' => true, 'itemArt' => true, 'lineage' => true, 'families' => true,
        'weaponRequirement' => true, 'tier' => true, 'flavourText' => true,
        'skillTypes' => true, 'supportRule' => true, 'supportRequirement' => true,
        'type' => true, 'origins' => true, 'maxSupportSockets' => true, 'minLevel' => true, 'maxLevel' => true, 'maxQuality' => true, 'socketArt' => true,
        'ascendancies' => true,
    ];

    /**
     * @var array<string, GemEntry>|null
     */
    private ?array $gemIndex = null;

    /** @var array<string, string>|null the end of an id => the id */
    private ?array $idsBySegment = null;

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
     * @var array{byName: array<string, list<string>>, byKey: array<string, SkillGem>, fromMod: array<string, true>}|null
     */
    private ?array $skillGemIndex = null;

    /** The levels a corruption adds or takes, and the quality it adds past the gem's maximum (gem-core's `gemLimits`). */
    private const int CORRUPTED_LEVELS = 1;

    private const int CORRUPTED_QUALITY = 3;

    /** The largest of the data files, some 65 MB. */
    private const string SCALING_FILE = 'ggpk/gem_scaling.json';

    public function __construct(
        private readonly GameDataStore $store,
        private readonly GemRequirements $gemRequirements = new GemRequirements,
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
        $this->store->rememberedEntry('gem_scaling', '', $this->gemScalingIndex(...), self::SCALING_FILE);
        $this->store->rememberedEntry('gem_requirements', '', $this->gemRequirementsIndex(...));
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
     * Human label for a gem's type: "Skill Gem", "Support Gem" or "Meta Skill Gem".
     */
    public function category(?string $gemId): ?string
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return match ($this->gems()[$gemId]['type'] ?? null) {
            'support' => 'Support Gem',
            'meta' => 'Meta Skill Gem',
            'active' => 'Skill Gem',
            default => null,
        };
    }

    /**
     * Readable gem description, bbcode already stripped by the extractor. The GGPK
     * mapping carries text for every gem type (active/meta from the skill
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
     * The gem a path of Path of Building's names (its paths are inconsistent, `.../Gem/...` for
     * `.../Gems/...`), or the end of one alone, as plans before schema v9 have it; null for none.
     */
    public function idOf(string $path): ?string
    {
        if (isset($this->gems()[$path])) {
            return $path;
        }

        if ($this->idsBySegment === null) {
            $ids = array_map(strval(...), array_keys($this->gems()));
            $this->idsBySegment = array_combine(array_map(MetadataPath::lastSegment(...), $ids), $ids);
        }

        return $this->idsBySegment[MetadataPath::lastSegment($path)] ?? null;
    }

    /**
     * The gem's gem-extractor entry as tooltip-core's gem tooltip reads it; null for an
     * unknown gem.
     *
     * @return TooltipGem|null
     */
    public function tooltipGem(?string $gemId): ?array
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        return $this->gems()[$gemId]['tooltip'] ?? null;
    }

    /**
     * The highest level and quality the gem reaches, and the levels corruption adds or
     * takes at most: the server-side mirror of gem-core's `gemLimits`. `minLevel` is the
     * least, above 1 only where the gem has one level alone (Pinnacle of Power's 20),
     * which corruption does not change. A support is not `corruptible`. Null for an unknown
     * gem and for data that does not say.
     *
     * @return array{minLevel: int, level: int, corruptible: bool, levelFromCorruption: int, quality: int}|null
     */
    public function limits(?string $gemId, bool $corrupted = false): ?array
    {
        $gem = $this->tooltipGem($gemId);

        if (! is_int($gem['maxLevel'] ?? null) || ! is_int($gem['maxQuality'] ?? null)) {
            return null;
        }

        $minLevel = is_int($gem['minLevel'] ?? null) ? $gem['minLevel'] : 1;
        $corruptible = ($gem['type'] ?? null) !== 'support';
        $changed = $corrupted && $corruptible;

        return [
            'minLevel' => $minLevel,
            'level' => $gem['maxLevel'],
            'corruptible' => $corruptible,
            'levelFromCorruption' => $changed && $minLevel !== $gem['maxLevel'] ? self::CORRUPTED_LEVELS : 0,
            'quality' => $gem['maxQuality'] + ($changed ? self::CORRUPTED_QUALITY : 0),
        ];
    }

    /**
     * The key of the gem whose skill an item's "Grants Skill" line names, by the skill's
     * name (gem-extractor's `skillName`, else the gem's own name). A name several gems share
     * is a unique's skill: the one of them a mod grants (`origins` holds `itemMod`: Herald of
     * Ash's UniqueSkillGemHeraldOfAsh over the gem a player cuts). Null where no gem has the
     * name, or where several a mod grants do (Storm Caster's cold and lightning gems) and not
     * one of them alone is among `$known`, the gems the item is known to grant.
     *
     * @param  list<string>  $known
     */
    public function skillGemKey(string $skillName, array $known = []): ?string
    {
        $index = $this->skillGems();
        $keys = $index['byName'][$skillName] ?? $index['byName'][PobName::find($skillName, array_map(strval(...), array_keys($index['byName']))) ?? ''] ?? [];

        if (count($keys) > 1) {
            $keys = array_values(array_filter($keys, static fn (string $key): bool => isset($index['fromMod'][$key])));
        }

        if (count($keys) > 1) {
            $keys = array_values(array_intersect($keys, $known));
        }

        return count($keys) === 1 ? $keys[0] : null;
    }

    /** The name an item's "Grants Skill" line has of the gem's skill, null where it would not name the gem back. */
    public function grantedSkillName(string $key): ?string
    {
        $gem = $this->skillGemByKey($key);

        return array_find(
            array_filter([$gem['skillName'] ?? null, $gem['name'] ?? null]),
            fn (string $name): bool => $this->skillGemKey($name) === $key,
        );
    }

    /**
     * A gem by its key as an item's skill line draws it (tooltip-core's `TooltipSkillGem`),
     * or null for an unknown gem.
     *
     * @return SkillGem|null
     */
    public function skillGemByKey(string $key): ?array
    {
        return $this->skillGems()['byKey'][$key] ?? null;
    }

    /**
     * @return array{byName: array<string, list<string>>, byKey: array<string, SkillGem>, fromMod: array<string, true>}
     */
    private function skillGems(): array
    {
        return $this->skillGemIndex ??= $this->store->remembered('skill_gems', function (): array {
            $index = ['byName' => [], 'byKey' => [], 'fromMod' => []];

            foreach ($this->store->load('ggpk/gems.json') as $key => $value) {
                $gem = [
                    'name' => (string) ($value['name'] ?? ''),
                    'skillName' => is_string($value['skillName'] ?? null) ? $value['skillName'] : null,
                    'icon' => self::artPath($value['icon'] ?? null),
                    'maxLevel' => (int) ($value['maxLevel'] ?? 0),
                ];
                $index['byKey'][(string) $key] = $gem;

                if (in_array('itemMod', (array) ($value['origins'] ?? []), true)) {
                    $index['fromMod'][(string) $key] = true;
                }

                foreach (array_unique(array_filter([$gem['skillName'], $gem['name']])) as $name) {
                    $index['byName'][$name][] = (string) $key;
                }
            }

            return $index;
        });
    }

    /**
     * The gem's level and attribute requirement by gem level, as gem-extractor writes
     * it (gem_requirements.json); tooltip-core picks the span its tooltip shows.
     *
     * @return array{levels: array<int, array{requiredLevel: int, str: int, dex: int, int: int}>}|null
     */
    public function requirement(?string $gemId): ?array
    {
        if ($gemId === null || $gemId === '') {
            return null;
        }

        $levels = $this->store->rememberedEntry('gem_requirements', $gemId, $this->gemRequirementsIndex(...))['levels'] ?? null;

        return is_array($levels) && $levels !== [] ? ['levels' => $levels] : null;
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

        return $this->store->rememberedEntry('gem_scaling', $gemId, $this->gemScalingIndex(...), self::SCALING_FILE);
    }

    /**
     * Whether a gem of the given type ('active', 'support', 'meta') belongs in
     * the requested picker slot: a group's first slot is a skill (active or meta),
     * every later slot is a support - so the two never mix.
     */
    public function matchesKind(string $type, string $gemKind): bool
    {
        return $gemKind === 'support'
            ? $type === 'support'
            : $type !== 'support';
    }

    /**
     * Build the gem index from the GGPK-derived mapping (already keyed by the gem's
     * whole id, `Metadata/Items/Gems/SkillGemIceNova`).
     *
     * @return array<string, GemEntry>
     */
    private function gems(): array
    {
        return $this->gemIndex ??= $this->store->remembered('gems', function (): array {
            $index = [];
            $gems = $this->store->load('ggpk/gems.json');
            $variants = GemVariants::labels($gems);

            foreach ($gems as $segment => $value) {
                $index[(string) $segment] = [
                    'name' => (string) ($value['name'] ?? ''),
                    'icon' => self::artPath($value['icon'] ?? null),
                    'itemArt' => self::artPath($value['itemArt'] ?? null),
                    'color' => (string) ($value['color'] ?? 'w'),
                    'type' => self::typeOf((array) $value),
                    'description' => $value['description'] ?? null,
                    'tags' => array_values(array_filter(
                        (array) ($value['tags'] ?? []),
                        fn (mixed $tag): bool => is_string($tag) && ! in_array($tag, self::HIDDEN_GEM_TAGS, true),
                    )),
                    'offered' => self::isObtainable((array) $value),
                    'variant' => $variants[(string) $segment] ?? null,
                    'tooltip' => $this->tooltipGemEntry((array) $value),
                ];
            }

            return $index;
        });
    }

    /**
     * A gem's type as the game names it (gem-extractor's `type`): `active`, `support` or
     * `meta`. Data from before the field has it as `kind`, a meta gem under `spirit`.
     *
     * @param  array<string, mixed>  $value
     */
    public static function typeOf(array $value): string
    {
        $type = (string) ($value['type'] ?? $value['kind'] ?? 'active');

        return $type === 'spirit' ? 'meta' : $type;
    }

    /**
     * Whether a player can get the gem: the gem-extractor lists the ways (`origins`),
     * none for a gem the game no longer hands out. Data from before the field offers
     * every gem.
     *
     * @param  array<string, mixed>  $value
     */
    public static function isObtainable(array $value): bool
    {
        return ! array_key_exists('origins', $value) || $value['origins'] !== [];
    }

    /**
     * The ways a player gets the gem, by gem-extractor's `origins`; none for one not known.
     *
     * @return list<string>
     */
    public function origins(string $gemId): array
    {
        return array_values((array) ($this->gems()[$gemId]['tooltip']['origins'] ?? []));
    }

    /**
     * The extractor's entry as tooltip-core reads a gem, its art as web paths of
     * files this release ships (an era's own icon base included); art the release
     * lacks is null, which tooltip-core draws with the game's generic art instead.
     *
     * @param  array<string, mixed>  $value
     * @return TooltipGem
     */
    private function tooltipGemEntry(array $value): array
    {
        $entry = array_intersect_key($value, self::TOOLTIP_GEM_FIELDS);

        foreach (['icon', 'hoverImage', 'itemArt'] as $field) {
            if (array_key_exists($field, $entry)) {
                $entry[$field] = $this->store->webPathIfPresent(self::artPath($entry[$field]));
            }
        }

        if (is_array($entry['socketArt'] ?? null)) {
            $entry['socketArt'] = array_map(
                fn (mixed $art): ?string => $this->store->webPathIfPresent(self::artPath($art)),
                $entry['socketArt'],
            );
        }

        return $entry;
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
        $decoded = $this->gemScalingIndex ?? $this->store->load(self::SCALING_FILE);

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
