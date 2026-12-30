<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\GameData\UniqueCatalog;
use App\Pob\GameData\UniqueModCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Uniques\UniquePicks;

/**
 * What one author-made item must be to be saved, wherever it sits: a slot of the paper
 * doll or a jewel socket of the passive tree. {@see shape()} holds the field rules,
 * {@see errors()} the game's own.
 */
final readonly class PlanItemRules
{
    /** What a mod's raw value may be: past any the game has (a duration in milliseconds). */
    private const string MOD_VALUE_BOUNDS = '-10000000,10000000';

    public function __construct(
        private IconResolver $icons,
        private ModCatalogue $catalogue,
    ) {}

    /**
     * The field rules of the item at a path of the request ("sections.*.items.slots.*").
     *
     * @return array<string, list<string>>
     */
    public static function shape(string $item): array
    {
        return [
            "{$item}.rarity" => ['nullable', 'string', 'in:'.implode(',', PlanSchema::ITEM_RARITIES)],
            "{$item}.base" => ['nullable', 'array'],
            "{$item}.base.type" => ['nullable', 'string', 'in:base,unique'],
            "{$item}.base.id" => ['nullable', 'string', 'max:120'],
            "{$item}.name" => ['nullable', 'string', 'max:'.PlanSchema::MAX_ITEM_NAME_LENGTH],
            "{$item}.corrupted" => ['nullable', 'boolean'],
            "{$item}.twiceCorrupted" => ['nullable', 'boolean'],
            "{$item}.untagged" => ['nullable', 'boolean'],
            "{$item}.sanctified" => ['nullable', 'boolean'],
            "{$item}.mirrored" => ['nullable', 'boolean'],
            "{$item}.foil" => ['nullable', 'boolean'],
            "{$item}.qualityType" => ['nullable', 'string', 'max:80'],
            // What was put on the item over its own mods, by mod id at raw values.
            "{$item}.enchants" => ['nullable', 'array', 'max:12'],
            "{$item}.enchants.*.id" => ['required', 'string', 'max:120'],
            "{$item}.enchants.*.values" => ['nullable', 'array', 'max:8'],
            "{$item}.enchants.*.values.*" => ['numeric', 'between:'.self::MOD_VALUE_BOUNDS],
            "{$item}.baseVariant" => ['nullable', 'string', 'max:80'],
            "{$item}.grantedSkill" => ['nullable', 'string', 'max:80'],
            "{$item}.grantedLevels" => ['nullable', 'array', 'max:'.PlanItemSchema::MAX_GRANTED_LEVELS],
            "{$item}.grantedLevels.*" => ['integer', 'between:1,'.PlanItemSchema::MAX_GRANTED_LEVEL],
            "{$item}.absentLines" => ['nullable', 'array', 'max:'.PlanItemSchema::MAX_ABSENT_LINES],
            "{$item}.absentLines.*" => ['string', 'max:'.PlanItemSchema::MAX_ABSENT_LINE],
            "{$item}.wornAs" => ['nullable', 'string', 'max:80'],
            "{$item}.runeforgedBase" => ['nullable', 'string', 'max:80'],
            // The jewels in an item's jewel sockets: each empty, or a jewel base with its
            // affixes, the same frozen snapshots as an item's `stats`.
            "{$item}.jewels" => ['nullable', 'array', 'max:6'],
            "{$item}.jewels.*.base.type" => ['nullable', 'string', 'in:base'],
            "{$item}.jewels.*.base.id" => ['nullable', 'string', 'max:120'],
            "{$item}.jewels.*.name" => ['nullable', 'string', 'max:'.PlanSchema::MAX_ITEM_NAME_LENGTH],
            "{$item}.jewels.*.itemLevel" => ['nullable', 'integer'],
            "{$item}.jewels.*.corrupted" => ['nullable', 'boolean'],
            "{$item}.jewels.*.twiceCorrupted" => ['nullable', 'boolean'],
            "{$item}.jewels.*.untagged" => ['nullable', 'boolean'],
            "{$item}.jewels.*.quality" => ['nullable', 'integer', 'min:0', 'max:'.PlanItemSchema::MAX_ITEM_QUALITY],
            "{$item}.jewels.*.qualityType" => ['nullable', 'string', 'max:80'],
            "{$item}.jewels.*.stats" => ['nullable', 'array', 'max:8'],
            "{$item}.jewels.*.stats.*.modId" => ['nullable', 'string', 'max:120'],
            "{$item}.jewels.*.stats.*.text" => ['required', 'string', 'max:200'],
            // A stat is a frozen snapshot, not a live catalogue reference (see
            // ModCatalogue::modSnapshot): `text` is the only field that must always be
            // present (the sole source of truth for display when `modId` is null, a
            // plain-text line nothing could be matched to); everything else is metadata
            // kept from the match, used only while `modId` still resolves.
            "{$item}.stats" => ['nullable', 'array', 'max:20'],
            ...self::markShape("{$item}.stats.*"),
            ...self::markShape("{$item}.jewels.*.stats.*"),
            ...self::markShape("{$item}.uniqueMods.*"),
            "{$item}.stats.*.tags" => ['nullable', 'array', 'max:'.LineTags::MAX_TAGS],
            "{$item}.stats.*.tags.*" => ['string', 'max:'.LineTags::MAX_LENGTH],
            "{$item}.jewels.*.stats.*.tags" => ['nullable', 'array', 'max:'.LineTags::MAX_TAGS],
            "{$item}.jewels.*.stats.*.tags.*" => ['string', 'max:'.LineTags::MAX_LENGTH],
            "{$item}.stats.*.modId" => ['nullable', 'string', 'max:120'],
            "{$item}.stats.*.text" => ['required', 'string', 'max:200'],
            "{$item}.stats.*.name" => ['nullable', 'string', 'max:120'],
            "{$item}.stats.*.type" => ['nullable', 'string', 'in:prefix,suffix'],
            "{$item}.stats.*.family" => ['nullable', 'string', 'max:120'],
            "{$item}.stats.*.tier" => ['nullable', 'integer'],
            "{$item}.stats.*.rolls" => ['nullable', 'array', 'max:8'],
            "{$item}.stats.*.rolls.*.stat" => ['nullable', 'string', 'max:120'],
            "{$item}.stats.*.rolls.*.min" => ['nullable', 'numeric'],
            "{$item}.stats.*.rolls.*.max" => ['nullable', 'numeric'],
            "{$item}.stats.*.values" => ['nullable', 'array', 'max:8'],
            "{$item}.stats.*.values.*" => ['numeric'],
            // A unique's options picked and its own mods (GGPK mod id, one raw value per
            // roll) - distinct from `stats`, which is the author-picked affixes only a
            // base/rare/magic item carries.
            "{$item}.picks" => ['nullable', 'array', 'max:8'],
            "{$item}.picks.*" => ['string', 'max:80'],
            // A base item's implicits as rolled, by mod id at their raw values.
            "{$item}.implicits" => ['nullable', 'array', 'max:20'],
            "{$item}.implicits.*.id" => ['required', 'string', 'max:120'],
            "{$item}.implicits.*.values" => ['nullable', 'array', 'max:8'],
            "{$item}.implicits.*.values.*" => ['numeric', 'between:'.self::MOD_VALUE_BOUNDS],
            "{$item}.uniqueMods" => ['nullable', 'array', 'max:40'],
            "{$item}.uniqueMods.*.id" => ['required', 'string', 'max:120'],
            "{$item}.uniqueMods.*.values" => ['nullable', 'array', 'max:8'],
            "{$item}.uniqueMods.*.values.*" => ['numeric', 'between:'.self::MOD_VALUE_BOUNDS],
            "{$item}.sockets" => ['nullable', 'array', 'max:'.PlanItemSchema::MAX_ITEM_SOCKETS],
            "{$item}.sockets.*" => ['nullable', 'array'],
            "{$item}.sockets.*.type" => ['nullable', 'string', 'in:rune'],
            "{$item}.sockets.*.id" => ['nullable', 'string', 'max:120'],
            "{$item}.priority" => ['nullable', 'integer', 'min:1', 'max:'.PlanSchema::MAX_PRIORITY],
        ];
    }

    /**
     * The field rules of a modifier's marks (see {@see ModMarks}).
     *
     * @return array<string, list<string>>
     */
    private static function markShape(string $mod): array
    {
        return array_fill_keys(array_map(static fn (string $kind): string => "{$mod}.{$kind}", ModMarks::KINDS), ['nullable', 'boolean']);
    }

    /**
     * The item with every matched modifier's values fitted into its live ranges (see
     * {@see ModCatalogue::fitValues}): one saved before an extract changed a roll's scale
     * stays savable instead of failing on a value its author never touched.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    public function fitted(array $item): array
    {
        foreach (is_array($item['stats'] ?? null) ? $item['stats'] : [] as $key => $stat) {
            if (is_array($stat) && is_string($stat['modId'] ?? null) && is_array($stat['values'] ?? null)) {
                $item['stats'][$key]['values'] = $this->catalogue->fitValues($stat['modId'], array_values($stat['values']), ($item['sanctified'] ?? false) === true);
            }
        }

        return $item;
    }

    /**
     * The per-item rules the editor also enforces, rejecting a forged payload rather than
     * silently normalising it away: the shape rules (socket ceilings, uniques without
     * author mods/requirements) from {@see PlanSchema::itemErrors}, and the GGPK affix
     * rules (per-rarity prefix/suffix counts, one mod per family, values in range, base
     * compatibility) from {@see ModCatalogue::modErrors}.
     *
     * @param  array<array-key, mixed>  $item
     * @return list<string>
     */
    public function errors(string $slot, array $item): array
    {
        $stats = is_array($item['stats'] ?? null) ? array_values($item['stats']) : [];
        $base = is_array($item['base'] ?? null) ? $item['base'] : null;
        // The author's `rarity` (see {@see PlanItemSchema::rarityOf}); modErrors holds its
        // mods to it.
        $rarity = PlanItemSchema::rarityOf($base, $stats, $item['rarity'] ?? null);

        return [
            ...PlanSchema::itemErrors($slot, $item, is_string($base['type'] ?? null) && is_string($base['id'] ?? null) ? $this->icons->itemLimits($base) : null),
            ...$this->catalogue->modErrors(
                $rarity,
                $stats,
                $this->baseModDomain($item),
                $this->baseTags($item),
                $this->baseItemClass($item),
                $this->baseAugmentTags($item),
                ($item['corrupted'] ?? false) === true,
                $this->baseImplicitRolls($item),
                is_numeric($item['itemLevel'] ?? null) ? (int) $item['itemLevel'] : null,
                ($base['type'] ?? null) === 'base' && is_string($base['id'] ?? null) ? $base['id'] : null,
                ($item['sanctified'] ?? false) === true,
            ),
            ...$this->uniqueModErrors($item),
            ...$this->jewelErrors($item),
            ...$this->baseVariantErrors($item),
            ...$this->grantedSkillErrors($item),
            ...$this->enchantErrors($item),
            ...$this->qualityTypeErrors($item),
        ];
    }

    /**
     * Which hand a slot's item goes in ({@see IconResolver::itemHandKind}), or null for an
     * empty slot or an item whose base is not known.
     *
     * @return array{itemClass: ?string, inventoryType: ?string, twoHanded: bool}|null
     */
    public function handKind(mixed $item): ?array
    {
        $base = is_array($item) ? ($item['base'] ?? null) : null;

        return is_array($base) && is_string($base['type'] ?? null) && is_string($base['id'] ?? null) && $base['id'] !== ''
            ? $this->icons->itemHandKind(['type' => $base['type'], 'id' => $base['id']])
            : null;
    }

    /**
     * Each enchantment is one the game has, with a value per roll; an instilled one names a
     * notable. Where it goes is not checked: a real item is the proof of it.
     *
     * @param  array<array-key, mixed>  $item
     * @return list<string>
     */
    private function enchantErrors(array $item): array
    {
        $errors = [];
        $seen = [];

        foreach (is_array($item['enchants'] ?? null) ? $item['enchants'] : [] as $enchant) {
            $id = is_array($enchant) && is_string($enchant['id'] ?? null) ? $enchant['id'] : '';
            $values = is_array($enchant['values'] ?? null) ? array_values($enchant['values']) : [];
            $record = $this->icons->enchants()->record($id);
            $instilled = in_array($id, EnchantCatalog::INSTILLED, true);

            if ($record === null || isset($seen[$id]) || count($values) !== count($record['rolls']) || ($instilled && $this->icons->enchants()->passive((int) $values[0]) === null)) {
                $errors[] = 'An enchantment is not one the game has.';
            }

            $seen[$id] = true;
        }

        return array_values(array_unique($errors));
    }

    /**
     * A Catalyst's quality is of a kind the item's class takes.
     *
     * @param  array<array-key, mixed>  $item
     * @return list<string>
     */
    private function qualityTypeErrors(array $item): array
    {
        $type = $item['qualityType'] ?? null;

        if (! is_string($type) || $type === '') {
            return [];
        }

        $classes = $this->icons->enchants()->qualityTypes()[$type]['itemClasses'] ?? [];
        $class = $this->handKind($item)['itemClass'] ?? null;

        return in_array($class, $classes, true) ? [] : ['This item does not take that catalyst.'];
    }

    /**
     * The mod-matching tags of an item's chosen base, or an empty list when it has no
     * base (or a unique, whose base type - and thus tags - is unknown), so mod
     * compatibility is only enforced once a real base is picked.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function baseTags(array $item): array
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return $this->icons->itemTags($base['id']);
    }

    /**
     * The rolls of an item's chosen base's implicits and of its runes (what changes the
     * prefixes and suffixes it takes), or empty when it has no base (or a unique).
     *
     * @param  array<array-key, mixed>  $item
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    private function baseImplicitRolls(array $item): array
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return $this->icons->itemImplicitRolls($base['id'], PlanItemSchema::runeNames($item));
    }

    /**
     * The tags the runes in an item's sockets give its chosen base (a warping rune's
     * `soul` on a body armour), or empty when it has no base (or a unique).
     *
     * @param  array<array-key, mixed>  $item
     * @return list<string>
     */
    private function baseAugmentTags(array $item): array
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return $this->icons->augmentTags($base['id'], PlanItemSchema::runeNames($item));
    }

    /**
     * The GGPK mod domain of an item's chosen base, or null when it has no base (or a
     * unique). Joined domain-first with {@see baseTags} so a base only takes mods of its
     * own domain (gear "Item", flasks/charms "Flask").
     *
     * @param  array<string, mixed>  $item
     */
    private function baseModDomain(array $item): int|string|null
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return null;
        }

        return $this->icons->itemModDomain($base['id']);
    }

    /**
     * The GGPK item class of an item's chosen base, or null when it has no base (or a
     * unique). Gates essence-only mods, which target item classes instead of tags.
     *
     * @param  array<string, mixed>  $item
     */
    private function baseItemClass(array $item): ?string
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return null;
        }

        return $this->icons->itemClass($base['id']);
    }

    /**
     * A unique item's mods, checked against its definition at its options picked - the
     * counterpart to {@see ModCatalogue::modErrors} for `stats`: each a mod of a line its
     * options bring, once, with one raw value per roll. A value may be past its range: real
     * items have them, rolled before a patch or changed by a corruption. Picks its
     * definition does not offer are refused.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function uniqueModErrors(array $item): array
    {
        // Whether the item is unique is read straight from its base reference, same as
        // {@see PlanItemSchema::rarityOf} - the author's own `rarity` input cannot make one.
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'unique' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        $wornAs = is_string($item['wornAs'] ?? null) && $item['wornAs'] !== '' ? $item['wornAs'] : null;
        $definition = $this->icons->itemDefinition($item);
        $uniqueMods = is_array($item['uniqueMods'] ?? null) ? array_values($item['uniqueMods']) : [];
        $picks = is_array($item['picks'] ?? null) ? $item['picks'] : [];

        if ($definition === null) {
            return $uniqueMods === [] ? [] : ['A unique item with no known mods carries modifiers.'];
        }

        if ($wornAs !== null && $definition['base'] !== $wornAs) {
            return ["This item does not turn into {$wornAs}."];
        }

        if (UniquePicks::valid($picks, $definition) != $picks) {
            return ['A unique item picks an option it does not offer.'];
        }

        if (UniquePicks::repeats($picks, $definition)) {
            return ['A unique item has one of its modifiers twice.'];
        }

        $records = $this->icons->uniqueModRecords($definition);
        $lines = [];

        foreach ([...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)] as $line) {
            if (isset($line['id'], $records[$line['id']])) {
                $lines[$line['id']] = true;
            }
        }

        // An option of the unique's own may bring one (The Adorned's), which is none of the item's.
        $vaal = array_diff(UniqueModCatalog::idsOf($definition), UniqueModCatalog::idsOf($this->icons->uniqueDefinition($base['id'], $wornAs) ?? []));

        if ($vaal !== [] && empty($item['corrupted'])) {
            return ['Only a corrupted unique item has Vaal modifiers.'];
        }

        if (count($vaal) > UniqueModCatalog::MAX_VAAL) {
            return ['A unique item has at most '.UniqueModCatalog::MAX_VAAL.' Vaal modifiers.'];
        }

        $errors = [];
        $seen = [];

        foreach ($uniqueMods as $mod) {
            $id = is_array($mod) && is_string($mod['id'] ?? null) ? $mod['id'] : '';

            if (! isset($lines[$id]) || isset($seen[$id])) {
                $errors[] = 'A unique item modifier is not one of its mods.';

                continue;
            }

            $seen[$id] = true;
            $rolls = array_values($records[$id]['rolls'] ?? []);
            $values = is_array($mod['values'] ?? null) ? array_values($mod['values']) : [];

            if (count($values) !== count($rolls)) {
                $errors[] = "A unique item modifier's value count does not match its rolls.";
            }
        }

        return $errors;
    }

    /**
     * The row of its base's name an item names: one of its base's rows (item-extractor's
     * `baseVariants`), and not a row only a unique is on.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function baseVariantErrors(array $item): array
    {
        $row = $item['baseVariant'] ?? null;
        $base = is_array($item['base'] ?? null) ? $item['base'] : null;

        if (! is_string($row) || $row === '' || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        foreach ($this->icons->baseRows($base['id']) as $candidate) {
            if ($candidate['id'] === $row) {
                return $candidate['uniqueOnly'] ? ['Only a unique item is on this base\'s row.'] : [];
            }
        }

        return ['This base has no such row.'];
    }

    /**
     * The skill an item has of the several its base grants one of: one of those.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function grantedSkillErrors(array $item): array
    {
        $skill = $item['grantedSkill'] ?? null;
        $base = is_array($item['base'] ?? null) ? $item['base'] : null;

        if (! is_string($skill) || $skill === '' || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return in_array($skill, array_column($this->icons->skillChoices($base['id'], is_string($item['baseVariant'] ?? null) ? $item['baseVariant'] : null), 'gem'), true)
            ? []
            : ['This base does not grant that skill.'];
    }

    /**
     * The jewels in an item's jewel sockets: no more than the sockets it has, each on a
     * jewel base, its affixes by the jewel's own rules ({@see ModCatalogue::modErrors}).
     * Which jewels the item takes is poe2-toolkit's rule, checked as the planner puts the
     * item together.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function jewelErrors(array $item): array
    {
        $errors = [];
        $jewels = is_array($item['jewels'] ?? null) ? array_values($item['jewels']) : [];
        $filled = array_keys(array_filter($jewels, is_array(...)));

        $sockets = $this->icons->jewelSockets(is_array($item['base'] ?? null) ? $item['base'] : null, PlanItemSchema::runeNames($item));

        if ($filled !== [] && max($filled) >= $sockets) {
            $errors[] = $sockets === 0 ? 'This item has no jewel sockets.' : "This item has {$sockets} jewel sockets.";
        }

        foreach ($jewels as $jewel) {
            $id = is_array($jewel) && is_string($jewel['base']['id'] ?? null) ? $jewel['base']['id'] : null;

            if ($id === null) {
                continue;
            }

            if ($this->icons->itemClass($id) !== 'Jewel') {
                $errors[] = 'A jewel socket holds a jewel only.';

                continue;
            }

            $stats = is_array($jewel['stats'] ?? null) ? array_values($jewel['stats']) : [];
            $rarity = PlanItemSchema::rarityOf(['type' => 'base', 'id' => $id], $stats, $jewel['rarity'] ?? null);

            array_push($errors, ...$this->catalogue->modErrors($rarity, $stats, $this->icons->itemModDomain($id), $this->icons->itemTags($id), 'Jewel', corrupted: ($jewel['corrupted'] ?? false) === true, implicitRolls: $this->icons->itemImplicitRolls($id), base: $id));
        }

        return $errors;
    }
}
