<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use App\Pob\TextSearch;

/**
 * Searches and resolves reference tokens (gems, runes, uniques, bases, notables) to
 * the display payload the reference picker and tooltips render from, composing the
 * per-domain catalogues.
 *
 * @phpstan-import-type GemEntry from GemCatalog
 * @phpstan-import-type GemScaling from GemCatalog
 * @phpstan-import-type ImplicitMod from ItemCatalog
 * @phpstan-import-type JewelLimit from JewelLimits
 * @phpstan-import-type TooltipItem from ItemCatalog
 *
 * @phpstan-type ReferenceEntry array{type: string, id: string, name: string, icon: ?string, category: ?string, variant?: ?string, color: ?string, tags: list<string>, tooltip: ?string, flavour: ?string, twoHanded: bool, implicits: list<string>, definition?: array<string, mixed>|null, uniqueMods?: array<string, array<string, mixed>>, passives?: array<int, array{name: string}>, gems?: array<string, array<string, mixed>>, baseItems?: array<string, array<string, mixed>>, uniqueItem?: array<string, mixed>|null, jewelLimit?: JewelLimit|null, baseId?: ?string, baseType?: ?string, armour?: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, weapon?: array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null, spirit?: int, itemClass?: ?string, sprite: array{url: string, x: int, y: int, w: int, h: int, sheetW: int, sheetH: int}|null, item?: TooltipItem|null, implicitMods?: array<string, ImplicitMod>, node?: array<string, mixed>, enchant?: array<string, mixed>, vaalMod?: array<string, mixed>, vaalTwin?: array{id: string, values: list<int|float>}|null, gem?: array<string, mixed>|null, scaling?: GemScaling|null, requirement?: array{levels: array<int, array{requiredLevel: int, str: int, dex: int, int: int}>}|null, levelRequirement?: ?int, augment?: array<string, mixed>|null}
 */
final readonly class ReferenceResolver
{
    public function __construct(
        private GemCatalog $gems,
        private ItemCatalog $items,
        private RuneCatalog $runes,
        private UniqueCatalog $uniques,
        private NotableCatalog $notables,
        private UniqueModCatalog $uniqueMods,
        private EnchantCatalog $enchants,
        private JewelLimits $jewelLimits,
        private TransformedGloves $transformedGloves,
        private OtherBases $otherBases,
    ) {}

    /**
     * Search the gem, rune and unique-item catalogues by name for the reference
     * picker. Returns a flat, ranked list (prefix matches first, then shorter names)
     * of at most $limit entries. Gems are limited to the ones a player can get (their
     * `offered` flag); {@see resolve} still resolves any gem, so a plan holding a gem
     * the game has since dropped keeps rendering it.
     *
     * @param  list<string>  $types  any of 'gem', 'rune', 'unique'
     * @param  list<string>  $categories  restrict uniques to these base categories (e.g. equipment slots); empty = any
     * @param  ?string  $gemKind  restrict gems to a picker slot: 'skill' (active/spirit) or 'support'; null = any
     * @return list<ReferenceEntry>
     */
    public function search(string $query, array $types, array $categories = [], ?string $gemKind = null, int $limit = 20): array
    {
        $terms = TextSearch::terms($query);

        if ($terms === []) {
            return [];
        }

        $matches = [];

        if (in_array('gem', $types, true)) {
            foreach ($this->gems->all() as $id => $entry) {
                if ($gemKind !== null && ! $this->gems->matchesKind($entry['type'], $gemKind)) {
                    continue;
                }

                if (! $entry['offered']) {
                    continue;
                }

                if (TextSearch::matches($entry['name'], $terms)) {
                    $matches[] = $this->gemReference((string) $id, $entry);
                }
            }
        }

        if (in_array('rune', $types, true)) {
            foreach ($this->runes->all() as $id => $data) {
                if (TextSearch::matches($data['name'], $terms)) {
                    $matches[] = $this->runeReference((string) $id, $data);
                }
            }
        }

        if (in_array('unique', $types, true)) {
            foreach ($this->items->ids() as $id) {
                if ($this->items->isUnique($id) !== true || ! TextSearch::matches((string) $this->items->name($id), $terms)) {
                    continue;
                }

                // Restrict to the slot's base categories (Bow, Helmet, …) when given.
                if ($categories !== [] && ! in_array($this->items->category($id), $categories, true)) {
                    continue;
                }

                $matches[] = $this->uniqueReference($id);
            }

            // A unique only a definition knows (GGPK lacks it), shown by its base.
            foreach (array_keys($this->uniques->definitions()) as $key) {
                $key = (string) $key;

                if ($this->items->isUnique($key) === true || ! TextSearch::matches($key, $terms)) {
                    continue;
                }

                if ($categories !== [] && ! in_array($this->items->category($this->uniqueArtSource($key)), $categories, true)) {
                    continue;
                }

                $matches[] = $this->uniqueReference($key);
            }
        }

        if (in_array('notable', $types, true)) {
            foreach ($this->notables->all() as $name => $data) {
                if (TextSearch::matches((string) $name, $terms)) {
                    $matches[] = $this->notableReference((string) $name, $data);
                }
            }
        }

        if (in_array('base', $types, true)) {
            foreach ($this->items->ids() as $id) {
                if (! $this->items->isBaseType($id) || ! TextSearch::matches((string) $this->items->name($id), $terms)) {
                    continue;
                }

                if ($categories !== [] && ! in_array($this->items->category($id), $categories, true)) {
                    continue;
                }

                $matches[] = $this->baseReference($id);
            }
        }

        $first = $terms[0];
        usort($matches, function (array $a, array $b) use ($first): int {
            $aStarts = str_starts_with(mb_strtolower($a['name']), $first) ? 0 : 1;
            $bStarts = str_starts_with(mb_strtolower($b['name']), $first) ? 0 : 1;

            return [$aStarts, mb_strlen($a['name']), $a['name']]
                <=> [$bStarts, mb_strlen($b['name']), $b['name']];
        });

        return array_slice($matches, 0, max(1, $limit));
    }

    /**
     * Whether an id names a unique item: one GGPK knows, else one only Path of
     * Building's catalogue or the hand-kept list has, a unique GGPK lacks altogether.
     */
    public function knowsUnique(string $id): bool
    {
        return $this->items->isUnique($id) === true || $this->uniques->knows($id);
    }

    /**
     * Resolve a single reference token (type + id) to its display data, or null when
     * the id is unknown or the type is unsupported. An `enchant` (by mod id) and the
     * `passive` one instils (by skill id) are what an item's enchantments name, a `vaalMod`
     * (by mod id) what a Vaal Cultivation Orb put on a unique.
     *
     * @return ReferenceEntry|null
     */
    public function resolve(string $type, string $id): ?array
    {
        return match ($type) {
            'gem' => ($entry = $this->gems->all()[$id] ?? null) !== null
                ? $this->gemReference($id, $entry)
                : null,
            'rune' => ($data = $this->runes->data($id)) !== null
                ? $this->runeReference($id, $data)
                : null,
            'notable' => ($node = $this->notables->all()[$id] ?? null) !== null
                ? $this->notableReference($id, $node)
                : null,
            'enchant' => ($record = $this->enchants->record($id)) !== null
                ? self::plainReference('enchant', $id, implode("\n", $record['stats'])) + ['enchant' => $record]
                : null,
            'vaalMod' => UniqueModCatalog::isVaal($record = $this->uniqueMods->mods([$id])[$id] ?? [])
                ? self::plainReference('vaalMod', $id, implode("\n", $record['stats'])) + ['vaalMod' => $record, 'vaalTwin' => $this->uniqueMods->vaalTwin($id)]
                : null,
            'passive' => ($name = $this->enchants->passive((int) $id)) !== null
                ? self::plainReference('passive', $id, $name)
                : null,
            'unique' => $this->knowsUnique($id)
                ? $this->uniqueReference($id)
                : null,
            'base' => $this->items->isBaseType($id)
                ? $this->baseReference($id)
                : null,
            default => null,
        };
    }

    /**
     * A reference with nothing but its name.
     *
     * @return array{type: string, id: string, name: string, icon: null, category: null, color: null, tags: list<string>, tooltip: null, flavour: null, twoHanded: bool, implicits: list<string>, sprite: null}
     */
    private static function plainReference(string $type, string $id, string $name): array
    {
        return ['type' => $type, 'id' => $id, 'name' => $name, 'icon' => null, 'category' => null, 'color' => null, 'tags' => [], 'tooltip' => null, 'flavour' => null, 'twoHanded' => false, 'implicits' => [], 'sprite' => null];
    }

    /**
     * @return array{type: string, id: string, name: string, variant: ?string, variants: list<array{id: string, label: string}>, icon: ?string, category: ?string, color: ?string, tags: list<string>, tooltip: ?string, flavour: ?string, twoHanded: bool, implicits: list<string>, definition?: array<string, mixed>|null, uniqueMods?: array<string, array<string, mixed>>, baseItems?: array<string, array<string, mixed>>, uniqueItem?: array<string, mixed>|null, jewelLimit?: JewelLimit|null, baseType?: ?string, armour?: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, weapon?: array{damageMin: int, damageMax: int, critical: int, attackTime: int, rangeMax: int, reloadTime: int}|null, spirit?: int, itemClass?: ?string, sprite: array{url: string, x: int, y: int, w: int, h: int, sheetW: int, sheetH: int}|null, item: TooltipItem|null, implicitMods: array<string, ImplicitMod>}
     */
    private function baseReference(string $id): array
    {
        return [
            'type' => 'base',
            'id' => $id,
            'name' => $this->items->name($id) ?? $id,
            // What tells it from the other bases of its name: its implicits, its skill.
            'variant' => $this->items->variantLabel($id),
            'variants' => $this->items->variants($id),
            'icon' => $this->items->icon($id),
            'category' => $this->items->category($id),
            'color' => null,
            'tags' => [],
            'tooltip' => null,
            'flavour' => null,
            'twoHanded' => $this->items->isTwoHanded($id),
            // A base's own fixed implicit lines (read-only), rendered from GGPK.
            'implicits' => $this->items->implicits($id),
            // The base's own defensive stats, used to know *which* of Armour/Evasion/
            // Energy Shield a base actually has (see ItemCatalog::armour) - null for a
            // base GGPK has no defensive row for (weapons, jewellery, ...).
            'armour' => $this->items->armour($id),
            // The base's own offensive stats (raw GGPK units - see ItemCatalog::weapon);
            // null for anything without a WeaponTypes row, caster weapons included. The
            // editor derives the displayed weapon lines from these plus local mods.
            'weapon' => $this->items->weapon($id),
            'spirit' => $this->items->spirit($id),
            // The GGPK item class (e.g. "Warstaff"): which of a socketed rune's lines apply.
            'itemClass' => $this->items->itemClass($id),
            'sprite' => null,
            // What tooltip-core draws the item from: the base and its implicits' mods.
            'item' => $this->items->tooltipItem($id),
            'implicitMods' => $this->items->implicitMods($id),
        ];
    }

    /**
     * @param  GemEntry  $entry
     * @return array{type: string, id: string, name: string, icon: ?string, category: ?string, color: ?string, tags: list<string>, tooltip: ?string, flavour: ?string, twoHanded: bool, implicits: list<string>, definition?: array<string, mixed>|null, uniqueMods?: array<string, array<string, mixed>>, baseItems?: array<string, array<string, mixed>>, uniqueItem?: array<string, mixed>|null, jewelLimit?: JewelLimit|null, baseType?: ?string, armour?: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, sprite: array{url: string, x: int, y: int, w: int, h: int, sheetW: int, sheetH: int}|null, gem: array<string, mixed>|null, scaling: GemScaling|null, requirement: array{levels: array<int, array{requiredLevel: int, str: int, dex: int, int: int}>}|null}
     */
    private function gemReference(string $id, array $entry): array
    {
        return [
            'type' => 'gem',
            'id' => $id,
            'name' => $entry['name'],
            'icon' => $this->gems->icon($id),
            'category' => $this->gems->category($id),
            'variant' => $entry['variant'],
            // Socket colour letter (b/g/r/w) - tints the chip and its tooltip.
            'color' => $entry['color'],
            'tags' => $this->gems->tags($id),
            'tooltip' => $this->gems->description($id),
            'flavour' => null,
            'twoHanded' => false,
            'implicits' => [],
            'sprite' => null,
            // What tooltip-core draws the gem's tooltip from: the extractor's own entries.
            'gem' => $this->gems->tooltipGem($id),
            'scaling' => $this->gems->scaling($id),
            'requirement' => $this->gems->requirement($id),
        ];
    }

    /**
     * @param  array{name: string, levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string}  $data
     * @return array{type: string, id: string, name: string, icon: ?string, category: ?string, color: ?string, tags: list<string>, tooltip: ?string, flavour: ?string, twoHanded: bool, implicits: list<string>, definition?: array<string, mixed>|null, uniqueMods?: array<string, array<string, mixed>>, baseItems?: array<string, array<string, mixed>>, uniqueItem?: array<string, mixed>|null, jewelLimit?: JewelLimit|null, baseType?: ?string, armour?: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, sprite: array{url: string, x: int, y: int, w: int, h: int, sheetW: int, sheetH: int}|null, levelRequirement?: ?int, augment: array<string, mixed>|null}
     */
    private function runeReference(string $id, array $data): array
    {
        $effects = implode("\n", array_filter($data['effects'], is_string(...)));

        return [
            'type' => 'rune',
            'id' => $id,
            'name' => $data['name'],
            // Runes carry no art of their own - the icon lives on the matching
            // SoulCore base type in the item table, of the same id.
            'icon' => $this->items->icon($id),
            'category' => $data['type'] ?? null,
            'color' => null,
            'tags' => [],
            'tooltip' => $effects !== '' ? $effects : null,
            'flavour' => null,
            'twoHanded' => false,
            'implicits' => [],
            'sprite' => null,
            'levelRequirement' => $data['levelRequirement'],
            // An era's data from before the extractor read the augment's type, stack
            // size and limit can't draw tooltip-core's tooltip; the app's card shows it.
            'augment' => array_key_exists('type', $data) ? $data : null,
        ];
    }

    /**
     * @param  array{skill?: ?int, passive?: ?int, stats: list<string>, nameMarkup?: ?string, statsMarkup?: ?list<string>, flavourText?: ?string, recipe?: list<string>, ascendancy: bool, ascendancyId?: ?string, keystone: bool, icon: ?string}  $node
     * @return array{type: string, id: string, name: string, icon: ?string, category: ?string, color: ?string, tags: list<string>, tooltip: ?string, flavour: ?string, twoHanded: bool, implicits: list<string>, definition?: array<string, mixed>|null, uniqueMods?: array<string, array<string, mixed>>, baseItems?: array<string, array<string, mixed>>, uniqueItem?: array<string, mixed>|null, jewelLimit?: JewelLimit|null, baseType?: ?string, armour?: array{armour: int, evasion: int, energyShield: int, ward: int, block: int}|null, sprite: array{url: string, x: int, y: int, w: int, h: int, sheetW: int, sheetH: int}|null, skill?: int, node: array<string, mixed>}
     */
    private function notableReference(string $name, array $node): array
    {
        $stats = implode("\n", array_filter($node['stats'], is_string(...)));

        return [
            'type' => 'notable',
            'id' => $name,
            'name' => $name,
            // Notable/keystone art has no single-file PNG - it is cropped from the tree
            // sprite atlas instead (see the `sprite` rect below), so flat `icon` is null.
            'icon' => null,
            'category' => match (true) {
                $node['ascendancy'] => 'Ascendancy Notable',
                $node['keystone'] => 'Keystone',
                default => 'Notable Passive',
            },
            'color' => null,
            'tags' => [],
            'tooltip' => $stats !== '' ? $stats : null,
            'flavour' => null,
            'twoHanded' => false,
            'implicits' => [],
            'sprite' => $this->notables->sprite($node['icon'], $node['keystone']),
            // Where the tree map points, a replacement's own node having no place.
            ...(isset($node['skill']) ? ['skill' => $node['skill']] : []),
            // The node as tooltip-core reads one (its TooltipNode): the plain text with
            // its keyword links, the anointing items and the kind flags its header
            // follows.
            'node' => array_filter([
                'skill' => $node['skill'] ?? $node['passive'] ?? 0,
                'name' => $name,
                'nameMarkup' => $node['nameMarkup'] ?? null,
                'stats' => $node['stats'],
                'statsMarkup' => $node['statsMarkup'] ?? null,
                'flavourText' => $node['flavourText'] ?? null,
                'recipe' => $node['recipe'] ?? null,
                'isNotable' => $node['keystone'] ? null : true,
                'isKeystone' => $node['keystone'] ? true : null,
                'ascendancyName' => $node['ascendancyId'] ?? null,
            ], static fn (mixed $value): bool => $value !== null),
        ];
    }

    /**
     * A unique: its art, category and flavour from GGPK, its definition (poe2-toolkit's
     * `UniqueDefinition`, from Path of Building or the hand-kept list, see UniqueCatalog)
     * and the mods it names, which the planner builds and draws the item from. Without a
     * definition (no sync yet, a unique neither list has) the reference still resolves,
     * only with no mods.
     *
     * @return ReferenceEntry
     */
    private function uniqueReference(string $key): array
    {
        $art = $this->uniqueArtSource($key);
        $category = $this->items->category($art);
        $definition = $this->uniques->find($key);
        $mods = $definition !== null ? $this->uniqueMods->mods(UniqueModCatalog::idsOf($definition)) : [];
        // Gloves, as a Martial Artist wears them.
        $worn = $this->transformedGloves->of($definition);
        // The other bases it may be on, by the items on them.
        $others = $this->otherBases->of($definition);
        $bases = [...$worn['bases'], ...$others];
        $otherMods = [...$worn['mods'], ...array_merge([], ...array_map(fn (string $base): array => $this->items->tooltipItem($base)['implicits'] ?? [], $others))];
        $base = $this->uniques->baseType($key);
        $gems = $this->skillGems($definition);
        $explicits = UniqueLines::text($definition, $mods, $gems, 'explicits');

        return [
            'type' => 'unique',
            'id' => $key,
            'name' => $this->uniques->name($key),
            'icon' => $this->items->icon($art),
            'category' => $category !== null ? 'Unique '.$category : 'Unique',
            'color' => null,
            'tags' => [],
            // The lines of its first options, as plain text: the picker's and the inline
            // reference's tooltip.
            'tooltip' => $explicits !== [] ? implode("\n", $explicits) : null,
            'flavour' => $this->items->flavour($key),
            'twoHanded' => $this->items->isTwoHanded($art),
            'implicits' => UniqueLines::text($definition, $mods, $gems, 'implicits'),
            'definition' => $definition,
            'uniqueMods' => $otherMods === [] ? $mods : [...$mods, ...$this->uniqueMods->mods($otherMods)],
            // The passives its lines name by id (From Nothing's keystones): tooltip-core's `data.passives`.
            'passives' => self::namedPassives($definition, $mods),
            // The gems its definition's skill lines name (tooltip-core's `data.gems`).
            'gems' => $gems,
            'baseId' => $base,
            'baseType' => $this->items->name($base) ?? $base,
            // The unique's base's own stats: .dat has no unique-to-base link, the
            // definition's base is a real GGPK base.
            'armour' => $this->items->armour($base),
            'weapon' => $this->items->weapon($base),
            'spirit' => $this->items->spirit($base),
            'itemClass' => $this->items->itemClass($base),
            'sprite' => null,
            // tooltip-core draws a unique over its base; without a definition, over its
            // own entry.
            'item' => $this->items->tooltipItem($base) ?? $this->items->tooltipItem($art),
            'implicitMods' => $this->items->implicitMods($base),
            // What poe2-toolkit builds the unique from: the bases its options put it on
            // (its definition's first), and its own entry (its flavour and art).
            'baseItems' => [...$this->baseItems($definition), ...array_filter(array_combine($bases, array_map($this->items->tooltipItem(...), $bases)))],
            'uniqueItem' => $this->items->tooltipItem($key),
            // How many of a unique jewel a passive tree may hold.
            'jewelLimit' => $this->jewelLimits->of($key, $base),
        ];
    }

    /**
     * The passives a definition's lines name by their ids, each the option that brings it.
     *
     * @param  array<string, mixed>|null  $definition
     * @param  array<string, array<string, mixed>>  $mods
     * @return array<int, array{name: string}>
     */
    private static function namedPassives(?array $definition, array $mods): array
    {
        $passives = [];
        $labels = array_map(static fn (array $choice): array => array_column($choice['options'], 'label', 'id'), array_column($definition['choices'] ?? [], null, 'id'));

        foreach ($definition['explicits'] ?? [] as $line) {
            $choice = array_key_first($line['when'] ?? []);
            $name = $labels[$choice ?? ''][$line['when'][$choice][0] ?? ''] ?? null;

            foreach ($name === null ? [] : $line['rolls'] ?? [] as $index => [$value]) {
                if ($mods[$line['id'] ?? '']['rolls'][$index]['passive'] ?? false) {
                    $passives[(int) $value] = ['name' => (string) $name];
                }
            }
        }

        return $passives;
    }

    /**
     * The bases a definition puts its unique on, each as tooltip-core and item-core read it.
     *
     * @param  array<string, mixed>|null  $definition
     * @return array<string, TooltipItem>
     */
    private function baseItems(?array $definition): array
    {
        $bases = [];

        foreach ([$definition['base'] ?? null, ...array_merge([], ...array_map(
            static fn (array $choice): array => array_column($choice['options'], 'base'),
            $definition['choices'] ?? [],
        ))] as $base) {
            $item = is_string($base) ? $this->items->tooltipItem($base) : null;

            if ($item !== null) {
                $bases[(string) $base] = $item;
            }
        }

        return $bases;
    }

    /**
     * The gems a definition's skill lines name, by key, as tooltip-core reads a gem
     * there (`TooltipSkillGem`).
     *
     * @param  array<string, mixed>|null  $definition
     * @return array<string, array{name: string, skillName: ?string, icon: ?string, maxLevel: int}>
     */
    private function skillGems(?array $definition): array
    {
        $gems = [];

        foreach ([...$definition['implicits'] ?? [], ...$definition['explicits'] ?? []] as $line) {
            $gem = is_string($line['skill'] ?? null) ? $this->gems->skillGemByKey($line['skill']) : null;

            if ($gem !== null) {
                $gems[(string) $line['skill']] = $gem;
            }
        }

        return $gems;
    }

    /**
     * The GGPK item a unique's icon, category and handedness are read from: the unique
     * itself by name, else its base for a unique GGPK doesn't know by that name.
     */
    private function uniqueArtSource(string $key): string
    {
        return $this->items->isUnique($key) === true ? $key : ($this->uniques->baseType($key) ?? $key);
    }
}
