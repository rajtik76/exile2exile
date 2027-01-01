<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\GameData\GameDataStore;
use App\Pob\GameData\GemCatalog;
use App\Pob\GameData\ItemCatalog;
use App\Pob\GameData\JewelLimits;
use App\Pob\GameData\NotableCatalog;
use App\Pob\GameData\OtherBases;
use App\Pob\GameData\PickedRollLines;
use App\Pob\GameData\ReferenceResolver;
use App\Pob\GameData\RolledStatLines;
use App\Pob\GameData\RuneCatalog;
use App\Pob\GameData\StatLineFormats;
use App\Pob\GameData\StatNames;
use App\Pob\GameData\TransformedGloves;
use App\Pob\GameData\UniqueCatalog;
use App\Pob\GameData\UniqueModCatalog;
use App\Pob\GameData\VariableJewels;
use App\Pob\Uniques\ManualUniqueStore;
use App\Pob\Uniques\PobUniqueStore;
use App\Pob\Uniques\UniqueModLine;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Resolves canonical build identifiers (gem ids, item base types) to icon URLs.
 *
 * This is the seam between the build model and its art: it maps the
 * {@see Gem::$icon} / {@see EquippedItem::$icon} fields onto locally vendored
 * PoE2 game icons.
 *
 * A facade over the per-domain catalogues in {@see GameData}: gems, items,
 * runes, uniques and notables each live in their own class, with reference
 * search/resolution composed on top by {@see ReferenceResolver}.
 *
 * @phpstan-import-type ReferenceEntry from ReferenceResolver
 * @phpstan-import-type GemScaling from GemCatalog
 * @phpstan-import-type JewelLimit from JewelLimits
 */
final readonly class IconResolver
{
    private const string QUEST_REWARDS = 'public/tree/current/quest-rewards.json';

    private const string ASCENDANCY_SKILLS = 'public/tree/current/ascendancy-skills.json';

    private const string JEWEL_SOCKET_STAT = 'dummy_display_stat_rune_create_jewel_socket';

    private GemCatalog $gems;

    private ItemCatalog $items;

    private RuneCatalog $runes;

    private UniqueCatalog $uniques;

    private UniqueModCatalog $uniqueMods;

    private NotableCatalog $notables;

    private EnchantCatalog $enchants;

    private JewelLimits $jewelLimits;

    private TransformedGloves $transformedGloves;

    private OtherBases $otherBases;

    private ReferenceResolver $references;

    private RolledStatLines $rolledStatLines;

    private StatLineFormats $statLineFormats;

    private GameDataStore $store;

    /**
     * The derived indices are built from multi-MB GGPK JSON. When a cache is given
     * (the container binding passes one, keyed by the data version) each index is
     * built once and reused across requests. Container-free callers (unit tests, the
     * import path) pass no cache and simply build in-process.
     */
    public function __construct(
        ?Cache $cache = null,
        string $dataVersion = 'dev',
        ?PobUniqueStore $pobUniqueStore = null,
        GemRequirements $gemRequirements = new GemRequirements,
        ?GameDataStore $store = null,
        ?ManualUniqueStore $manualUniqueStore = null,
    ) {
        $store ??= new GameDataStore($cache, $dataVersion);
        $this->store = $store;

        $this->gems = new GemCatalog($store, $gemRequirements);
        $this->items = new ItemCatalog($store);
        $this->runes = new RuneCatalog($store);
        $this->statLineFormats = new StatLineFormats($store);
        $this->uniqueMods = new UniqueModCatalog($store, $this->statLineFormats);
        $this->notables = new NotableCatalog($store);
        $statNames = new StatNames($store);
        $variableJewels = new VariableJewels($store, $this->notables, $this->gems, $this->uniqueMods, $statNames);
        $this->uniques = new UniqueCatalog($pobUniqueStore, $manualUniqueStore, $store, $this->items, $this->uniqueMods, $this->gems, $variableJewels, new PickedRollLines($this->uniqueMods, $statNames));
        $this->enchants = new EnchantCatalog($store, $this->uniqueMods, $this->items);
        $this->jewelLimits = new JewelLimits($this->items);
        $this->transformedGloves = new TransformedGloves($this->items, $this->uniqueMods);
        $this->otherBases = new OtherBases($this->items);
        $this->rolledStatLines = new RolledStatLines($store);
        $this->references = new ReferenceResolver(
            $this->gems,
            $this->items,
            $this->runes,
            $this->uniques,
            $this->notables,
            $this->uniqueMods,
            $this->enchants,
            $this->jewelLimits,
            $this->transformedGloves,
            $this->otherBases,
        );
    }

    /**
     * Mods worded at their rolls (see {@see RolledStatLines::render}).
     *
     * @param  array<string, array{stats: list<string>, rolls: list<array{int|float, int|float}>}>  $mods
     * @return array<string, list<string>>
     */
    public function rolledStatLines(array $mods): array
    {
        return $this->rolledStatLines->render($mods);
    }

    /**
     * The passives quests grant, by the id PoB and the plan name them by; none for data from
     * before the tree extract listed them.
     *
     * @return array<int, array{name: string, stats: list<string>, choiceOf?: int}>
     */
    public function questRewards(): array
    {
        return array_column($this->store->loadJson(self::QUEST_REWARDS), null, 'skill');
    }

    public function enchants(): EnchantCatalog
    {
        return $this->enchants;
    }

    public function statLineFormats(): StatLineFormats
    {
        return $this->statLineFormats;
    }

    /**
     * Build every derived index into the cache, so no request has to build one (see
     * the poe2:warm-game-data command).
     */
    public function warm(): void
    {
        $this->gems->warm();
        $this->items->ids();
        $this->runes->all();
        $this->notables->all();
        $this->warmUniques();
    }

    /** The part of {@see warm()} a sync of the unique definitions makes anew. */
    public function warmUniques(): void
    {
        $this->uniques->warm();
    }

    /**
     * Web path to a gem's icon, or null when the gem is unknown or its art is missing.
     */
    public function gemIcon(?string $gemId): ?string
    {
        return $this->gems->icon($gemId);
    }

    /**
     * Gem socket colour as a single letter: b (int), g (dex), r (str), w (white).
     */
    public function gemColor(?string $gemId): ?string
    {
        return $this->gems->color($gemId);
    }

    /**
     * Human label for a gem's type: "Skill Gem", "Support Gem" or "Meta Skill Gem".
     */
    public function gemCategory(?string $gemId): ?string
    {
        return $this->gems->category($gemId);
    }

    /**
     * Readable gem description (see {@see GemCatalog::description}).
     */
    public function gemDescription(?string $gemId): ?string
    {
        return $this->gems->description($gemId);
    }

    /**
     * Gem tags (e.g. attack, projectile, melee), in reference-data order.
     *
     * @return list<string>
     */
    public function gemTags(?string $gemId): array
    {
        return $this->gems->tags($gemId);
    }

    /**
     * How far the gem's level and quality go (see {@see GemCatalog::limits}).
     *
     * @return array{minLevel: int, level: int, corruptible: bool, levelFromCorruption: int, quality: int}|null
     */
    public function gemLimits(?string $gemId, bool $corrupted = false): ?array
    {
        return $this->gems->limits($gemId, $corrupted);
    }

    /**
     * Per-level tooltip scaling for a gem (see {@see GemCatalog::scaling}).
     *
     * @return GemScaling|null
     */
    public function gemScaling(?string $gemId): ?array
    {
        return $this->gems->scaling($gemId);
    }

    /**
     * A gem's level and attribute requirement by gem level (see {@see GemCatalog::requirement}).
     *
     * @return array{levels: array<int, array{requiredLevel: int, str: int, dex: int, int: int}>}|null
     */
    public function gemRequirement(?string $gemId): ?array
    {
        return $this->gems->requirement($gemId);
    }

    /**
     * Web path to an equipment base type's icon, or null when the base type is
     * unknown or its art is missing from the locally vendored Art/** tree.
     */
    public function itemIcon(?string $baseType): ?string
    {
        return $this->items->icon($baseType);
    }

    /**
     * Extract a known base type from a magic item's full affixed name (see
     * {@see ItemCatalog::matchBaseType}).
     */
    public function matchBaseType(?string $name): ?string
    {
        return $this->items->matchBaseType($name);
    }

    /**
     * Whether a name is a real GGPK base type, matched exactly (see
     * {@see ItemCatalog::knowsBaseType}).
     */
    public function knowsBaseType(?string $name): bool
    {
        return $this->items->knowsBaseType($name);
    }

    /**
     * Keep only the names that are real GGPK base types, preserving order.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public function keepKnownBaseTypes(array $names): array
    {
        return $this->items->keepKnownBaseTypes($names);
    }

    /**
     * Whether an equipment base type is a two-handed weapon.
     */
    public function isTwoHanded(?string $baseType): bool
    {
        return $this->items->isTwoHanded($baseType);
    }

    /**
     * A base type's mod-matching tags (see {@see ItemCatalog::tags}).
     *
     * @return list<string>
     */
    public function itemTags(?string $baseType): array
    {
        return $this->items->tags($baseType);
    }

    /**
     * The tags the runes in an item's sockets give it (see {@see RuneCatalog::augmentTags}),
     * beside its base's {@see itemTags}. Empty for an unknown base.
     *
     * @param  list<string>  $runes
     * @return list<string>
     */
    public function augmentTags(?string $baseType, array $runes): array
    {
        $base = $runes === [] ? null : $this->items->augmentBase($baseType);

        return $base === null ? [] : $this->runes->augmentTags($base, $runes);
    }

    /**
     * The rolls an item has beside its own mods: its base's implicits' (see
     * {@see ItemCatalog::implicitRolls}) and what the runes in its sockets give it.
     *
     * @param  list<string>  $runes
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    public function itemImplicitRolls(?string $baseType, array $runes = []): array
    {
        return [...$this->items->implicitRolls($baseType), ...$this->augmentRolls($baseType, $runes)];
    }

    /**
     * @param  list<string>  $runes
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    private function augmentRolls(?string $baseType, array $runes): array
    {
        $base = $runes === [] ? null : $this->items->augmentBase($baseType);

        return $base === null ? [] : $this->runes->augmentRolls($base, $runes);
    }

    /**
     * The jewel sockets an item has, as item-core's `jewelSocketLimit` counts them: its
     * unique's own (Tabula Rasa's six) or its base's (a Bejewelled sword's one, Oro's
     * Sacrifice's), and those a
     * rune makes (Cadigan's Epiphany's one on gloves).
     *
     * @param  array{type?: mixed, id?: mixed}|null  $base
     * @param  list<string>  $runes
     */
    public function jewelSockets(?array $base, array $runes): int
    {
        $id = is_string($base['id'] ?? null) ? $base['id'] : null;

        if (($base['type'] ?? null) !== 'unique') {
            return $this->items->jewelSockets($id) + $this->jewelSocketsMade($id, $runes);
        }

        $definition = $id === null ? null : $this->uniqueDefinition($id);

        return max((int) ($definition['jewelSockets'] ?? 0), $this->items->jewelSockets($definition['base'] ?? null)) + $this->jewelSocketsMade($definition['base'] ?? null, $runes);
    }

    /**
     * @param  list<string>  $runes
     */
    private function jewelSocketsMade(?string $baseType, array $runes): int
    {
        return (int) array_sum(array_column(array_filter(
            $this->augmentRolls($baseType, $runes),
            static fn (array $roll): bool => $roll['stat'] === self::JEWEL_SOCKET_STAT,
        ), 'max'));
    }

    /**
     * A base type's GGPK mod domain (see {@see ItemCatalog::modDomain}).
     */
    public function itemModDomain(?string $baseType): int|string|null
    {
        return $this->items->modDomain($baseType);
    }

    /**
     * The mod domain shared by the normal bases in the given equipment categories
     * (see {@see ItemCatalog::categoryDomain}).
     *
     * @param  list<string>  $categories
     */
    public function categoryDomain(array $categories): int|string|null
    {
        return $this->items->categoryDomain($categories);
    }

    /**
     * A base type's rendered implicit modifier lines (see {@see ItemCatalog::implicits}).
     *
     * @return list<string>
     */
    public function itemImplicits(?string $baseType): array
    {
        return $this->items->implicits($baseType);
    }

    /**
     * The union of mod-matching tags across every normal base in the given equipment
     * categories (see {@see ItemCatalog::categoryTags}).
     *
     * @param  list<string>  $categories
     * @return list<string>
     */
    public function categoryTags(array $categories): array
    {
        return $this->items->categoryTags($categories);
    }

    /**
     * Whether the given name is a known non-unique base type (any rarity item the
     * author can build on: normal/magic/rare gear).
     */
    public function isBaseType(?string $name): bool
    {
        return $this->items->isBaseType($name);
    }

    /**
     * Whether a display name is a known unique item (as opposed to a normal base
     * type), or null when the name is unknown to the GGPK item mapping.
     */
    public function isUnique(?string $name): ?bool
    {
        return $this->items->isUnique($name);
    }

    /**
     * Whether an id names a unique item, in GGPK or only in Path of Building's catalogue
     * (see {@see ReferenceResolver::knowsUnique}).
     */
    public function knowsUnique(string $id): bool
    {
        return $this->references->knowsUnique($id);
    }

    /**
     * Base attribute requirements (str/dex/int) for a base type, or null if unknown.
     *
     * @return array{str: int, dex: int, int: int}|null
     */
    public function itemRequirements(?string $baseType): ?array
    {
        return $this->items->requirements($baseType);
    }

    /**
     * A base type's own defensive stats (see {@see ItemCatalog::armour}).
     *
     * @return array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null
     */
    public function itemArmour(?string $baseType): ?array
    {
        return $this->items->armour($baseType);
    }

    /**
     * The item class of a base type (e.g. "Crossbow", "Ring"), or null if unknown.
     */
    public function itemClass(?string $baseType): ?string
    {
        return $this->items->itemClass($baseType);
    }

    /**
     * Which hand an item's base goes in (see {@see ItemCatalog::handKind}): a unique's by
     * its synced base type. Null for an unknown base.
     *
     * @param  array{type: string, id: string}  $base
     * @return array{itemClass: ?string, inventoryType: ?string, twoHanded: bool}|null
     */
    public function itemHandKind(array $base): ?array
    {
        return $this->items->handKind($base['type'] === 'unique' ? $this->uniques->baseType($base['id']) : $base['id']);
    }

    /**
     * The limits of an item's base (see {@see ItemCatalog::limits}): a unique's by its
     * synced base type, with the sockets of its own (a Darkness Enthroned's two, on a belt
     * that takes none). Null for an unknown base or one the data has no limits of.
     *
     * @param  array{type: string, id: string}  $base
     * @return array{socketCap: int, rarities: list<string>|null, cells: int}|null
     */
    public function itemLimits(array $base): ?array
    {
        if ($base['type'] !== 'unique') {
            return $this->items->limits($base['id']);
        }

        $limits = $this->items->limits($this->uniques->baseType($base['id']));

        return $limits === null ? null : [
            ...$limits,
            'socketCap' => max($limits['socketCap'], (int) ($this->uniqueDefinition($base['id'])['sockets'] ?? 0)),
        ];
    }

    /**
     * The rune-extractor's entry for an augment (rune, soul core, idol), or null if unknown.
     *
     * @return array{name: string, levelRequirement: ?int, effects: list<string>, bonded: list<string>}|null
     */
    public function runeData(?string $name): ?array
    {
        return $this->runes->data($name);
    }

    /** The id of the augment of the name (see {@see RuneCatalog::idOf}). */
    public function runeNamed(string $name): ?string
    {
        return $this->runes->idOf($name);
    }

    /**
     * Every augment's reference (rune, soul core, idol), keyed as the planner's reference
     * map keys them (`rune:<id>`): what the editor finds the augments of a pasted item's
     * rune lines among.
     *
     * @return array<string, ReferenceEntry>
     */
    public function runeReferences(): array
    {
        $references = [];

        foreach (array_keys($this->runes->all()) as $id) {
            $reference = $this->references->resolve('rune', (string) $id);

            if ($reference !== null) {
                $references['rune:'.$id] = $reference;
            }
        }

        return $references;
    }

    /**
     * Icon for a rune (soul core). Runes carry no art of their own - the icon lives
     * on the matching SoulCore base type in the item table, of the same id.
     */
    public function runeIcon(?string $id): ?string
    {
        return $this->items->icon($id);
    }

    /**
     * A unique's definition (see {@see UniqueCatalog::find}), null when neither list has it; of
     * gloves worn as Fists of Stone (`$onBase`) the one they have there ({@see TransformedGloves}),
     * of one on another base the one with that base's implicits ({@see OtherBases}).
     *
     * @return array<string, mixed>|null
     */
    public function uniqueDefinition(string $key, ?string $onBase = null): ?array
    {
        $definition = $this->uniques->find($key);

        return match (true) {
            $definition === null || $onBase === null => $definition,
            $this->transformedGloves->fits($definition, $onBase) => $this->transformedGloves->definition($definition, $onBase),
            in_array($onBase, $this->otherBases->of($definition), true) => $this->otherBases->definition($definition, $onBase),
            default => $definition,
        };
    }

    /**
     * The base an item of a unique is on in place of its definition's, null for one on that.
     *
     * @param  array<array-key, mixed>  $item
     */
    public static function otherBase(array $item): ?string
    {
        return array_find([$item['wornAs'] ?? null, $item['runeforgedBase'] ?? null], static fn (mixed $base): bool => is_string($base) && $base !== '');
    }

    /**
     * The definition an item is read by: its unique's as it is worn, with the Vaal modifiers
     * the item has (see {@see UniqueModCatalog::withVaal}); null for an item of none.
     *
     * @param  array<array-key, mixed>  $item  as stored or as posted
     * @return array<string, mixed>|null
     */
    public function itemDefinition(array $item): ?array
    {
        $base = is_array($item['base'] ?? null) ? $item['base'] : [];

        if (($base['type'] ?? null) !== 'unique' || ! is_string($base['id'] ?? null)) {
            return null;
        }

        $wornAs = is_string($item['wornAs'] ?? null) && $item['wornAs'] !== '' ? $item['wornAs'] : null;
        $definition = $this->uniqueDefinition($base['id'], self::otherBase($item));

        if ($definition === null || ! $this->takesVaalMods($base['id'])) {
            return $definition;
        }

        // Of transformed gloves, the lines the item lacks go by the ids of its own definition.
        $absent = $wornAs !== null && is_array($item['absentLines'] ?? null) ? $item['absentLines'] : [];
        $records = $absent === [] ? [] : $this->uniqueModRecords($definition);
        $definition['explicits'] = array_values(array_filter(
            $definition['explicits'] ?? [],
            static fn (array $line): bool => ! in_array($records[$line['id'] ?? '']['transformedFrom'] ?? null, $absent, true),
        ));

        return $this->uniqueMods->withVaal($definition, is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : []);
    }

    /** Whether a Vaal Cultivation Orb changes the unique: one of the Vaal. */
    public function takesVaalMods(string $unique): bool
    {
        return ($this->items->tooltipItem($unique)['origin']['id'] ?? null) === 'Vaal';
    }

    /**
     * The Vaal modifiers by id (see {@see UniqueModCatalog::vaal}).
     *
     * @return array<string, array<string, mixed>>
     */
    public function vaalMods(bool $isTransformed): array
    {
        return $this->uniqueMods->vaal($isTransformed);
    }

    /** Whether a base is Fists of Stone or its Runeforged one (see {@see TransformedGloves}). */
    public function isTransformedBase(?string $baseType): bool
    {
        return $this->items->isTransformed($baseType);
    }

    /** The name the game shows of a base, null for an unknown id. */
    public function baseName(?string $id): ?string
    {
        return $this->items->name($id);
    }

    /**
     * The bases of a base's name an author can pick (see {@see ItemCatalog::variants}).
     *
     * @return list<array{id: string, label: string}>
     */
    public function baseVariants(string $base): array
    {
        return $this->items->variants($base);
    }

    /** Whether the game lists other bases of the base's name, those only a unique is on too. */
    public function sharesName(string $base): bool
    {
        return count($this->items->tooltipItem($base)['baseVariants'] ?? []) > 1;
    }

    /**
     * The bases of a name, those only a unique is on too.
     *
     * @return list<string>
     */
    public function basesNamed(?string $name): array
    {
        return $this->items->basesNamed($name);
    }

    /**
     * The implicits of a base as the mods they are: their ids in the item's order and their
     * records.
     *
     * @return array{ids: list<string>, records: array<string, array<string, mixed>>}
     */
    public function baseImplicits(string $base): array
    {
        return [
            'ids' => $this->items->tooltipItem($base)['implicits'] ?? [],
            'records' => $this->items->implicitMods($base),
        ];
    }

    /**
     * The skills a base grants.
     *
     * @return list<array{gem: string, name: string, source: string, ...}>
     */
    public function grantedSkills(string $base): array
    {
        /** @var list<array{gem: string, name: string, source: string, ...}> $skills */
        $skills = $this->items->tooltipItem($base)['grantedSkills'] ?? [];

        return $skills;
    }

    /**
     * The skills a base grants one of (an Absent Amulet's); none for a base that grants what
     * it grants.
     *
     * @return list<array{gem: string, name: string, source: string, ...}>
     */
    public function skillChoices(string $base): array
    {
        $inherent = array_values(array_filter($this->grantedSkills($base), static fn (array $skill): bool => $skill['source'] === 'inherent'));

        return count($inherent) > 1 ? $inherent : [];
    }

    /**
     * Whether a unique of the original base is on another one: what runeforging made of it, or
     * another of the same name (Agnar's, which differ in their implicits).
     */
    public function isOtherBaseOf(string $base, ?string $original, bool $isCertain): bool
    {
        return $original !== null && $base !== $original && (
            $this->isRuneforgedOf($base, $original)
            || ($isCertain && $this->sharesName($base) && $this->baseName($base) === $this->baseName($original))
        );
    }

    /** Whether the base is what runeforging turns the other into: "Runemastered Viper Cap" of a Viper Cap. */
    public function isRuneforgedOf(string $base, string $original): bool
    {
        return in_array($base, $this->otherBases->runeforgedOf($original), true);
    }

    /** Whether something grants the gem's skill and no player cuts it; false for data that does not say. */
    public function isOnlyGranted(string $gemId): bool
    {
        $origins = $this->gems->origins($gemId);

        return $origins !== [] && ! in_array('uncut', $origins, true);
    }

    /** The gem a path, or the end of one, names (see {@see GemCatalog::idOf}). */
    public function gemId(string $path): ?string
    {
        return $this->gems->idOf($path);
    }

    /**
     * The gem each allocated passive of an ascendancy grants the skill of, by the passive.
     *
     * @param  ?string  $ascendancy  its id in the class catalogue
     * @param  list<int>  $allocated
     * @param  array<int, int>  $variantChoices
     * @return array<int, string>
     */
    public function ascendancySkills(?string $ascendancy, array $allocated, array $variantChoices): array
    {
        $skills = [];

        foreach ($this->store->loadJson(self::ASCENDANCY_SKILLS) as $skill) {
            if ($skill['ascendancy'] === $ascendancy && in_array($skill['node'], $allocated, true)) {
                $options = array_column($skill['options'] ?? [], 'gem', 'id');
                $gem = $skill['gem'] ?? $options[$variantChoices[$skill['node']] ?? array_key_first($options)] ?? null;

                if ($gem !== null) {
                    $skills[$skill['node']] = $gem;
                }
            }
        }

        return $skills;
    }

    /** The name of the gem's skill in an item's "Grants Skill" line (see {@see GemCatalog::grantedSkillName}). */
    public function grantedSkillName(string $gemId): ?string
    {
        return $this->gems->grantedSkillName($gemId);
    }

    /**
     * The gem whose skill an item's "Grants Skill" line names (see {@see GemCatalog::skillGemKey}).
     *
     * @param  list<string>  $known
     */
    public function skillGemKey(string $skillName, array $known = []): ?string
    {
        return $this->gems->skillGemKey($skillName, $known);
    }

    /**
     * The level and attributes a gem requires at each of its levels (see {@see GemCatalog::requirement}).
     *
     * @return array<int, array{requiredLevel: int, str: int, dex: int, int: int}>
     */
    public function gemRequirementsByLevel(string $gemId): array
    {
        return $this->gems->requirement($gemId)['levels'] ?? [];
    }

    /**
     * Which of the bases of a name an item is on: the one its text names by id, else the one
     * its implicit lines show (its implicits' lines, the skill its "Grants Skill" line names).
     * One only a unique is on is it for a unique alone. `certain` is false where several fit
     * alike, and `id` is then the first of them; `id` is null for a name no base has. Of a
     * unique's that fit alike it is the one with the fewest implicits the lines lack, and those
     * with the same implicits and skills are as good as one.
     *
     * @param  list<string>  $lines
     * @param  ?string  $id  the base the item's text names
     * @param  array{str: int, dex: int, int: int}|null  $requirements  what the text says the base requires, which leaves out the bases that require something else
     * @return array{id: ?string, certain: bool}
     */
    public function baseShown(string $name, array $lines, ?string $id = null, ?array $requirements = null, bool $isUnique = false): array
    {
        $bases = $this->items->basesNamed($name);

        if (! $isUnique) {
            $bases = array_values(array_filter($bases, $this->items->isBaseType(...)));
        }

        $named = $id === null ? null : array_find($bases, static fn (string $base): bool => MetadataPath::lastSegment($base) === MetadataPath::lastSegment($id));

        if ($named !== null || count($bases) < 2) {
            return ['id' => $named ?? $bases[0] ?? null, 'certain' => true];
        }

        $fitting = $requirements === null ? [] : array_values(array_filter($bases, fn (string $base): bool => $this->items->requirements($base) === $requirements));
        $bases = $fitting === [] ? $bases : $fitting;
        $scores = array_map(fn (string $base): int => $this->linesShown($base, $lines), $bases);
        $best = array_map(static fn (int $index): string => $bases[$index], array_keys($scores, max($scores), true));

        if ($isUnique && count($best) > 1) {
            $missing = array_map(fn (string $base): int => $this->implicitsMissing($base, $lines), $best);
            $best = array_map(static fn (int $index): string => $best[$index], array_keys($missing, min($missing), true));
            $given = array_unique(array_map(fn (string $base): string => (string) json_encode([$this->implicitLines($base), array_column($this->grantedSkills($base), 'name')]), $best));
            $best = count($given) === 1 ? [$best[0]] : $best;
        }

        return ['id' => $best[0], 'certain' => count($best) === 1 || ! $this->sharesName($best[0])];
    }

    /** @return list<string> */
    private function implicitLines(string $base): array
    {
        return array_merge([], ...array_column(array_values($this->items->implicitMods($base)), 'stats'));
    }

    /**
     * How many of the base's own implicit lines are not among an item's.
     *
     * @param  list<string>  $lines
     */
    public function implicitsMissing(string $base, array $lines): int
    {
        return count(array_filter(
            array_map(UniqueModLine::parse(...), $this->implicitLines($base)),
            static fn (UniqueModLine $template): bool => ! array_any($lines, static fn (string $line): bool => $template->matchConcrete($line) !== null),
        ));
    }

    /**
     * How many of an item's lines the base's own implicits and skills show.
     *
     * @param  list<string>  $lines
     */
    private function linesShown(string $base, array $lines): int
    {
        $templates = array_map(UniqueModLine::parse(...), $this->implicitLines($base));
        $skills = array_column($this->grantedSkills($base), 'name');

        return count(array_filter($lines, static function (string $line) use ($templates, $skills): bool {
            $skill = preg_match('/^Grants Skill: (?:Level \S+ )?(.+?)(?: \(Max Level \d+\))?$/', $line, $match) === 1 ? $match[1] : null;

            return ($skill !== null && in_array($skill, $skills, true)) || array_any($templates, static fn (UniqueModLine $template): bool => $template->matchConcrete($line) !== null);
        }));
    }

    /**
     * Every unique definition, keyed by the unique's id (see {@see UniqueCatalog::definitions}).
     *
     * @return array<string, array<string, mixed>>
     */
    public function uniqueDefinitions(): array
    {
        return $this->uniques->definitions();
    }

    /** Whether any unique definition is loaded (a PoB snapshot of definitions, the hand-kept list). */
    public function hasUniqueDefinitions(): bool
    {
        return $this->uniques->definitions() !== [];
    }

    /**
     * The mods a unique's definition names, keyed by id (see {@see UniqueModCatalog}).
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, array<string, mixed>>
     */
    public function uniqueModRecords(array $definition): array
    {
        return $this->uniqueMods->mods(UniqueModCatalog::idsOf($definition));
    }

    /**
     * A unique's base (see {@see UniqueCatalog::baseType}).
     */
    public function uniqueBaseType(?string $key): ?string
    {
        return $this->uniques->baseType($key);
    }

    /**
     * How many of a unique jewel a passive tree may hold (see {@see JewelLimits::of}).
     *
     * @return JewelLimit|null
     */
    public function uniqueJewelLimit(string $unique, ?string $base): ?array
    {
        return $this->jewelLimits->of($unique, $base);
    }

    /** The id of a unique by its shown name or its id (see {@see UniqueCatalog::idOf}). */
    public function uniqueId(string $name): string
    {
        return $this->uniques->idOf($name);
    }

    /** The name the game shows of a unique (see {@see UniqueCatalog::name}). */
    public function uniqueName(string $id): string
    {
        return $this->uniques->name($id);
    }

    /**
     * The base of an item by its id: the one a unique was runeforged or turned into, where it
     * can be on that one, else its own at the options picked.
     *
     * @param  array<array-key, mixed>  $item  as stored or as posted
     */
    public function itemBase(array $item): ?string
    {
        $id = is_string($item['base']['id'] ?? null) ? $item['base']['id'] : null;

        if ($id === null || ($item['base']['type'] ?? null) !== 'unique') {
            return $id;
        }

        $own = $this->uniques->baseAt($id, is_array($item['picks'] ?? null) ? $item['picks'] : []);
        $other = self::otherBase($item);
        $isOnOther = $other !== null && ($own === null
            || $this->isOtherBaseOf($other, $own, true)
            || ($this->uniqueDefinition($id, $other)['base'] ?? null) === $other);

        return $isOnOther ? $other : $own;
    }

    /**
     * Search the gem, rune and unique-item catalogues by name for the reference
     * picker (see {@see ReferenceResolver::search}).
     *
     * @param  list<string>  $types  any of 'gem', 'rune', 'unique'
     * @param  list<string>  $categories  restrict uniques to these base categories (e.g. equipment slots); empty = any
     * @param  ?string  $gemKind  restrict gems to a picker slot: 'skill' (active/spirit) or 'support'; null = any
     * @return list<ReferenceEntry>
     */
    public function searchReferences(string $query, array $types, array $categories = [], ?string $gemKind = null, int $limit = 20): array
    {
        return $this->references->search($query, $types, $categories, $gemKind, $limit);
    }

    /**
     * Resolve a single reference token (type + id) to its display data, or null when
     * the id is unknown or the type is unsupported.
     *
     * @return ReferenceEntry|null
     */
    public function resolveReference(string $type, string $id): ?array
    {
        return $this->references->resolve($type, $id);
    }
}
