<?php

declare(strict_types=1);

namespace App\Pob;

use App\Support\Planner\Matching\ModLineText;
use App\Support\Planner\Matching\ModMagnitudes;
use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * The GGPK equipment-mod catalogue: every explicit affix (prefix/suffix) an item can
 * carry, built from GGG's Mods table by {@see tools/poe-data-extract/mod-catalogue.mjs}.
 *
 * The build planner lets an author give a planned item real modifiers: they pick a real
 * affix - filtered to the ones that can roll on the item's base (a mod's spawn tags join
 * to the base's own tags) - choose a tier, and roll a concrete value inside that tier's
 * range. Only the `Mods.Id` and the rolled values are stored on the plan; this class is
 * the seam that turns an id back into its display data and enforces the game's rules
 * (per-rarity prefix/suffix counts, one mod per mutual-exclusion family, values in range,
 * and that the mod can even roll on the base).
 *
 * @phpstan-type ModSource array{itemClasses: list<string>, tags?: list<string>, bases?: list<string>, source: string}
 * @phpstan-type Bone array{id: string, name: string, itemClasses: list<string>, maxItemLevel: ?int, minModLevel: ?int, tag: ?string}
 */
final class ModCatalogue
{
    /**
     * Derived-index cache schema. Bump when an index's SHAPE changes (not its data),
     * so a deploy busts caches the old code populated even though the game data - and
     * thus the data version - is unchanged.
     */
    public const string CACHE_SCHEMA = 'v2';

    /** Most prefixes and most suffixes an item of each rarity may carry (mod-extractor's `AFFIX_LIMITS`). */
    private const array MODS_PER_TYPE = ['normal' => 0, 'magic' => 1, 'rare' => 3];

    /** Most prefixes and most suffixes of a rare jewel (item-core's `RARE_JEWEL`). */
    private const int MODS_PER_TYPE_ON_RARE_JEWEL = 2;

    /** The stats of the mods that change how many prefixes and suffixes an item takes ("+1 Prefix Modifier allowed"). */
    private const array AFFIX_LIMIT_STATS = [
        'prefix' => 'local_maximum_prefixes_allowed_+',
        'suffix' => 'local_maximum_suffixes_allowed_+',
    ];

    /**
     * The desecrated mods' domain, which the Well of Souls reveals (mod-extractor's
     * `isDesecrated`): `Mods.Domain` 28 (`domainId`), named `Unveiled` (`domain`).
     */
    private const int DESECRATED_DOMAIN_ID = 28;

    private const string DESECRATED_DOMAIN = 'Unveiled';

    /** The Bloodforged mods' domain (mod-extractor's `isBloodforged`), those a Bloodmark turns into. */
    private const int BLOODFORGED_DOMAIN_ID = 30;

    /** The prefix of the Kalguuran genesis tree's spawn-weight tags (`genesis_tree_caster`), which ItemCatalog gives jewellery. */
    private const string GENESIS_TAG_PREFIX = 'genesis_tree_';

    /** How the data names the genesis tree as a mod's source. */
    private const string GENESIS_SOURCE = 'genesis tree';

    /** How the data names a Liquid Emotion as a mod's source. */
    private const string EMOTION_SOURCE = 'liquid emotion';

    /** The tag the Altered Collarbone gives jewellery, which data from before the bones does not say. */
    private const string BREACH_BONE_TAG = 'breach_desecration';

    /** The tags of the bases that bone desecrates. */
    private const array BREACH_BONE_BASES = ['amulet', 'ring', 'belt'];

    /**
     * @var list<array{id: string, name: string, domain: string, domainId?: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel?: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string, families: list<string>, transformedFrom?: string, spawnWeights: list<array{tag: string, weight: int}>, desecrated?: bool, sources?: list<ModSource>, itemClasses?: list<string>}>|null
     */
    private ?array $mods = null;

    /**
     * @var array<string, array{id: string, name: string, domain: string, domainId?: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel?: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string, families: list<string>, transformedFrom?: string, spawnWeights: list<array{tag: string, weight: int}>, desecrated?: bool, sources?: list<ModSource>, itemClasses?: list<string>}>|null
     */
    private ?array $byId = null;

    /** @var list<Bone>|false|null false where the data has no bones, null before the first read */
    private array|false|null $bones = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $raising = null;

    /** @var array<string, array<int, string>>|null */
    private ?array $names = null;

    /**
     * The mod list is parsed from a 1.6 MB GGPK file. When a cache is given (the
     * container binding passes one, keyed by the data version) the parsed list is
     * built once and reused across requests, so a mod search / resolve no longer
     * re-parses the source. Container-free callers (unit tests) pass no cache.
     */
    public function __construct(
        private readonly ?Cache $cache = null,
        private readonly string $dataVersion = 'dev',
        private readonly ?Filesystem $disk = null,
    ) {}

    /**
     * Build the mod list into the cache ahead of the first request that needs it.
     */
    public function warm(): void
    {
        $this->all();
    }

    /**
     * The affixes that raise an item's other mods ("increased Explicit Resistance Modifier
     * magnitudes").
     *
     * @return list<array<string, mixed>>
     */
    public function raising(): array
    {
        return $this->raising ??= array_values(array_filter($this->all(), static fn (array $mod): bool => ModMagnitudes::raisingRoll($mod) !== null));
    }

    /**
     * The client-facing data for one mod id (its tier line, ranges and generation type),
     * or null when the id is unknown. The spawn-weight gate is internal, so it is dropped.
     *
     * @return array{id: string, name: string, group: ?string, type: string, tier: ?int, level: int, spawnLevel: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup: list<string>, rawRolls: list<array{stat: string, min: int|float, max: int|float}>|null, families: list<string>}|null
     */
    public function resolve(string $modId): ?array
    {
        $mod = $this->index()[$modId] ?? null;

        return $mod === null ? null : $this->present($mod);
    }

    /**
     * Freeze a matched modifier (id + rolled values) into the plan's stored shape: every
     * field a caller could ever need to display or re-validate it later, copied out of
     * the catalogue at write time rather than kept as a live reference. This is the seam
     * that makes a stored plan immune to a future GGPK patch renaming or dropping the
     * id - nothing here is ever resolved against the catalogue again.
     *
     * $text is the exact line(s) as rendered (kept verbatim, e.g. by the reverse-matcher);
     * when the caller has none to offer (a blank string), one is best-effort rendered from
     * the mod's own template instead. Falls back to a bare, unmatched-looking snapshot
     * when the id is unknown, so a caller can still store the text rather than lose it.
     *
     * @param  list<int|float>  $values
     * @return array{modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>}
     */
    public function modSnapshot(string $modId, array $values, string $text): array
    {
        $mod = $this->index()[$modId] ?? null;

        if ($mod === null) {
            return [
                'modId' => null,
                'text' => $text,
                'name' => null,
                'type' => null,
                'family' => null,
                'tier' => null,
                'rolls' => null,
                'values' => [],
            ];
        }

        return [
            'modId' => $mod['id'],
            'text' => $text !== '' ? $text : ModLineText::render(array_map(ModLineText::template(...), $mod['stats']), $values),
            'name' => $mod['name'],
            'type' => $mod['type'],
            'family' => $mod['families'][0] ?? null,
            'tier' => $mod['tier'],
            'rolls' => $mod['rolls'],
            'values' => $values,
        ];
    }

    /**
     * Search the affixes that go on an item (see {@see goesOn}), grouped into tier ladders.
     * Each group is one affix (a GGG ModType) with its tiers ascending; the search matches
     * the affix wording (numbers ignored), ranked prefix matches first. When the query is
     * empty every compatible group is returned.
     *
     * Tiers that only desecration puts on the item (the Well of Souls) are flagged
     * `desecrated`, those a Bloodmark turns into `bloodforged`, tiers only an essence can put there `essence`, tiers only the Kalguuran
     * genesis tree can put there `genesis`, tiers only a Liquid Emotion can `emotion`, and tiers only a rune's tag lets in (a warping
     * rune's `soul` on a body armour) `influence`, so callers can rank or badge them apart
     * from naturally rolling affixes.
     *
     * @param  int|string|null  $modDomain  the base's mod domain (see {@see ItemCatalog::modDomain}); null = match none
     * @param  list<string>  $baseTags  the base's mod-matching tags; empty = match none
     * @param  ?string  $itemClass  the base's GGPK item class, which a mod's sources name; null = lenient
     * @param  ?string  $rarity  the item's rarity, which desecration needs rare; null = lenient
     * @param  list<string>  $augmentTags  the tags the item's runes give it (see {@see IconResolver::itemTags})
     * @param  bool  $desecratedTaken  the item already has the one desecrated mod it may carry
     * @param  ?string  $base  the base's name, which some sources go by (a Liquid Emotion's jewels); null = lenient
     * @param  ?int  $itemLevel  the item's level, which the bones that may desecrate it depend on; null = any bone
     * @param  bool  $bloodforgedTaken  the item already has the one Bloodforged mod it may carry
     * @return list<array{group: string, type: string, label: string, tiers: list<array{id: string, name: string, tier: ?int, level: int, spawnLevel: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup: list<string>, rawRolls: list<array{stat: string, min: int|float, max: int|float}>|null, families: list<string>, desecrated: bool, bloodforged: bool, essence: bool, genesis: bool, emotion: bool, influence: bool}>}>
     */
    public function search(int|string|null $modDomain, array $baseTags, string $query, int $limit = 60, ?string $itemClass = null, ?string $rarity = null, array $augmentTags = [], bool $desecratedTaken = false, ?int $itemLevel = null, ?string $base = null, bool $bloodforgedTaken = false): array
    {
        if ($modDomain === null || $baseTags === []) {
            return [];
        }

        $terms = TextSearch::terms($query);
        $tags = [...$baseTags, ...$augmentTags];
        $groups = [];

        foreach ($this->all() as $mod) {
            $desecrated = $this->countsDesecrated($mod);

            $bloodforged = self::isBloodforged($mod);

            if (($desecrated && $desecratedTaken) || ($bloodforged && $bloodforgedTaken)
                || ! $this->goesOn($mod, $modDomain, $tags, $itemClass, $rarity, $itemLevel, $base)) {
                continue;
            }

            $key = ($mod['group'] ?? $mod['id']).'|'.$mod['type'];
            $natural = $this->canRoll($mod, $modDomain, $tags);
            $source = $natural || $desecrated || $bloodforged ? null : $this->fittingSource($mod, $tags, $itemClass, $base);
            $tag = self::matchingWeight($mod, $tags)['tag'] ?? '';

            $groups[$key] ??= [
                'group' => $mod['group'] ?? $mod['id'],
                'type' => $mod['type'],
                'label' => self::previewLine($mod['stats']),
                'tiers' => [],
            ];

            $groups[$key]['tiers'][] = [
                'id' => $mod['id'],
                // The real GGG affix name (e.g. "of Decay"), distinct from the group's
                // own number-free `label` - a manually picked tier freezes this straight
                // into its stat snapshot (see ModPicker.tsx's `toItemMod`), the same
                // field {@see modSnapshot} fills in for an import-matched one, so
                // BuildFilterBuilder sees a real affix name either way.
                'name' => $mod['name'],
                'tier' => $mod['tier'],
                'level' => $mod['level'],
                'spawnLevel' => self::spawnLevel($mod),
                'stats' => $mod['stats'],
                'rolls' => $mod['rolls'],
                ...self::tooltipFields($mod),
                'families' => $mod['families'],
                'desecrated' => $desecrated,
                'bloodforged' => $bloodforged,
                'essence' => $source === 'essence',
                'genesis' => $source === self::GENESIS_SOURCE || ($natural && str_starts_with($tag, self::GENESIS_TAG_PREFIX)),
                'emotion' => $source === self::EMOTION_SOURCE,
                'influence' => $natural && in_array($tag, $augmentTags, true) && ! in_array($tag, $baseTags, true),
            ];
        }

        $matches = array_values(array_filter(
            $groups,
            static fn (array $group): bool => $terms === [] || TextSearch::matches($group['label'], $terms),
        ));

        $first = $terms[0] ?? '';
        usort($matches, static function (array $a, array $b) use ($first): int {
            $aStarts = $first !== '' && str_starts_with(mb_strtolower($a['label']), $first) ? 0 : 1;
            $bStarts = $first !== '' && str_starts_with(mb_strtolower($b['label']), $first) ? 0 : 1;

            return [$aStarts, mb_strlen($a['label']), $a['label']]
                <=> [$bStarts, mb_strlen($b['label']), $b['label']];
        });

        // Order every group's tiers weakest-first for a readable ladder.
        foreach ($matches as &$group) {
            usort($group['tiers'], static fn (array $a, array $b): int => ($a['tier'] ?? 0) <=> ($b['tier'] ?? 0));
        }

        return array_slice($matches, 0, max(1, $limit));
    }

    /**
     * The most prefixes and suffixes an item may carry at a rarity (item-core's
     * `affixLimits`): {@see MODS_PER_TYPE}, plus each "+N Prefix Modifier allowed" and
     * "+N Suffix Modifier allowed" of its base's implicits and of its own mods, at their
     * values. A rare Dusk Amulet (+1 prefix, -1 suffix) takes 4 prefixes and 2 suffixes.
     * Never below 0; a normal item takes none. A rare jewel takes 2 and 2, a corrupted one
     * a mod more of either kind, not of both: `total` caps the two together.
     *
     * @param  list<mixed>  $stats  the item's author modifiers (untrusted shape)
     * @param  list<array{stat: string, min: int|float, max: int|float}>  $implicitRolls  its base's implicits' rolls, fixed at their minimum
     * @return array{prefix: int, suffix: int, total?: int}
     */
    public function affixLimits(string $rarity, array $stats, array $implicitRolls = [], ?string $itemClass = null, bool $corrupted = false): array
    {
        $rareJewel = $rarity === 'rare' && $itemClass === 'Jewel';
        $base = $rareJewel ? self::MODS_PER_TYPE_ON_RARE_JEWEL : (self::MODS_PER_TYPE[$rarity] ?? 0);

        if ($base === 0) {
            return ['prefix' => 0, 'suffix' => 0];
        }

        $values = array_map(static fn (array $roll): array => ['stat' => $roll['stat'], 'value' => $roll['min']], $implicitRolls);

        foreach ($stats as $stat) {
            $mod = is_array($stat) && is_string($stat['modId'] ?? null) ? ($this->index()[$stat['modId']] ?? null) : null;
            $rolled = is_array($stat) && is_array($stat['values'] ?? null) ? array_values($stat['values']) : [];

            foreach ($mod['rolls'] ?? [] as $index => $roll) {
                $values[] = ['stat' => $roll['stat'], 'value' => $rolled[$index] ?? $roll['min']];
            }
        }

        $limits = [];

        foreach (self::AFFIX_LIMIT_STATS as $type => $statId) {
            $bonus = array_sum(array_column(array_filter($values, static fn (array $value): bool => $value['stat'] === $statId), 'value'));
            $limits[$type] = max(0, $base + (int) $bonus);
        }

        /** @var array{prefix: int, suffix: int} $limits */
        return $rareJewel && $corrupted
            ? ['prefix' => $limits['prefix'] + 1, 'suffix' => $limits['suffix'] + 1, 'total' => $limits['prefix'] + $limits['suffix'] + 1]
            : $limits;
    }

    /**
     * How many more prefixes and suffixes an item takes with the mod on it ("+1 Prefix
     * Modifier allowed"), at the least it rolls.
     *
     * @return array{prefix: int, suffix: int}
     */
    public function limitRaise(string $modId): array
    {
        $rolls = array_column($this->index()[$modId]['rolls'] ?? [], 'min', 'stat');

        return [
            'prefix' => (int) ($rolls[self::AFFIX_LIMIT_STATS['prefix']] ?? 0),
            'suffix' => (int) ($rolls[self::AFFIX_LIMIT_STATS['suffix']] ?? 0),
        ];
    }

    /**
     * Whether any of the mod ids is a desecrated mod (mod-extractor's `isDesecrated`).
     *
     * @param  list<string>  $modIds
     */
    public function hasDesecrated(array $modIds): bool
    {
        return array_any($modIds, fn (string $id): bool => isset($this->index()[$id]) && $this->countsDesecrated($this->index()[$id]));
    }

    /**
     * How many of the mod ids are Bloodforged ones, of which an item has one at most.
     *
     * @param  list<string>  $modIds
     */
    public function countBloodforged(array $modIds): int
    {
        return count(array_filter($modIds, fn (string $id): bool => isset($this->index()[$id]) && self::isBloodforged($this->index()[$id])));
    }

    /**
     * Validate an item's author modifiers against the game's rules, returning one message
     * per broken rule (empty when legal). Enforced: per-rarity prefix/suffix counts
     * (normal 0, magic 1+1, rare 3+3, a rare jewel 2+2), one modifier per mutual-exclusion family, each
     * modifier known and its values inside the tier's range, and - when the base is known
     * - that the modifier can actually roll on it. Uniques are handled by the shape rules
     * (they carry no author mods) and are skipped here.
     *
     * A stat with no `modId` is a plain-text line the author's mod couldn't be matched
     * to a known affix at write time (an unrecognised wording, or one a future GGPK patch
     * has since dropped) - it carries no family/tier/range to check, so it is skipped
     * entirely rather than rejected; only a *non-empty but unknown* id is an error.
     *
     * @param  list<mixed>  $stats  the item's raw author modifiers (untrusted shape)
     * @param  int|string|null  $modDomain  the base's mod domain (see {@see ItemCatalog::modDomain}), or null when no base is chosen
     * @param  list<string>  $baseTags  the base's tags, or empty when no base is chosen
     * @param  ?string  $itemClass  the base's GGPK item class, which a mod's sources name; null = lenient
     * @param  list<string>  $augmentTags  the tags the item's runes give it (see {@see IconResolver::itemTags})
     * @param  bool  $corrupted  a corrupted item may carry more than one desecrated mod (Omen of Putrefaction)
     * @param  list<array{stat: string, min: int|float, max: int|float}>  $implicitRolls  its base's implicits' rolls (see {@see affixLimits})
     * @param  ?string  $base  the base's name, which some sources go by (a Liquid Emotion's jewels); null = lenient
     * @param  ?int  $itemLevel  the item's level, which the bones that may desecrate it depend on; null = any bone
     * @param  bool  $sanctified  whether its values go as far as sanctifying takes them
     * @return list<string>
     */
    public function modErrors(string $rarity, array $stats, int|string|null $modDomain = null, array $baseTags = [], ?string $itemClass = null, array $augmentTags = [], bool $corrupted = false, array $implicitRolls = [], ?int $itemLevel = null, ?string $base = null, bool $sanctified = false): array
    {
        if ($rarity === 'unique' || $stats === []) {
            return [];
        }

        $errors = [];
        $counts = ['prefix' => 0, 'suffix' => 0];
        $families = [];
        $desecrated = 0;
        $limits = $this->affixLimits($rarity, $stats, $implicitRolls, $itemClass, $corrupted);

        foreach ($stats as $stat) {
            $modId = is_array($stat) && is_string($stat['modId'] ?? null) ? $stat['modId'] : '';

            if ($modId === '') {
                continue;
            }

            $mod = $this->index()[$modId] ?? null;

            if ($mod === null) {
                $errors[] = 'A modifier is not a known GGPK affix.';

                continue;
            }

            $counts[$mod['type']] = ($counts[$mod['type']] ?? 0) + 1;
            $families = [...$families, ...$mod['families']];

            $values = is_array($stat['values'] ?? null) ? array_values($stat['values']) : [];

            if (! self::valuesInRange($sanctified ? Sanctified::rolls($mod) : $mod['rolls'], $values)) {
                $errors[] = "A modifier's value is outside its tier's range.";
            }

            if ($baseTags !== [] && ! $this->goesOn($mod, $modDomain, [...$baseTags, ...$augmentTags], $itemClass, $rarity, $itemLevel, $base)) {
                $errors[] = 'A modifier cannot roll on this base type.';
            }

            $desecrated += $this->countsDesecrated($mod) ? 1 : 0;
        }

        if ($desecrated > 1 && ! $corrupted) {
            $errors[] = 'Only a corrupted item carries more than one desecrated modifier.';
        }

        if ($this->countBloodforged(array_values(array_filter(array_column($stats, 'modId'), is_string(...)))) > 1) {
            $errors[] = 'An item carries at most one Bloodforged modifier.';
        }

        // An anointment or a corruption's implicit goes on any item, kept as text.
        if ($rarity === 'normal' && array_sum($counts) > 0) {
            $errors[] = 'A normal item cannot carry modifiers.';
        } elseif ($rarity !== 'normal') {
            foreach (['prefix', 'suffix'] as $type) {
                if ($counts[$type] > $limits[$type]) {
                    $errors[] = "This item carries at most {$limits[$type]} {$type} modifier".($limits[$type] === 1 ? '' : 's').'.';
                }
            }

            if (isset($limits['total']) && $limits['total'] < $counts['prefix'] + $counts['suffix']) {
                $errors[] = "This item carries at most {$limits['total']} modifiers.";
            }
        }

        if (count($families) !== count(array_unique($families))) {
            $errors[] = 'Two modifiers share a mutual-exclusion group.';
        }

        return array_values(array_unique($errors));
    }

    /**
     * Whether a mod goes on an item, as mod-extractor's `goesOn` reads it: it rolls there
     * ({@see canRoll}), desecration puts it there ({@see canDesecrate}), a Bloodmark turned
     * into it, whatever the item's domain (`canBloodforge`), or one of its
     * `sources` puts it there and it is of the item's domain - an essence's, or the
     * catalogue's own (the Runeforged gloves pool, trade-verified mods).
     *
     * @param  array{domain: string, domainId?: ?int, level: int, spawnWeights: list<array{tag: string, weight: int}>, sources?: list<ModSource>, itemClasses?: list<string>}  $mod
     * @param  list<string>  $tags  the item's tags: its base's and its runes'
     */
    private function goesOn(array $mod, int|string|null $modDomain, array $tags, ?string $itemClass, ?string $rarity, ?int $itemLevel, ?string $base): bool
    {
        return ($this->canRoll($mod, $modDomain, $tags) && $this->keptToClasses($mod, $tags, $itemClass, $base))
            || $this->canDesecrate($mod, $tags, $itemClass, $rarity, $itemLevel)
            || (self::isBloodforged($mod) && (self::matchingWeight($mod, $tags)['weight'] ?? 0) > 0)
            || (self::inDomain($mod, $modDomain) && $this->fittingSource($mod, $tags, $itemClass, $base) !== null
                // Desecrated on the gloves, before they turned into Fists of Stone: on a rare item only.
                && ($rarity === null || $rarity === 'rare' || ! $this->countsDesecrated($mod)));
    }

    /**
     * Whether a mod rolls on an item (mod-extractor's `canRoll`): its domain is the
     * item's - a base only takes mods of its own `modDomain`, and mods of foreign domains
     * (Monster, Heist, …) carry a positive default weight - and its spawn weight there is
     * above 0.
     *
     * @param  array{domain: string, domainId?: ?int, spawnWeights: list<array{tag: string, weight: int}>}  $mod
     * @param  list<string>  $tags
     */
    private function canRoll(array $mod, int|string|null $modDomain, array $tags): bool
    {
        return self::inDomain($mod, $modDomain) && (self::matchingWeight($mod, $tags)['weight'] ?? 0) > 0;
    }

    /**
     * Whether a mod is of the item's domain: by its number (`domainId`, which tells apart
     * the domains dat-schema leaves unnamed), or by its name on data from before it.
     *
     * @param  array{domain: string, domainId?: ?int}  $mod
     */
    private static function inDomain(array $mod, int|string|null $modDomain): bool
    {
        return ($mod['domainId'] ?? $mod['domain']) === $modDomain;
    }

    /**
     * Whether a mod that rolls on the item fits its item class: data from before mod
     * sources gave a pool a weight on a tag every equipment class shares (runeforged)
     * and kept it to its `itemClasses`.
     *
     * @param  array{sources?: list<ModSource>, itemClasses?: list<string>}  $mod
     * @param  list<string>  $tags
     */
    private function keptToClasses(array $mod, array $tags, ?string $itemClass, ?string $base): bool
    {
        return isset($mod['sources']) || ($mod['itemClasses'] ?? []) === [] || $this->fittingSource($mod, $tags, $itemClass, $base) !== null;
    }

    /**
     * Whether desecration puts a mod on an item (mod-extractor's `canDesecrate`): a
     * desecrated mod whose spawn weight there is above 0, whatever the item's domain, on
     * a rare item where the rarity is known, by one of the bones that fit the item, read
     * with the tag that bone gives it. Without bones in the data (from before them), or
     * without an item class to pick one by, the item's own tags decide, jewellery's with
     * the breach bone's.
     *
     * @param  array{domain: string, domainId?: ?int, level: int, spawnWeights: list<array{tag: string, weight: int}>}  $mod
     * @param  list<string>  $tags
     */
    private function canDesecrate(array $mod, array $tags, ?string $itemClass, ?string $rarity, ?int $itemLevel): bool
    {
        if (! self::isDesecrated($mod) || ($rarity !== null && $rarity !== 'rare')) {
            return false;
        }

        $bones = $this->bones();

        if ($bones === null || $itemClass === null) {
            $tags = array_intersect(self::BREACH_BONE_BASES, $tags) === [] ? $tags : [...$tags, self::BREACH_BONE_TAG];

            return (self::matchingWeight($mod, $tags)['weight'] ?? 0) > 0;
        }

        return array_any($bones, static fn (array $bone): bool => self::boneFits($bone, $itemClass, $itemLevel)
            && $mod['level'] >= ($bone['minModLevel'] ?? 0)
            && (self::matchingWeight($mod, $bone['tag'] === null ? $tags : [...$tags, $bone['tag']])['weight'] ?? 0) > 0);
    }

    /**
     * Whether a bone desecrates an item (mod-extractor's `boneFits`): one of its item
     * classes, of a level within the bone's where it is known.
     *
     * @param  Bone  $bone
     */
    private static function boneFits(array $bone, string $itemClass, ?int $itemLevel): bool
    {
        return in_array($itemClass, $bone['itemClasses'], true)
            && ($itemLevel === null || $bone['maxItemLevel'] === null || $itemLevel <= $bone['maxItemLevel']);
    }

    /**
     * The lowest item level a mod goes on an item at (mod-extractor's `spawnLevel`): an
     * abyss mod of level 65 goes on from 1. Its level on data from before the field.
     *
     * @param  array{level: int, spawnLevel?: int}  $mod
     */
    private static function spawnLevel(array $mod): int
    {
        return $mod['spawnLevel'] ?? $mod['level'];
    }

    /**
     * Whether a mod counts among an item's desecrated ones: one of Fists of Stone as the
     * ordinary mod it was on the gloves (mod-extractor's `countedMod`).
     *
     * @param  array{domain: string, domainId?: ?int, transformedFrom?: string}  $mod
     */
    private function countsDesecrated(array $mod): bool
    {
        return self::isDesecrated($this->index()[$mod['transformedFrom'] ?? ''] ?? $mod);
    }

    /**
     * Whether a mod is a desecrated one (mod-extractor's `isDesecrated`).
     *
     * @param  array{domain: string, domainId?: ?int}  $mod
     */
    private static function isDesecrated(array $mod): bool
    {
        return isset($mod['domainId'])
            ? $mod['domainId'] === self::DESECRATED_DOMAIN_ID
            : $mod['domain'] === self::DESECRATED_DOMAIN;
    }

    /**
     * @param  array{domainId?: ?int, ...}  $mod
     */
    private static function isBloodforged(array $mod): bool
    {
        return ($mod['domainId'] ?? null) === self::BLOODFORGED_DOMAIN_ID;
    }

    /**
     * How the first of the mod's sources that puts it on the item is known ("essence",
     * "trade listing", ...), or null when none does (mod-extractor's `sourceFits`): the
     * item's class is one of the source's, and the item has one of its tags and is of
     * one of its bases where it names any. A null $itemClass or $base (none chosen) lets any fit.
     *
     * @param  array{sources?: list<ModSource>, itemClasses?: list<string>}  $mod
     * @param  list<string>  $tags
     */
    private function fittingSource(array $mod, array $tags, ?string $itemClass, ?string $base): ?string
    {
        foreach (self::sourcesOf($mod) as $source) {
            $classFits = $itemClass === null || in_array($itemClass, $source['itemClasses'], true);
            $tagFits = ! isset($source['tags']) || array_intersect($source['tags'], $tags) !== [];

            $baseFits = ! isset($source['bases']) || $base === null || in_array($base, $source['bases'], true);

            if ($classFits && $tagFits && $baseFits) {
                return $source['source'];
            }
        }

        return null;
    }

    /**
     * A mod's sources. Data extracted before them gated an essence-only mod by its
     * `itemClasses` alone, which reads as one essence source.
     *
     * @param  array{sources?: list<ModSource>, itemClasses?: list<string>}  $mod
     * @return list<ModSource>
     */
    private static function sourcesOf(array $mod): array
    {
        if (isset($mod['sources'])) {
            return $mod['sources'];
        }

        $classes = $mod['itemClasses'] ?? [];

        return $classes !== [] ? [['itemClasses' => $classes, 'source' => 'essence']] : [];
    }

    /**
     * The first spawn weight whose tag the item has (mod-extractor's `spawnWeight`), or
     * null when none matches. Every item has `default`. First-match order is GGG's own semantics: an earlier
     * zero for one of the item's tags excludes the mod even when a later tag would allow it.
     *
     * @param  array{spawnWeights: list<array{tag: string, weight: int}>}  $mod
     * @param  list<string>  $tags
     * @return array{tag: string, weight: int}|null
     */
    private static function matchingWeight(array $mod, array $tags): ?array
    {
        foreach ($mod['spawnWeights'] as $weight) {
            if ($weight['tag'] === 'default' || in_array($weight['tag'], $tags, true)) {
                return $weight;
            }
        }

        return null;
    }

    /**
     * Fit values stored against an older scale of the mod's rolls back into their live
     * ranges: a value out of range takes the roll's only value when the roll is fixed,
     * or its negation when that fits (a "reduced" roll once stored as -50, now 50). Any
     * other value is left as is, so a genuinely wrong one still fails validation.
     *
     * @param  list<mixed>  $values
     * @return list<mixed>
     */
    public function fitValues(string $modId, array $values, bool $sanctified = false): array
    {
        $mod = $this->index()[$modId] ?? null;

        if ($mod === null) {
            return $values;
        }

        $rolls = $mod['rolls'];

        if (count($rolls) !== count($values) || ($sanctified && self::valuesInRange(Sanctified::rolls($mod), $values))) {
            return $values;
        }

        foreach ($rolls as $index => $roll) {
            $value = $values[$index];

            if ((! is_int($value) && ! is_float($value)) || ($value >= $roll['min'] && $value <= $roll['max'])) {
                continue;
            }

            if ($roll['min'] === $roll['max']) {
                $values[$index] = $roll['min'];
            } elseif (-$value >= $roll['min'] && -$value <= $roll['max']) {
                $values[$index] = -$value;
            }
        }

        return $values;
    }

    /**
     * Whether the author's values fit the tier's rolls: one value per roll, each within
     * its `[min, max]`.
     *
     * @param  list<array{stat: string, min: int, max: int}>  $rolls
     * @param  list<mixed>  $values
     */
    private static function valuesInRange(array $rolls, array $values): bool
    {
        if (count($values) !== count($rolls)) {
            return false;
        }

        foreach ($rolls as $index => $roll) {
            $value = $values[$index];

            if (! is_numeric($value) || $value < $roll['min'] || $value > $roll['max']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Preview one or more stat lines with every number replaced by `#`, so an affix's
     * tiers collapse to one stable, number-free label (`+#% to Cold Resistance`).
     *
     * @param  list<string>  $stats
     */
    private static function previewLine(array $stats): string
    {
        $line = implode(', ', $stats);
        // Collapse ranged rolls "(46-50)" first, then any remaining bare numbers.
        $line = (string) preg_replace('/\(-?\d+(?:\.\d+)?--?\d+(?:\.\d+)?\)/', '#', $line);

        return (string) preg_replace('/-?\d+(?:\.\d+)?/', '#', $line);
    }

    /**
     * The client-facing projection of a stored mod: its lines and rolls, and where it rolls
     * (domain, spawn weights, sources, families), which poe2-toolkit's assembleItem checks an
     * item by.
     *
     * @param  array{id: string, name: string, domain: string, domainId?: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel?: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string, families: list<string>, transformedFrom?: string, spawnWeights: list<array{tag: string, weight: int}>, desecrated?: bool, sources?: list<ModSource>, itemClasses?: list<string>}  $mod
     * @return array{id: string, name: string, domain: string, domainId: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup: list<string>, rawRolls: list<array{stat: string, min: int|float, max: int|float}>|null, families: list<string>, spawnWeights: list<array{tag: string, weight: int}>, sources: list<ModSource>}
     */
    private function present(array $mod): array
    {
        return [
            'id' => $mod['id'],
            'name' => $mod['name'],
            'domain' => $mod['domain'],
            'domainId' => $mod['domainId'] ?? null,
            'group' => $mod['group'],
            'type' => $mod['type'],
            'tier' => $mod['tier'],
            'level' => $mod['level'],
            'spawnLevel' => self::spawnLevel($mod),
            'stats' => $mod['stats'],
            'rolls' => $mod['rolls'],
            ...self::tooltipFields($mod),
            'families' => $mod['families'],
            ...$this->transformedFrom($mod),
            'spawnWeights' => $mod['spawnWeights'],
            'sources' => self::sourcesOf($mod),
        ];
    }

    /**
     * The ordinary mod one of Fists of Stone was on the gloves, by what item-core counts it
     * by beyond the mod's own type and families: its domain. Empty for any other mod.
     *
     * @param  array{transformedFrom?: string}  $mod
     * @return array{transformedFrom?: array{id: string, domain: string, domainId: ?int}}
     */
    private function transformedFrom(array $mod): array
    {
        $ordinary = $this->index()[$mod['transformedFrom'] ?? ''] ?? null;

        return $ordinary === null ? [] : ['transformedFrom' => ['id' => $ordinary['id'], 'domain' => $ordinary['domain'], 'domainId' => $ordinary['domainId'] ?? null]];
    }

    /**
     * What the item tooltip (tooltip-core) reads of a mod beyond the picker's own fields:
     * its lines with their keyword links and its rolls on the raw stat scale. The
     * catalogue that carries the links leaves `rawRolls` out where they are `rolls`;
     * data from before it says nothing of the raw scale, so `rawRolls` is null there.
     *
     * @param  array{stats: list<string>, rolls: list<array{stat: string, min: int|float, max: int|float}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string}  $mod
     * @return array{statsMarkup: list<string>, rawRolls: list<array{stat: string, min: int|float, max: int|float}>|null, tagIds?: list<string>, radiusPassives?: string}
     */
    private static function tooltipFields(array $mod): array
    {
        if (! array_key_exists('statsMarkup', $mod)) {
            return ['statsMarkup' => $mod['stats'], 'rawRolls' => null];
        }

        return [
            'statsMarkup' => $mod['statsMarkup'],
            'rawRolls' => $mod['rawRolls'] ?? $mod['rolls'],
            'tagIds' => $mod['tagIds'] ?? [],
            // The passives in a jewel's radius it is for: tooltip-core writes the sentence `stats` has.
            ...(isset($mod['radiusPassives']) ? ['radiusPassives' => $mod['radiusPassives']] : []),
        ];
    }

    /**
     * @return array<string, array{id: string, name: string, domain: string, domainId?: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel?: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string, families: list<string>, transformedFrom?: string, spawnWeights: list<array{tag: string, weight: int}>, desecrated?: bool, sources?: list<ModSource>, itemClasses?: list<string>}>
     */
    private function index(): array
    {
        if ($this->byId !== null) {
            return $this->byId;
        }

        $byId = [];

        foreach ($this->all() as $mod) {
            $byId[$mod['id']] = $mod;
        }

        return $this->byId = $byId;
    }

    /**
     * @return list<array{id: string, name: string, domain: string, domainId?: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel?: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string, families: list<string>, transformedFrom?: string, spawnWeights: list<array{tag: string, weight: int}>, desecrated?: bool, sources?: list<ModSource>, itemClasses?: list<string>}>
     */
    private function all(): array
    {
        return $this->mods ??= $this->remembered('mods', function (): array {
            $disk = $this->disk ?? Storage::disk('game-data');

            if (! $disk->exists('resources/poe2/ggpk/mods.json')) {
                return [];
            }

            $decoded = json_decode((string) $disk->get('resources/poe2/ggpk/mods.json'), true);

            if (! is_array($decoded)) {
                return [];
            }

            /** @var list<array{id: string, name: string, domain: string, domainId?: ?int, group: ?string, type: string, tier: ?int, level: int, spawnLevel?: int, stats: list<string>, rolls: list<array{stat: string, min: int, max: int}>, statsMarkup?: list<string>, rawRolls?: list<array{stat: string, min: int|float, max: int|float}>, tagIds?: list<string>, radiusPassives?: string, families: list<string>, transformedFrom?: string, spawnWeights: list<array{tag: string, weight: int}>, desecrated?: bool, sources?: list<ModSource>, itemClasses?: list<string>}> $decoded */
            // Data from before the catalogue kept a desecrated mod's own domain wrote it
            // under "Item" with a `desecrated` flag.
            return array_map(
                static fn (array $mod): array => ($mod['desecrated'] ?? false) === true
                    ? ['domain' => self::DESECRATED_DOMAIN] + $mod
                    : $mod,
                $decoded,
            );
        });
    }

    /**
     * What the game calls the values of a stat that picks something by its number, by value
     * (see {@see StatNames}).
     *
     * @return array<int, string>
     */
    public function namesOf(string $stat): array
    {
        $this->names ??= $this->remembered('stat_names', function (): array {
            $disk = $this->disk ?? Storage::disk('game-data');
            $path = 'resources/poe2/ggpk/stat_names.json';
            $decoded = $disk->exists($path) ? json_decode((string) $disk->get($path), true) : null;

            return is_array($decoded) ? $decoded : [];
        });

        return $this->names[$stat] ?? [];
    }

    /**
     * The Abyssal bones (mod-extractor's `bones`), or null on data from before them.
     *
     * @return list<Bone>|null
     */
    private function bones(): ?array
    {
        $this->bones ??= $this->remembered('bones', function (): array|false {
            $disk = $this->disk ?? Storage::disk('game-data');

            if (! $disk->exists('resources/poe2/ggpk/bones.json')) {
                return false;
            }

            /** @var list<Bone>|null $decoded */
            $decoded = json_decode((string) $disk->get('resources/poe2/ggpk/bones.json'), true);

            return is_array($decoded) ? $decoded : false;
        });

        return $this->bones === false ? null : $this->bones;
    }

    /**
     * Build the mod list once, caching it across requests (keyed by the data version)
     * when a cache is available; otherwise build in-process every call.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $build
     * @return TValue
     */
    private function remembered(string $key, Closure $build): mixed
    {
        if ($this->cache === null) {
            return $build();
        }

        return $this->cache->rememberForever("mods.{$key}:{$this->dataVersion}:".self::CACHE_SCHEMA, $build);
    }
}
