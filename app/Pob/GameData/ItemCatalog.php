<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The item catalogue built from the GGPK-derived mapping, keyed by base type display
 * name: icons, equipment categories, mod-matching tags, implicits, requirements,
 * defensive stats and the item tooltip-core draws, for every base type and unique.
 *
 * @phpstan-type ImplicitMod array{name: ?string, generationType: string, level: int, stats: list<string>, statsMarkup: list<string>, rolls: list<array{stat: string, min: int|float, max: int|float, scalable?: false, described?: false}>, tagIds?: list<string>, transformedFrom?: ?string}
 * @phpstan-type TooltipItem array{rarity: string, classLabel: ?string, classLabelMarkup: ?string, req: array{str: int, dex: int, int: int}, armour: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, weapon: array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null, spirit: int, dropLevel: int, flavourText: list<string>|null, implicits: list<string>, flask: array<string, mixed>|null, grantedSkills: list<array<string, mixed>>, tags: list<string>, itemClass?: ?string, inventoryType?: ?string, classFlags?: list<string>|null, twoHanded?: bool, width?: ?int, height?: ?int, maxSockets?: ?int, maxQuality?: ?int, socketCap?: ?int, qualityCap?: ?int, socketsAs?: ?string, jewelSockets?: ?int, canBeCorrupted?: ?bool, canBeTwiceCorrupted?: ?bool, canBeFractured?: ?bool, unmodifiable?: ?bool, limit?: ?int, origin?: array{id: string, format: string}|null, rarities?: list<string>|null, modDomain?: ?string, modDomainId?: ?int, baseVariants?: list<array<string, mixed>>, variants?: list<array{icon: ?string}>}
 * @phpstan-type CoreFields array{itemClass: ?string, inventoryType: ?string, classFlags: list<string>|null, twoHanded: bool, width: ?int, height: ?int, maxSockets: ?int, maxQuality: ?int, socketCap: ?int, qualityCap: ?int, socketsAs: ?string, jewelSockets: ?int, canBeCorrupted: ?bool, canBeTwiceCorrupted: ?bool, canBeFractured: ?bool, unmodifiable: ?bool, limit: ?int, origin: array{id: string, format: string}|null, rarities: list<string>|null, modDomain: ?string, modDomainId: ?int}
 * @phpstan-type BaseRow array{id: string, itemId: ?string, uniqueOnly: bool, icon: ?string, implicits: list<string>, grantedSkills: list<array<string, mixed>>, tags: list<string>, req: array{str: int, dex: int, int: int}|null, armour: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, weapon: array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null, spirit: int, dropLevel: int, core: CoreFields}
 * @phpstan-type TooltipFields array{classLabel: ?string, classLabelMarkup: ?string, dropLevel: int, implicits: list<string>, flask: array<string, mixed>|null, grantedSkills: list<array<string, mixed>>, baseVariants: list<BaseRow>, variants: list<?string>}
 */
final class ItemCatalog
{
    /**
     * Spawn-weight tags no game table gives an item, which the planner gives jewellery:
     * the Kalguuran genesis tree's. Their weights zero only other jewellery (a ring mod
     * an amulet and a belt).
     */
    private const array JEWELLERY_CRAFT_TAGS = ['genesis_tree_caster', 'genesis_tree_minion'];

    /** The tags of the bases that take {@see JEWELLERY_CRAFT_TAGS}. */
    private const array JEWELLERY_TAGS = ['amulet', 'ring', 'belt'];

    /**
     * A base's gear category by its GGPK item class, for an era's data from before
     * item-extractor gave `gearCategory`: the same vocabulary, one- and two-handed
     * weapons under one category, non-gear classes absent.
     *
     * @var array<string, string>
     */
    private const array LEGACY_CLASS_CATEGORY = [
        'Body Armour' => 'Body Armour',
        'Helmet' => 'Helmet',
        'Gloves' => 'Gloves',
        'Boots' => 'Boots',
        'Amulet' => 'Amulet',
        'Ring' => 'Ring',
        'Belt' => 'Belt',
        'Talisman' => 'Talisman',
        'Shield' => 'Shield',
        'TowerShield' => 'Shield',
        'CrestShield' => 'Shield',
        'Targe' => 'Shield',
        'Buckler' => 'Shield',
        'Focus' => 'Focii',
        'Quiver' => 'Quiver',
        'One Hand Mace' => 'Mace',
        'Two Hand Mace' => 'Mace',
        'One Hand Axe' => 'Axe',
        'Two Hand Axe' => 'Axe',
        'One Hand Sword' => 'Sword',
        'Two Hand Sword' => 'Sword',
        'Claw' => 'Claw',
        'Dagger' => 'Dagger',
        'Flail' => 'Flail',
        'Spear' => 'Spear',
        'Bow' => 'Bow',
        'Crossbow' => 'Crossbow',
        'Staff' => 'Staff',
        'Warstaff' => 'Warstaff',
        'Sceptre' => 'Sceptre',
        'Wand' => 'Wand',
        'TrapTool' => 'Trap',
        // Life and mana flasks are separate slot categories so a life-flask slot never
        // offers a mana flask (and vice versa); they still share the "Flask" mod domain.
        'LifeFlask' => 'Life Flask',
        'ManaFlask' => 'Mana Flask',
        // Utility flasks are PoE2's charms (they take the charm slots), even though they
        // share the flask mod domain - the category is the slot grouping, not the domain.
        'UtilityFlask' => 'Charm',
        'Jewel' => 'Jewel',
    ];

    /**
     * @var array<string, ?string>|null Base type display name => icon web path (or null).
     */
    private ?array $itemIndex = null;

    /**
     * @var array<string, bool>|null Base type display name => is a two-handed weapon.
     */
    private ?array $twoHandedIndex = null;

    /**
     * @var array<string, ?string>|null Base type display name => item class (e.g. "Crossbow").
     */
    private ?array $classIndex = null;

    /**
     * @var array<string, ?string>|null Display name => base category label (e.g. "Body
     *                                  Armour"), used for unique items whose own item class is not set.
     */
    private ?array $categoryIndex = null;

    /**
     * @var array<string, ?string>|null Unique display name => flavour/lore text (lines
     *                                  joined by "\n"), or null. Only uniques carry it.
     */
    private ?array $flavourIndex = null;

    /**
     * @var array<string, array{str: int, dex: int, int: int}|null>|null
     */
    private ?array $reqIndex = null;

    /**
     * @var array<string, array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null>|null
     */
    private ?array $armourIndex = null;

    /**
     * @var array<string, array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null>|null
     */
    private ?array $weaponIndex = null;

    /**
     * @var array<string, int>|null Base type display name => Spirit granted (sceptres; 0 elsewhere).
     */
    private ?array $spiritIndex = null;

    /**
     * @var array<string, string>|null Display name => rarity ("normal" | "unique").
     */
    private ?array $rarityIndex = null;

    /**
     * @var array<string, list<string>>|null Base type display name => its mod-matching tags.
     */
    private ?array $tagIndex = null;

    /**
     * @var array<string, list<string>>|null Base type display name => rendered implicit lines.
     */
    private ?array $implicitIndex = null;

    /**
     * @var array<string, TooltipFields>|null Display name => the tooltip fields no other index holds.
     */
    private ?array $tooltipIndex = null;

    /**
     * @var array<string, CoreFields>|null Display name => what item-core and the paper doll read of a base.
     */
    private ?array $coreIndex = null;

    /**
     * @var array<string, ImplicitMod>|null `Mods.Id` => the mod of a base's implicit.
     */
    private ?array $implicitModIndex = null;

    /**
     * @var array<string, int|string|null>|null Base type display name => its GGPK mod domain
     *                                          (see {@see modDomain}). Joined domain-first to the mod catalogue.
     */
    private ?array $modDomainIndex = null;

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * Every display name in the item mapping (bases and uniques alike), for callers
     * that scan the whole catalogue (the reference-picker search).
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->items()));
    }

    /**
     * Web path to an equipment base type's icon, or null when the base type is
     * unknown or its art is missing from the locally vendored Art/** tree.
     */
    public function icon(?string $baseType): ?string
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        return $this->store->webPathIfPresent($this->items()[$baseType] ?? null);
    }

    /**
     * Extract a known base type from a magic item's full affixed name.
     *
     * Magic items carry no separate base-type line - the base is embedded in
     * "<prefix> <Base Type> of <suffix>" - so match the longest known base
     * type that occurs in the name.
     */
    public function matchBaseType(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $best = null;

        foreach (array_keys($this->items()) as $base) {
            $base = (string) $base;

            // Only real bases can be embedded in a magic item's affixed name;
            // uniques share the same map since item-extractor 0.5.0, so skip them.
            if ($base === '' || $this->isUnique($base) === true || ! str_contains($name, $base)) {
                continue;
            }

            if ($best === null || strlen($base) > strlen($best)) {
                $best = $base;
            }
        }

        return $best;
    }

    /**
     * Whether a name is a real GGPK base type, matched exactly. Loot-filter `BaseType`
     * rules must reference only these: the game refuses to load a whole filter if any one
     * rule names a base it doesn't know (e.g. a poe2scout economy label like "Precursor
     * Tablet" that isn't an actual base), so callers gate emitted base types through here.
     */
    public function knowsBaseType(?string $name): bool
    {
        if ($name === null || $name === '') {
            return false;
        }

        return array_key_exists($name, $this->items());
    }

    /**
     * Keep only the names that are real GGPK base types, preserving order.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public function keepKnownBaseTypes(array $names): array
    {
        return array_values(array_filter($names, $this->knowsBaseType(...)));
    }

    /**
     * Whether an equipment base type is a two-handed weapon.
     */
    public function isTwoHanded(?string $baseType): bool
    {
        if ($baseType === null || $baseType === '') {
            return false;
        }

        $this->items();

        return $this->twoHandedIndex[$baseType] ?? false;
    }

    /**
     * A base type's mod-matching tags (the `Tags.Id` vocabulary the mod catalogue joins
     * on), or an empty list when unknown. Uniques carry none (their base type is unknown).
     *
     * @return list<string>
     */
    public function tags(?string $baseType): array
    {
        if ($baseType === null || $baseType === '') {
            return [];
        }

        $this->items();

        return $this->tagIndex[$baseType] ?? [];
    }

    /**
     * A base type's GGPK mod domain: its number (`modDomainId`: 1 gear, 2 flasks and
     * charms, 11 jewels, 6 waystones), or its name on data from before item-extractor 2.1
     * ("Item", "Flask"); null when unknown (a unique, whose base type - and thus domain -
     * is unknown). The mod catalogue is joined domain-first, so a base only ever sees mods
     * of its own domain.
     */
    public function modDomain(?string $baseType): int|string|null
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();

        return $this->modDomainIndex[$baseType] ?? null;
    }

    /**
     * The mod domain shared by the normal bases in the given equipment categories (e.g.
     * "Body Armour" → "Item", "Flask" → "Flask"), or null when none match. Used as the
     * domain filter before a specific base is picked, alongside {@see categoryTags}.
     *
     * @param  list<string>  $categories
     */
    public function categoryDomain(array $categories): int|string|null
    {
        if ($categories === []) {
            return null;
        }

        $this->items();

        foreach ($this->modDomainIndex ?? [] as $name => $domain) {
            if ($domain !== null
                && ($this->rarityIndex[$name] ?? null) === 'normal'
                && in_array($this->categoryIndex[$name] ?? null, $categories, true)) {
                return $domain;
            }
        }

        return null;
    }

    /**
     * A base type's rendered implicit modifier lines (its own fixed mods), or an empty
     * list when it has none. Read-only - shown above the author's explicit affixes.
     *
     * @return list<string>
     */
    public function implicits(?string $baseType): array
    {
        if ($baseType === null || $baseType === '') {
            return [];
        }

        $this->items();

        return $this->implicitIndex[$baseType] ?? [];
    }

    /**
     * The mods of a base type's implicits, keyed by `Mods.Id`: what tooltip-core rolls
     * them from. Empty for data from before the implicits were ids.
     *
     * @return array<string, ImplicitMod>
     */
    public function implicitMods(?string $baseType): array
    {
        $tooltip = $this->tooltipItem($baseType);

        if ($tooltip === null) {
            return [];
        }

        // Its rows' implicits too: an item on another row of its name has those.
        $ids = [...$tooltip['implicits'], ...array_merge([], ...array_column($tooltip['baseVariants'] ?? [], 'implicits'))];

        return array_intersect_key($this->implicitModIndex ?? [], array_flip($ids));
    }

    /**
     * Whether a base is one gloves turn into while a Martial Artist wears them, Fists of
     * Stone or its Runeforged one (item-core's `isTransformed`).
     */
    public function isTransformed(?string $baseType): bool
    {
        return array_any($this->implicitMods($baseType), static fn (array $mod): bool => array_key_exists('transformedFrom', $mod));
    }

    /**
     * The bases an item of a class turns into, by name.
     *
     * @return list<string>
     */
    public function transformedBases(?string $itemClass): array
    {
        $this->items();

        return $itemClass === null ? [] : array_values(array_filter(
            array_map(strval(...), array_keys($this->coreIndex ?? [])),
            fn (string $base): bool => ($this->coreIndex[$base]['itemClass'] ?? null) === $itemClass && ($this->coreIndex[$base]['unmodifiable'] ?? false) === true && $this->isTransformed($base),
        ));
    }

    /** How many of a unique jewel a passive tree counts (item-extractor's `limit`), null for one without a limit. */
    public function jewelLimit(string $unique): ?int
    {
        $this->items();

        return $this->coreIndex[$unique]['limit'] ?? null;
    }

    /**
     * A base's own jewel sockets (item-extractor's `jewelSockets`: a Bejewelled sword's
     * one), 0 for an unknown base or data from before them.
     */
    public function jewelSockets(?string $baseType): int
    {
        if ($baseType === null || $baseType === '') {
            return 0;
        }

        $this->items();

        return $this->coreIndex[$baseType]['jewelSockets'] ?? 0;
    }

    /**
     * The rolls of a base's own implicits, for what they change of the item (the prefixes
     * and suffixes a Dusk Amulet takes, see {@see ModCatalogue::affixLimits}); empty for an
     * unknown base.
     *
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    public function implicitRolls(?string $baseType): array
    {
        $tooltip = $this->tooltipItem($baseType);

        if ($tooltip === null) {
            return [];
        }

        return array_merge([], ...array_map(
            fn (string $id): array => $this->implicitModIndex[$id]['rolls'] ?? [],
            $tooltip['implicits'],
        ));
    }

    /**
     * A unique's art variants (item-extractor's `variants`) as the data names their art, its
     * PNG path each, whether the art is vendored or not.
     *
     * @return list<?string>
     */
    public function artVariants(string $name): array
    {
        $this->items();

        return isset($this->tooltipIndex[$name]) ? $this->tooltipIndex[$name]['variants'] : [];
    }

    /**
     * The item as tooltip-core reads one (its `TooltipItem`), with what item-core and the
     * paper doll read of its base, or null for an unknown name.
     *
     * @return TooltipItem|null
     */
    public function tooltipItem(?string $name): ?array
    {
        if ($name === null || $name === '') {
            return null;
        }

        $this->items();
        $tooltip = $this->tooltipIndex[$name] ?? null;

        if ($tooltip === null) {
            return null;
        }

        $flavour = $this->flavourIndex[$name] ?? null;
        $standIn = $this->standInBase($name);
        $standInCore = $standIn !== null ? ($this->coreIndex[$standIn] ?? null) : null;
        $standInTooltip = $standIn !== null ? ($this->tooltipIndex[$standIn] ?? null) : null;
        $label = $standInTooltip !== null && $tooltip['classLabel'] === null ? $standInTooltip : $tooltip;

        return [
            'rarity' => $this->rarityIndex[$name] ?? 'normal',
            'classLabel' => $label['classLabel'],
            'classLabelMarkup' => $label['classLabelMarkup'],
            'req' => $this->reqIndex[$name] ?? ['str' => 0, 'dex' => 0, 'int' => 0],
            'armour' => $this->armourIndex[$name] ?? null,
            'weapon' => $this->weaponIndex[$name] ?? null,
            'spirit' => $this->spiritIndex[$name] ?? 0,
            'dropLevel' => $tooltip['dropLevel'],
            'flavourText' => $flavour !== null ? explode("\n", $flavour) : null,
            'implicits' => $tooltip['implicits'],
            'flask' => $tooltip['flask'],
            'grantedSkills' => $tooltip['grantedSkills'],
            // Where its mods roll: what the advanced (Alt) view counts a mod's tier by.
            'tags' => $this->tagIndex[$name] ?? [],
            // What item-core and the paper doll read of the base: its slot, size and limits.
            ...($this->coreIndex[$name] ?? []),
            ...($standInCore !== null ? self::slotFields($standInCore) : []),
            // A unique's art variants, which an option of its definition picks (paperdoll-core).
            'variants' => array_map(fn (?string $icon): array => ['icon' => $this->store->webPathIfPresent($icon)], $tooltip['variants']),
            // Each row of its name a whole base: its own art, implicits, skills and stats.
            'baseVariants' => array_map(fn (array $row): array => [
                'rarity' => $this->rarityIndex[$name] ?? 'normal',
                'classLabel' => $label['classLabel'],
                'classLabelMarkup' => $label['classLabelMarkup'],
                'req' => $row['req'] ?? ['str' => 0, 'dex' => 0, 'int' => 0],
                'armour' => $row['armour'],
                'weapon' => $row['weapon'],
                'spirit' => $row['spirit'],
                'dropLevel' => $row['dropLevel'],
                'flavourText' => null,
                'implicits' => $row['implicits'],
                'flask' => $tooltip['flask'],
                'grantedSkills' => $row['grantedSkills'],
                'tags' => $row['tags'],
                ...$row['core'],
                'id' => $row['id'],
                'itemId' => $row['itemId'],
                'uniqueOnly' => $row['uniqueOnly'],
                'icon' => $this->store->webPathIfPresent($row['icon']),
            ], $tooltip['baseVariants']),
        ];
    }

    /**
     * The base a unique with no slot of its own borrows its slot, size, limits and class
     * label from: the first normal base of its gear category and handedness. item-extractor
     * leaves those null on a unique (it goes where its base goes) and only Path of Building
     * names that base, so a unique PoB lacks would otherwise have no slot to be drawn in.
     * Null for a non-unique, a unique with a slot of its own, or one of no gear category.
     */
    private function standInBase(string $name): ?string
    {
        $category = $this->categoryIndex[$name] ?? null;

        if (($this->rarityIndex[$name] ?? null) !== 'unique'
            || ($this->coreIndex[$name]['inventoryType'] ?? null) !== null
            || $category === null) {
            return null;
        }

        $twoHanded = $this->twoHandedIndex[$name] ?? false;

        foreach ($this->coreIndex ?? [] as $base => $core) {
            if (($this->rarityIndex[$base] ?? null) === 'normal'
                && $core['inventoryType'] !== null
                && $core['twoHanded'] === $twoHanded
                && ($this->categoryIndex[$base] ?? null) === $category) {
                return (string) $base;
            }
        }

        return null;
    }

    /**
     * A base's tags with the {@see JEWELLERY_CRAFT_TAGS} where it is jewellery.
     *
     * @param  list<string>  $tags
     * @return list<string>
     */
    private static function withCraftTags(array $tags): array
    {
        return array_intersect($tags, self::JEWELLERY_TAGS) === []
            ? $tags
            : array_values(array_unique([...$tags, ...self::JEWELLERY_CRAFT_TAGS]));
    }

    /**
     * The fields of a base's core that place an item in a slot and size it.
     *
     * @param  CoreFields  $core
     * @return array{itemClass: ?string, inventoryType: ?string, classFlags: list<string>|null, width: ?int, height: ?int, maxSockets: ?int, maxQuality: ?int, socketCap: ?int, qualityCap: ?int, socketsAs: ?string}
     */
    private static function slotFields(array $core): array
    {
        return [
            'itemClass' => $core['itemClass'],
            'inventoryType' => $core['inventoryType'],
            'classFlags' => $core['classFlags'],
            'width' => $core['width'],
            'height' => $core['height'],
            'maxSockets' => $core['maxSockets'],
            'maxQuality' => $core['maxQuality'],
            'socketCap' => $core['socketCap'],
            'qualityCap' => $core['qualityCap'],
            'socketsAs' => $core['socketsAs'],
        ];
    }

    /**
     * The union of mod-matching tags across every normal base in the given equipment
     * categories (e.g. "Body Armour" spans str/dex/int armour). Used as the looser mod
     * filter before a specific base is picked. Empty when no categories are given.
     *
     * @param  list<string>  $categories
     * @return list<string>
     */
    public function categoryTags(array $categories): array
    {
        if ($categories === []) {
            return [];
        }

        $this->items();

        $tags = [];

        foreach ($this->tagIndex ?? [] as $name => $baseTags) {
            if (($this->rarityIndex[$name] ?? null) === 'normal'
                && in_array($this->categoryIndex[$name] ?? null, $categories, true)) {
                foreach ($baseTags as $tag) {
                    $tags[$tag] = true;
                }
            }
        }

        return array_keys($tags);
    }

    /**
     * Whether the given name is a known non-unique base type (any rarity item the
     * author can build on: normal/magic/rare gear).
     */
    public function isBaseType(?string $name): bool
    {
        if ($name === null || $name === '') {
            return false;
        }

        $this->items();

        return ($this->rarityIndex[$name] ?? null) === 'normal';
    }

    /**
     * What decides which hand a base goes in: its item class, its slot (item-extractor's
     * `inventoryType`, null on data from before 1.5) and whether it is two-handed. Null for
     * an unknown name.
     *
     * @return array{itemClass: ?string, inventoryType: ?string, twoHanded: bool}|null
     */
    public function handKind(?string $baseType): ?array
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();
        $core = $this->coreIndex[$baseType] ?? null;

        return $core === null ? null : [
            'itemClass' => $core['itemClass'],
            'inventoryType' => $core['inventoryType'],
            'twoHanded' => $core['twoHanded'],
        ];
    }

    /**
     * What decides which of an augment's slots apply to a base (item-core's
     * `augmentSlots`): its item class, the class it takes augments as (jewellery
     * socketable as other gear) and its class flags. Null for an unknown name.
     *
     * @return array{itemClass: ?string, socketsAs: ?string, classFlags: list<string>|null}|null
     */
    public function augmentBase(?string $baseType): ?array
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();
        $core = $this->coreIndex[$baseType] ?? null;

        return $core === null ? null : [
            'itemClass' => $core['itemClass'],
            'socketsAs' => $core['socketsAs'],
            'classFlags' => $core['classFlags'],
        ];
    }

    /**
     * What a base takes by every route the game has (item-extractor's `socketCap`, its
     * `rarities`) and its size in cells, or null for a base the data has no limits of (an
     * unknown name, a unique's own entry, data from before item-extractor 1.5).
     *
     * @return array{socketCap: int, rarities: list<string>|null, cells: int}|null
     */
    public function limits(?string $baseType): ?array
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();
        $core = $this->coreIndex[$baseType] ?? null;

        if ($core === null || $core['socketCap'] === null) {
            return null;
        }

        return [
            'socketCap' => $core['socketCap'],
            // None listed (a Transcendent limb) is not known, not forbidden.
            'rarities' => $core['rarities'] ?: null,
            'cells' => ($core['width'] ?? 0) * ($core['height'] ?? 0),
        ];
    }

    /**
     * Whether a display name is a known unique item (as opposed to a normal base
     * type), or null when the name is unknown to the GGPK item mapping.
     */
    public function isUnique(?string $name): ?bool
    {
        if ($name === null || $name === '') {
            return null;
        }

        $this->items();

        $rarity = $this->rarityIndex[$name] ?? null;

        return $rarity === null ? null : $rarity === 'unique';
    }

    /**
     * Base attribute requirements (str/dex/int) for a base type, or null if unknown.
     *
     * @return array{str: int, dex: int, int: int}|null
     */
    public function requirements(?string $baseType): ?array
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();

        return $this->reqIndex[$baseType] ?? null;
    }

    /**
     * A base type's own defensive stats (GGPK `ArmourTypes`/`ShieldTypes`), or null when
     * the base carries no defensive row at all (weapons, jewellery, flasks, ...). A
     * present result's individual values are 0 for a defence type the base doesn't have
     * (e.g. a pure-evasion base has `armour: 0, energyShield: 0`) - distinct from the
     * whole result being null. Always null for a unique: .dat has no unique-to-base-type
     * link (same caveat as {@see requirements}), so a unique's defence can only be
     * hand-entered, not looked up.
     *
     * @return array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null
     */
    public function armour(?string $baseType): ?array
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();

        return $this->armourIndex[$baseType] ?? null;
    }

    /**
     * A base type's own offensive stats (GGPK `WeaponTypes`, raw units: `critical` is
     * crit chance x 100, `attackTime`/`reloadTime` in milliseconds, `rangeMax` in
     * tenths of a metre, damage is physical only - elemental damage exists solely
     * through local mods), or null when the base carries no weapon row at all
     * (armour, jewellery, and caster weapons - sceptres/wands/staves have no
     * WeaponTypes row). Always null for a unique: .dat has no unique-to-base-type
     * link (same caveat as {@see armour}), so callers resolve a unique's weapon
     * stats through its synced base type instead.
     *
     * @return array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null
     */
    public function weapon(?string $baseType): ?array
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();

        return $this->weaponIndex[$baseType] ?? null;
    }

    /**
     * The Spirit a base type grants (GGPK `ItemSpirit`) - non-zero only on sceptres.
     */
    public function spirit(?string $baseType): int
    {
        if ($baseType === null || $baseType === '') {
            return 0;
        }

        $this->items();

        return $this->spiritIndex[$baseType] ?? 0;
    }

    /**
     * The item class of a base type (e.g. "Crossbow", "Ring"), or null if unknown.
     */
    public function itemClass(?string $baseType): ?string
    {
        if ($baseType === null || $baseType === '') {
            return null;
        }

        $this->items();

        return $this->classIndex[$baseType] ?? null;
    }

    /**
     * The canonical equipment category of a display name (base or unique), or null
     * when unknown or not equipment.
     */
    public function category(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $this->items();

        return $this->categoryIndex[$name] ?? null;
    }

    /**
     * A unique's flavour/lore text (lines joined by "\n"), or null. Only uniques carry it.
     */
    public function flavour(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        $this->items();

        return $this->flavourIndex[$name] ?? null;
    }

    /**
     * Build the item indices from the GGPK-derived mapping (keyed by base type
     * display name).
     *
     * @return array<string, ?string> Base type display name => Art/** png path (or null).
     */
    private function items(): array
    {
        if ($this->itemIndex !== null) {
            return $this->itemIndex;
        }

        $built = $this->store->remembered('items', fn (): array => $this->buildItems());

        $this->twoHandedIndex = $built['twoHanded'];
        $this->classIndex = $built['class'];
        $this->categoryIndex = $built['category'];
        $this->flavourIndex = $built['flavour'];
        $this->reqIndex = $built['req'];
        $this->armourIndex = $built['armour'];
        $this->weaponIndex = $built['weapon'];
        $this->spiritIndex = $built['spirit'];
        $this->rarityIndex = $built['rarity'];
        $this->tagIndex = $built['tag'];
        $this->implicitIndex = $built['implicit'];
        $this->tooltipIndex = $built['tooltip'];
        $this->coreIndex = $built['core'];
        $this->implicitModIndex = $built['implicitMods'];
        $this->modDomainIndex = $built['modDomain'];

        return $this->itemIndex = $built['index'];
    }

    /**
     * Parse the GGPK item mapping into every derived index in one pass. Split out so
     * the whole bundle can be cached by {@see items} - the source is a 2 MB file, so
     * it must never be re-parsed per request.
     *
     * @return array{
     *     index: array<string, ?string>,
     *     twoHanded: array<string, bool>,
     *     class: array<string, ?string>,
     *     category: array<string, ?string>,
     *     flavour: array<string, ?string>,
     *     req: array<string, array{str: int, dex: int, int: int}|null>,
     *     armour: array<string, array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null>,
     *     weapon: array<string, array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null>,
     *     spirit: array<string, int>,
     *     rarity: array<string, string>,
     *     tag: array<string, list<string>>,
     *     implicit: array<string, list<string>>,
     *     tooltip: array<string, TooltipFields>,
     *     core: array<string, CoreFields>,
     *     implicitMods: array<string, ImplicitMod>,
     *     modDomain: array<string, int|string|null>,
     * }
     */
    private function buildItems(): array
    {
        $index = [];
        $twoHanded = [];
        $classes = [];
        $categories = [];
        $flavours = [];
        $reqs = [];
        $armours = [];
        $weapons = [];
        $spirits = [];
        $rarities = [];
        $tags = [];
        $implicits = [];
        $tooltips = [];
        $cores = [];
        $modDomains = [];
        $implicitMods = $this->buildImplicitMods();

        foreach ($this->store->load('ggpk/items.json') as $name => $value) {
            $name = (string) $name;

            $index[$name] = is_string($value['icon'] ?? null) ? $value['icon'] : null;
            $twoHanded[$name] = (bool) ($value['twoHanded'] ?? false);
            $rarities[$name] = ($value['rarity'] ?? null) === 'unique' ? 'unique' : 'normal';

            // Its number (`modDomainId`, which names a domain dat-schema leaves unnamed, a
            // waystone's 6); data from before item-extractor 2.1 holds its name alone.
            $modDomain = $value['modDomainId'] ?? $value['modDomain'] ?? null;
            $modDomains[$name] = is_int($modDomain) || (is_string($modDomain) && $modDomain !== '') ? $modDomain : null;

            $tags[$name] = self::withCraftTags(is_array($value['tags'] ?? null)
                ? array_values(array_filter($value['tags'], is_string(...)))
                : []);
            // Implicits are `Mods.Id`s; an era's data from before that (no
            // implicit_mods.json) holds the lines.
            $implicitEntries = is_array($value['implicits'] ?? null)
                ? array_values(array_filter($value['implicits'], is_string(...)))
                : [];
            // An id the mods do not know is left out (build-data reports it), not shown.
            $implicitIds = array_values(array_filter($implicitEntries, static fn (string $entry): bool => isset($implicitMods[$entry])));
            $implicits[$name] = $implicitMods === []
                ? $implicitEntries
                : array_merge([], ...array_map(static fn (string $id): array => $implicitMods[$id]['stats'], $implicitIds));

            $classLabel = $value['classLabel'] ?? null;
            $classLabelMarkup = $value['classLabelMarkup'] ?? null;
            $tooltips[$name] = [
                'classLabel' => is_string($classLabel) && $classLabel !== '' ? $classLabel : null,
                'classLabelMarkup' => is_string($classLabelMarkup) && $classLabelMarkup !== '' ? $classLabelMarkup : null,
                'dropLevel' => is_numeric($value['dropLevel'] ?? null) ? (int) $value['dropLevel'] : 0,
                'implicits' => $implicitIds,
                // A flask's or charm's values and the skills a base grants, as
                // item-extractor writes them: tooltip-core reads them as they are.
                'flask' => is_array($value['flask'] ?? null) ? $value['flask'] : null,
                'grantedSkills' => is_array($value['grantedSkills'] ?? null)
                    ? array_values(array_filter($value['grantedSkills'], is_array(...)))
                    : [],
                // The rows of its name, each a base of its own (item-extractor's
                // baseVariants): an item names its row (a Shrine Sceptre of Purity of Ice).
                'baseVariants' => array_map(
                    fn (array $row): array => $this->baseRow($row, $implicitMods),
                    array_values(array_filter(is_array($value['baseVariants'] ?? null) ? $value['baseVariants'] : [], is_array(...))),
                ),
                // A unique's art variants (item-extractor's `variants`), each its art's PNG path.
                'variants' => array_values(array_map(
                    static fn (array $variant): ?string => is_string($variant['icon'] ?? null) ? $variant['icon'] : null,
                    array_filter(is_array($value['variants'] ?? null) ? $value['variants'] : [], is_array(...)),
                )),
            ];

            $class = $value['itemClass'] ?? null;
            $classes[$name] = is_string($class) && $class !== '' ? $class : null;
            $cores[$name] = self::coreFields($value, $classes[$name], $twoHanded[$name]);

            // The gear slot item-extractor files a base or a unique under ("Mace" for
            // one- and two-handed maces alike, null for non-gear). An era's data from
            // before it has a unique's `category` and a base's item class alone.
            if (array_key_exists('gearCategory', $value)) {
                $category = $value['gearCategory'];
            } else {
                $itemClass = $value['itemClass'] ?? null;
                $category = $value['category'] ?? (is_string($itemClass) ? (self::LEGACY_CLASS_CATEGORY[$itemClass] ?? null) : null);
            }

            $categories[$name] = is_string($category) && $category !== '' ? $category : null;

            $flavour = $value['flavourText'] ?? null;
            $lines = is_array($flavour) ? array_values(array_filter($flavour, is_string(...))) : [];
            $flavours[$name] = $lines === [] ? null : implode("\n", $lines);

            $reqs[$name] = self::reqOf($value);
            $armours[$name] = self::armourOf($value);
            $weapons[$name] = self::weaponOf($value);
            $spirits[$name] = is_numeric($value['spirit'] ?? 0) ? (int) ($value['spirit'] ?? 0) : 0;
        }

        return [
            'index' => $index,
            'twoHanded' => $twoHanded,
            'class' => $classes,
            'category' => $categories,
            'flavour' => $flavours,
            'req' => $reqs,
            'armour' => $armours,
            'weapon' => $weapons,
            'spirit' => $spirits,
            'rarity' => $rarities,
            'tag' => $tags,
            'implicit' => $implicits,
            'tooltip' => $tooltips,
            'core' => $cores,
            'implicitMods' => $implicitMods,
            'modDomain' => $modDomains,
        ];
    }

    /**
     * One row of a base's name as the index keeps it: its id, whether only a unique is on
     * it, its art (a PNG path), and what it has of its own (implicits by `Mods.Id`, granted
     * skills, tags, drop level, requirements, defences, weapon, Spirit, slot fields).
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, ImplicitMod>  $implicitMods
     * @return BaseRow
     */
    private function baseRow(array $row, array $implicitMods): array
    {
        $class = is_string($row['itemClass'] ?? null) && $row['itemClass'] !== '' ? $row['itemClass'] : null;

        return [
            'id' => (string) ($row['id'] ?? ''),
            'itemId' => is_string($row['itemId'] ?? null) ? $row['itemId'] : null,
            'uniqueOnly' => (bool) ($row['uniqueOnly'] ?? false),
            'icon' => is_string($row['icon'] ?? null) ? $row['icon'] : null,
            'implicits' => array_values(array_filter(
                is_array($row['implicits'] ?? null) ? array_values(array_filter($row['implicits'], is_string(...))) : [],
                static fn (string $id): bool => isset($implicitMods[$id]),
            )),
            'grantedSkills' => is_array($row['grantedSkills'] ?? null) ? array_values(array_filter($row['grantedSkills'], is_array(...))) : [],
            'tags' => self::withCraftTags(is_array($row['tags'] ?? null) ? array_values(array_filter($row['tags'], is_string(...))) : []),
            'req' => self::reqOf($row),
            'armour' => self::armourOf($row),
            'weapon' => self::weaponOf($row),
            'spirit' => is_numeric($row['spirit'] ?? 0) ? (int) ($row['spirit'] ?? 0) : 0,
            'dropLevel' => is_numeric($row['dropLevel'] ?? null) ? (int) $row['dropLevel'] : 0,
            'core' => self::coreFields($row, $class, (bool) ($row['twoHanded'] ?? false)),
        ];
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{str: int, dex: int, int: int}|null
     */
    private static function reqOf(array $value): ?array
    {
        $req = $value['req'] ?? null;

        return is_array($req) ? ['str' => (int) ($req['str'] ?? 0), 'dex' => (int) ($req['dex'] ?? 0), 'int' => (int) ($req['int'] ?? 0)] : null;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null
     */
    private static function armourOf(array $value): ?array
    {
        $armour = $value['armour'] ?? null;

        return is_array($armour)
            ? [
                'armour' => (int) ($armour['armour'] ?? 0),
                'evasion' => (int) ($armour['evasion'] ?? 0),
                'energyShield' => (int) ($armour['energyShield'] ?? 0),
                'ward' => (int) ($armour['ward'] ?? 0),
                'block' => (int) ($armour['block'] ?? 0),
            ]
            : null;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null
     */
    private static function weaponOf(array $value): ?array
    {
        $weapon = $value['weapon'] ?? null;

        return is_array($weapon)
            ? [
                'damageMin' => (int) ($weapon['damageMin'] ?? 0),
                'damageMax' => (int) ($weapon['damageMax'] ?? 0),
                'critical' => (int) ($weapon['critical'] ?? 0),
                'attackTime' => (int) ($weapon['attackTime'] ?? 0),
                'rangeMax' => (int) ($weapon['rangeMax'] ?? 0),
                'reloadTime' => (int) ($weapon['reloadTime'] ?? 0),
            ]
            : null;
    }

    /**
     * What item-core and paperdoll-core read of a base, as item-extractor writes it: its slot, size,
     * socket and quality limits and rarities. Null where the data has none (a unique's own entry, an
     * era's data from before item-extractor 1.5).
     *
     * @param  array<string, mixed>  $value
     * @return CoreFields
     */
    private static function coreFields(array $value, ?string $itemClass, bool $twoHanded): array
    {
        $string = static fn (string $key): ?string => is_string($value[$key] ?? null) && $value[$key] !== '' ? $value[$key] : null;
        $int = static fn (string $key): ?int => is_numeric($value[$key] ?? null) ? (int) $value[$key] : null;
        $strings = static fn (string $key): ?array => is_array($value[$key] ?? null) ? array_values(array_filter($value[$key], is_string(...))) : null;

        return [
            'itemClass' => $itemClass,
            'inventoryType' => $string('inventoryType'),
            'classFlags' => $strings('classFlags'),
            'twoHanded' => $twoHanded,
            'width' => $int('width'),
            'height' => $int('height'),
            'maxSockets' => $int('maxSockets'),
            'maxQuality' => $int('maxQuality'),
            'socketCap' => $int('socketCap'),
            'qualityCap' => $int('qualityCap'),
            'socketsAs' => $string('socketsAs'),
            // A Bejewelled base's own jewel socket.
            'jewelSockets' => $int('jewelSockets'),
            'canBeCorrupted' => is_bool($value['canBeCorrupted'] ?? null) ? $value['canBeCorrupted'] : null,
            'canBeTwiceCorrupted' => is_bool($value['canBeTwiceCorrupted'] ?? null) ? $value['canBeTwiceCorrupted'] : null,
            'canBeFractured' => is_bool($value['canBeFractured'] ?? null) ? $value['canBeFractured'] : null,
            'unmodifiable' => is_bool($value['unmodifiable'] ?? null) ? $value['unmodifiable'] : null,
            // Of a unique alone: how many of the jewel a passive tree counts, who made it.
            'limit' => $int('limit'),
            'origin' => is_string($value['origin']['id'] ?? null) && is_string($value['origin']['format'] ?? null)
                ? ['id' => $value['origin']['id'], 'format' => $value['origin']['format']]
                : null,
            'rarities' => $strings('rarities'),
            // The domain its affixes roll in: what item-core's assembleItem checks a mod by,
            // by its number where the data has it.
            'modDomain' => $string('modDomain'),
            'modDomainId' => $int('modDomainId'),
        ];
    }

    /**
     * The mods of the bases' implicits (`implicit_mods.json`), keyed by `Mods.Id`.
     *
     * @return array<string, ImplicitMod>
     */
    private function buildImplicitMods(): array
    {
        $mods = [];

        foreach ($this->store->load('ggpk/implicit_mods.json') as $id => $mod) {
            if (! is_array($mod['stats'] ?? null)) {
                continue;
            }

            $stats = array_values(array_filter($mod['stats'], is_string(...)));
            $markup = is_array($mod['statsMarkup'] ?? null) ? array_values(array_filter($mod['statsMarkup'], is_string(...))) : $stats;
            $rolls = [];

            foreach (is_array($mod['rolls'] ?? null) ? $mod['rolls'] : [] as $roll) {
                if (is_array($roll) && is_string($roll['stat'] ?? null) && is_numeric($roll['min'] ?? null) && is_numeric($roll['max'] ?? null)) {
                    $rolls[] = [
                        'stat' => $roll['stat'],
                        'min' => $roll['min'] + 0,
                        'max' => $roll['max'] + 0,
                        ...(($roll['scalable'] ?? null) === false ? ['scalable' => false] : []),
                        ...(($roll['described'] ?? null) === false ? ['described' => false] : []),
                    ];
                }
            }

            $mods[(string) $id] = [
                'name' => is_string($mod['name'] ?? null) ? $mod['name'] : null,
                'generationType' => is_string($mod['generationType'] ?? null) ? $mod['generationType'] : 'Unique',
                'level' => is_numeric($mod['level'] ?? null) ? (int) $mod['level'] : 0,
                'stats' => $stats,
                'statsMarkup' => $markup,
                'rolls' => $rolls,
                'tagIds' => is_array($mod['tagIds'] ?? null) ? array_values(array_filter($mod['tagIds'], is_string(...))) : [],
                // On an implicit of Fists of Stone: what tells that base from any other.
                ...(array_key_exists('transformedFrom', $mod) ? ['transformedFrom' => $mod['transformedFrom']] : []),
            ];
        }

        return $mods;
    }
}
