<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Uniques\UniquePicks;
use App\Rules\LiveGameEra;
use App\Support\Planner\GemValues;
use App\Support\Planner\OffHandRule;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;
use App\Tree\OffHandRules;
use App\Tree\TreeAllocation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared validation for creating and updating a build plan. Field shape lives in
 * {@see rules()}; the tabs integrity rule runs in {@see after()} so a forged payload
 * can't invent an unknown base-phase id, let a custom tab squat on one, or exceed the
 * custom-tab cap. The exposed {@see planData()} is the canonicalised JSON the
 * controller persists.
 *
 * No auth: authoring a guide is a guest action, like the rest of the build tooling.
 */
abstract class PlanRequest extends FormRequest
{
    /** What a mod's raw value may be: past any the game has (a duration in milliseconds). */
    private const string MOD_VALUE_BOUNDS = '-10000000,10000000';

    /**
     * Each weapon set's main-hand slot mapped to its off-hand slot.
     *
     * @var array<string, string>
     */
    private const array WEAPON_PAIRS = [
        'weapon1' => 'weapon2',
        'weapon1swap' => 'weapon2swap',
        'weapon1set3' => 'weapon2set3',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Fit every matched modifier's values into its live ranges before validation (see
     * {@see ModCatalogue::fitValues}): a plan saved before an extract changed a roll's
     * scale stays savable instead of failing on a value its author never touched.
     */
    protected function prepareForValidation(): void
    {
        $sections = $this->input('sections');

        if (! is_array($sections)) {
            return;
        }

        $catalogue = app(ModCatalogue::class);

        foreach ($sections as $sectionKey => $section) {
            $slots = is_array($section) && is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [];

            foreach ($slots as $slotKey => $item) {
                $stats = is_array($item) && is_array($item['stats'] ?? null) ? $item['stats'] : [];

                foreach ($stats as $statKey => $stat) {
                    if (is_array($stat) && is_string($stat['modId'] ?? null) && is_array($stat['values'] ?? null)) {
                        $sections[$sectionKey]['items']['slots'][$slotKey]['stats'][$statKey]['values']
                            = $catalogue->fitValues($stat['modId'], array_values($stat['values']));
                    }
                }
            }
        }

        $this->merge(['sections' => $sections]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:20000'],
            'mode' => ['required', 'string', 'in:'.implode(',', PlanSchema::MODES)],
            // The patch the editor loaded its data with, checked against the live era
            // and never stored. Optional only so a tab opened before the field existed
            // can still save; when sent it must belong to the live era.
            'gamePatch' => ['nullable', 'string', 'max:32', new LiveGameEra],

            // Build-level class + ascendancy (one per plan) for the visual tree.
            'build' => ['nullable', 'array'],
            'build.className' => ['nullable', 'string', 'max:50'],
            'build.ascendId' => ['nullable', 'string', 'max:50'],

            // Per-phase visual gem groups and character level (only the gems group carries them).
            'sections.*.gems.characterLevel' => ['nullable', 'integer', 'min:1', 'max:'.PlanSchema::MAX_CHARACTER_LEVEL],
            'sections.*.gems.groups' => ['nullable', 'array', 'max:24'],
            'sections.*.gems.groups.*.id' => ['nullable', 'string', 'max:60'],
            'sections.*.gems.groups.*.gems' => ['nullable', 'array', 'max:12'],
            'sections.*.gems.groups.*.gems.*.type' => ['required', 'string', 'in:gem'],
            'sections.*.gems.groups.*.gems.*.id' => ['required', 'string', 'max:120'],
            // Each only where the author gave it; how far it goes is validateGems()'.
            'sections.*.gems.groups.*.gems.*.level' => ['nullable', 'integer', 'min:1'],
            'sections.*.gems.groups.*.gems.*.quality' => ['nullable', 'integer', 'min:0'],
            'sections.*.gems.groups.*.gems.*.corrupted' => ['nullable', 'boolean'],
            'sections.*.gems.groups.*.gems.*.levelFromCorruption' => ['nullable', 'integer', 'in:-1,0,1'],

            // Per-phase equipment slots: each is a full item (only the items group).
            'sections.*.items.slots' => ['nullable', 'array'],
            'sections.*.items.slots.*.rarity' => ['nullable', 'string', 'in:'.implode(',', PlanSchema::ITEM_RARITIES)],
            'sections.*.items.slots.*.base' => ['nullable', 'array'],
            'sections.*.items.slots.*.base.type' => ['nullable', 'string', 'in:base,unique'],
            'sections.*.items.slots.*.base.id' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.name' => ['nullable', 'string', 'max:'.PlanSchema::MAX_ITEM_NAME_LENGTH],
            'sections.*.items.slots.*.corrupted' => ['nullable', 'boolean'],
            'sections.*.items.slots.*.sanctified' => ['nullable', 'boolean'],
            'sections.*.items.slots.*.mirrored' => ['nullable', 'boolean'],
            'sections.*.items.slots.*.foil' => ['nullable', 'boolean'],
            'sections.*.items.slots.*.qualityType' => ['nullable', 'string', 'max:80'],
            // What was put on the item over its own mods, by mod id at raw values.
            'sections.*.items.slots.*.enchants' => ['nullable', 'array', 'max:12'],
            'sections.*.items.slots.*.enchants.*.id' => ['required', 'string', 'max:120'],
            'sections.*.items.slots.*.enchants.*.values' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.enchants.*.values.*' => ['numeric', 'between:'.self::MOD_VALUE_BOUNDS],
            'sections.*.items.slots.*.baseVariant' => ['nullable', 'string', 'max:80'],
            // The jewels in an item's jewel sockets: each empty, or a jewel base with its
            // affixes, the same frozen snapshots as an item's `stats`.
            'sections.*.items.slots.*.jewels' => ['nullable', 'array', 'max:6'],
            'sections.*.items.slots.*.jewels.*.base.type' => ['nullable', 'string', 'in:base'],
            'sections.*.items.slots.*.jewels.*.base.id' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.jewels.*.corrupted' => ['nullable', 'boolean'],
            'sections.*.items.slots.*.jewels.*.stats' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.jewels.*.stats.*.modId' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.jewels.*.stats.*.text' => ['required', 'string', 'max:200'],
            // A stat is a frozen snapshot, not a live catalogue reference (see
            // ModCatalogue::modSnapshot): `text` is the only field that must always be
            // present (the sole source of truth for display when `modId` is null, a
            // plain-text line nothing could be matched to); everything else is metadata
            // kept from the match, used only while `modId` still resolves.
            'sections.*.items.slots.*.stats' => ['nullable', 'array', 'max:20'],
            'sections.*.items.slots.*.stats.*.modId' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.stats.*.text' => ['required', 'string', 'max:200'],
            'sections.*.items.slots.*.stats.*.name' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.stats.*.type' => ['nullable', 'string', 'in:prefix,suffix'],
            'sections.*.items.slots.*.stats.*.family' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.stats.*.tier' => ['nullable', 'integer'],
            'sections.*.items.slots.*.stats.*.rolls' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.stats.*.rolls.*.stat' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.stats.*.rolls.*.min' => ['nullable', 'numeric'],
            'sections.*.items.slots.*.stats.*.rolls.*.max' => ['nullable', 'numeric'],
            'sections.*.items.slots.*.stats.*.values' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.stats.*.values.*' => ['numeric'],
            // A unique's options picked and its own mods (GGPK mod id, one raw value per
            // roll) - distinct from `stats`, which is the author-picked affixes only a
            // base/rare/magic item carries.
            'sections.*.items.slots.*.picks' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.picks.*' => ['string', 'max:80'],
            // A base item's implicits as rolled, by mod id at their raw values.
            'sections.*.items.slots.*.implicits' => ['nullable', 'array', 'max:20'],
            'sections.*.items.slots.*.implicits.*.id' => ['required', 'string', 'max:120'],
            'sections.*.items.slots.*.implicits.*.values' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.implicits.*.values.*' => ['numeric', 'between:'.self::MOD_VALUE_BOUNDS],
            'sections.*.items.slots.*.uniqueMods' => ['nullable', 'array', 'max:40'],
            'sections.*.items.slots.*.uniqueMods.*.id' => ['required', 'string', 'max:120'],
            'sections.*.items.slots.*.uniqueMods.*.values' => ['nullable', 'array', 'max:8'],
            'sections.*.items.slots.*.uniqueMods.*.values.*' => ['numeric', 'between:'.self::MOD_VALUE_BOUNDS],
            'sections.*.items.slots.*.sockets' => ['nullable', 'array', 'max:'.PlanItemSchema::MAX_ITEM_SOCKETS],
            'sections.*.items.slots.*.sockets.*' => ['nullable', 'array'],
            'sections.*.items.slots.*.sockets.*.type' => ['nullable', 'string', 'in:rune'],
            'sections.*.items.slots.*.sockets.*.id' => ['nullable', 'string', 'max:120'],
            'sections.*.items.slots.*.priority' => ['nullable', 'integer', 'min:1', 'max:'.PlanSchema::MAX_PRIORITY],

            // Per-phase passive-tree allocation (only the tree group carries one).
            'sections.*.tree.allocation' => ['nullable', 'array'],
            'sections.*.tree.allocation.allocated' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.allocated.*' => ['integer'],
            'sections.*.tree.notablePriority' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.notablePriority.*' => ['integer'],
            'sections.*.tree.questRewards' => ['nullable', 'array', 'max:'.PlanSchema::MAX_QUEST_REWARDS],
            'sections.*.tree.questRewards.*' => ['integer'],
            'sections.*.tree.allocation.treeVersion' => ['nullable', 'string', 'max:20'],
            'sections.*.tree.allocation.attributeChoices' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.weaponSets' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.variantChoices' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.jewels' => ['nullable', 'array', 'max:600'],

            'tabs' => ['required', 'array', 'max:'.(count(PlanSchema::BASE_TABS) + PlanSchema::MAX_CUSTOM_TABS)],
            'tabs.*.id' => ['required', 'string', 'max:60'],
            'tabs.*.label' => ['required', 'string', 'max:60'],
            'tabs.*.kind' => ['required', 'string', 'in:base,custom'],

            'sections' => ['nullable', 'array'],
            'sections.*.items.notes' => ['nullable', 'string', 'max:20000'],
            'sections.*.gems.notes' => ['nullable', 'string', 'max:20000'],
            'sections.*.tree.notes' => ['nullable', 'string', 'max:20000'],
            'sections.*.items.entries' => ['nullable', 'array', 'max:200'],
            'sections.*.gems.entries' => ['nullable', 'array', 'max:200'],
            'sections.*.tree.entries' => ['nullable', 'array', 'max:200'],
            'sections.*.*.entries.*.name' => ['nullable', 'string', 'max:200'],
            'sections.*.*.entries.*.note' => ['nullable', 'string', 'max:2000'],
            'sections.*.gems.entries.*.kind' => ['nullable', 'string', 'in:'.implode(',', PlanSchema::GEM_KINDS)],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validation): void {
                if ($validation->errors()->isNotEmpty()) {
                    return;
                }

                $error = PlanSchema::tabsError($this->input('tabs'));

                if ($error !== null) {
                    $validation->errors()->add('tabs', $error);
                }

                $this->validateItems($validation);
                $this->validateGems($validation);
            },
        ];
    }

    /**
     * Hold every gem's level, quality and corruption to what the gem can have.
     */
    private function validateGems(Validator $validation): void
    {
        $sections = $this->input('sections');
        $icons = app(IconResolver::class);

        foreach (is_array($sections) ? $sections : [] as $sectionKey => $section) {
            foreach ($section['gems']['groups'] ?? [] as $group) {
                foreach ($group['gems'] ?? [] as $gem) {
                    $values = GemValues::canonical($gem);

                    foreach (GemValues::problems($values, $icons->gemLimits($gem['id'], isset($values['corrupted']))) as $problem) {
                        $name = $icons->resolveReference('gem', $gem['id'])['name'] ?? $gem['id'];
                        $validation->errors()->add("sections.{$sectionKey}.gems.groups", "{$name}: {$problem}.");
                    }
                }
            }
        }
    }

    /**
     * Enforce the per-item rules the paper-doll UI also enforces, rejecting a forged
     * payload rather than silently normalising it away: the shape rules (socket ceilings,
     * uniques without author mods/requirements) from {@see PlanSchema::itemErrors}, and
     * the GGPK affix rules (per-rarity prefix/suffix counts, one mod per family, values in
     * range, base compatibility) from {@see ModCatalogue::modErrors}.
     */
    private function validateItems(Validator $validation): void
    {
        $sections = $this->input('sections');

        if (! is_array($sections)) {
            return;
        }

        $catalogue = app(ModCatalogue::class);
        $icons = app(IconResolver::class);
        $offHandRules = app(OffHandRules::class);

        foreach ($sections as $sectionKey => $section) {
            $slots = $section['items']['slots'] ?? null;

            if (! is_array($slots)) {
                continue;
            }

            // A gearing-priority number is unique across a phase's equipment.
            $seenPriorities = [];

            foreach ($slots as $slot => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $stats = is_array($item['stats'] ?? null) ? array_values($item['stats']) : [];
                // The author's `rarity` (see {@see PlanItemSchema::rarityOf}); modErrors holds
                // its mods to it.
                $rarity = PlanItemSchema::rarityOf(is_array($item['base'] ?? null) ? $item['base'] : null, $stats, $item['rarity'] ?? null);

                $messages = [
                    ...PlanSchema::itemErrors((string) $slot, $item, is_array($item['base'] ?? null) && is_string($item['base']['type'] ?? null) && is_string($item['base']['id'] ?? null) ? $icons->itemLimits($item['base']) : null),
                    ...$catalogue->modErrors(
                        $rarity,
                        $stats,
                        self::baseModDomain($item, $icons),
                        self::baseTags($item, $icons),
                        self::baseItemClass($item, $icons),
                        self::baseAugmentTags($item, $icons),
                        ($item['corrupted'] ?? false) === true,
                        self::baseImplicitRolls($item, $icons),
                        is_numeric($item['itemLevel'] ?? null) ? (int) $item['itemLevel'] : null,
                        ($item['base']['type'] ?? null) === 'base' && is_string($item['base']['id'] ?? null) ? $item['base']['id'] : null,
                    ),
                    ...self::uniqueModErrors($item, $icons),
                    ...self::jewelErrors($item, $icons, $catalogue),
                    ...self::baseVariantErrors($item, $icons),
                    ...self::enchantErrors($item, $icons),
                    ...self::qualityTypeErrors($item, $icons),
                ];

                $priority = $item['priority'] ?? null;

                if (is_numeric($priority)) {
                    if (in_array((int) $priority, $seenPriorities, true)) {
                        $messages[] = 'Each item needs its own priority number.';
                    } else {
                        $seenPriorities[] = (int) $priority;
                    }
                }

                foreach ($messages as $message) {
                    $validation->errors()->add("sections.{$sectionKey}.items.slots.{$slot}", $message);
                }
            }

            // What each set's main hand lets in its off hand, by the doll's rules and the
            // phase's passives and items (Giant's Blood) - checked for every weapon set.
            $rules = [
                ...$offHandRules->of(TreeAllocation::fromArray(is_array($section['tree']['allocation'] ?? null) ? $section['tree']['allocation'] : [])),
                ...OffHandRule::givenBy(self::uniqueModStats($slots, $icons)),
            ];

            foreach (self::WEAPON_PAIRS as $weapon => $offhand) {
                $main = self::handKind($slots[$weapon] ?? null, $icons);

                // A main hand whose base is not known (a unique not synced yet) decides nothing.
                if ($main === null && self::hasBase($slots[$weapon] ?? null)) {
                    continue;
                }

                $problem = OffHandRule::problem(
                    $main,
                    self::handKind($slots[$offhand] ?? null, $icons),
                    (($slots[$offhand]['base']['type'] ?? null) === 'unique'),
                    $rules,
                );

                if ($problem !== null) {
                    $validation->errors()->add("sections.{$sectionKey}.items.slots.{$offhand}", $problem);
                }
            }
        }
    }

    /** Whether a slot holds an item with a chosen base/unique. */
    private static function hasBase(mixed $item): bool
    {
        $base = is_array($item) ? ($item['base'] ?? null) : null;

        return is_array($base) && is_string($base['id'] ?? null) && $base['id'] !== '';
    }

    /**
     * Each enchantment is one the game has, with a value per roll; an instilled one names a
     * notable. Where it goes is not checked: a real item is the proof of it.
     *
     * @param  array<array-key, mixed>  $item
     * @return list<string>
     */
    private static function enchantErrors(array $item, IconResolver $icons): array
    {
        $errors = [];
        $seen = [];

        foreach (is_array($item['enchants'] ?? null) ? $item['enchants'] : [] as $enchant) {
            $id = is_array($enchant) && is_string($enchant['id'] ?? null) ? $enchant['id'] : '';
            $values = is_array($enchant['values'] ?? null) ? array_values($enchant['values']) : [];
            $record = $icons->enchants()->record($id);
            $instilled = in_array($id, EnchantCatalog::INSTILLED, true);

            if ($record === null || isset($seen[$id]) || count($values) !== count($record['rolls']) || ($instilled && $icons->enchants()->passive((int) $values[0]) === null)) {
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
    private static function qualityTypeErrors(array $item, IconResolver $icons): array
    {
        $type = $item['qualityType'] ?? null;

        if (! is_string($type) || $type === '') {
            return [];
        }

        $classes = $icons->enchants()->qualityTypes()[$type]['itemClasses'] ?? [];
        $class = self::handKind($item, $icons)['itemClass'] ?? null;

        return in_array($class, $classes, true) ? [] : ['This item does not take that catalyst.'];
    }

    /**
     * The stats the mods of a phase's uniques roll.
     *
     * @param  array<array-key, mixed>  $slots
     * @return list<string>
     */
    private static function uniqueModStats(array $slots, IconResolver $icons): array
    {
        $stats = [];

        foreach ($slots as $item) {
            $base = is_array($item) ? ($item['base'] ?? null) : null;
            $definition = is_array($base) && ($base['type'] ?? null) === 'unique' && is_string($base['id'] ?? null) ? $icons->uniqueDefinition($base['id']) : null;

            if ($definition === null) {
                continue;
            }

            // Its definition's at its options picked: the editor stores only the mods whose
            // values the author set.
            $picks = UniquePicks::valid(is_array($item['picks'] ?? null) ? $item['picks'] : [], $definition);
            $lines = [...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)];
            $records = array_intersect_key($icons->uniqueModRecords($definition), array_flip(array_filter(array_column($lines, 'id'), is_string(...))));

            foreach ($records as $record) {
                $stats = [...$stats, ...array_column($record['rolls'] ?? [], 'stat')];
            }
        }

        return $stats;
    }

    /**
     * Which hand a slot's item goes in ({@see IconResolver::itemHandKind}), or null for an
     * empty slot or an item whose base is not known.
     *
     * @return array{itemClass: ?string, inventoryType: ?string, twoHanded: bool}|null
     */
    private static function handKind(mixed $item, IconResolver $icons): ?array
    {
        $base = is_array($item) ? ($item['base'] ?? null) : null;

        return is_array($base) && is_string($base['type'] ?? null) && is_string($base['id'] ?? null) && $base['id'] !== ''
            ? $icons->itemHandKind(['type' => $base['type'], 'id' => $base['id']])
            : null;
    }

    /**
     * The mod-matching tags of an item's chosen base, or an empty list when it has no
     * base (or a unique, whose base type - and thus tags - is unknown), so mod
     * compatibility is only enforced once a real base is picked.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private static function baseTags(array $item, IconResolver $icons): array
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return $icons->itemTags($base['id']);
    }

    /**
     * The rolls of an item's chosen base's implicits and of its runes (what changes the
     * prefixes and suffixes it takes), or empty when it has no base (or a unique).
     *
     * @param  array<array-key, mixed>  $item
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    private static function baseImplicitRolls(array $item, IconResolver $icons): array
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return $icons->itemImplicitRolls($base['id'], PlanItemSchema::runeNames($item));
    }

    /**
     * The tags the runes in an item's sockets give its chosen base (a warping rune's
     * `soul` on a body armour), or empty when it has no base (or a unique).
     *
     * @param  array<array-key, mixed>  $item
     * @return list<string>
     */
    private static function baseAugmentTags(array $item, IconResolver $icons): array
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        return $icons->augmentTags($base['id'], PlanItemSchema::runeNames($item));
    }

    /**
     * The GGPK mod domain of an item's chosen base, or null when it has no base (or a
     * unique). Joined domain-first with {@see baseTags} so a base only takes mods of its
     * own domain (gear "Item", flasks/charms "Flask").
     *
     * @param  array<string, mixed>  $item
     */
    private static function baseModDomain(array $item, IconResolver $icons): int|string|null
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return null;
        }

        return $icons->itemModDomain($base['id']);
    }

    /**
     * The GGPK item class of an item's chosen base, or null when it has no base (or a
     * unique). Gates essence-only mods, which target item classes instead of tags.
     *
     * @param  array<string, mixed>  $item
     */
    private static function baseItemClass(array $item, IconResolver $icons): ?string
    {
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return null;
        }

        return $icons->itemClass($base['id']);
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
    private static function uniqueModErrors(array $item, IconResolver $icons): array
    {
        // Whether the item is unique is read straight from its base reference, same as
        // {@see PlanItemSchema::rarityOf} - the author's own `rarity` input cannot make one.
        $base = $item['base'] ?? null;

        if (! is_array($base) || ($base['type'] ?? null) !== 'unique' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        $definition = $icons->uniqueDefinition($base['id']);
        $uniqueMods = is_array($item['uniqueMods'] ?? null) ? array_values($item['uniqueMods']) : [];
        $picks = is_array($item['picks'] ?? null) ? $item['picks'] : [];

        if ($definition === null) {
            return $uniqueMods === [] ? [] : ['A unique item with no known mods carries modifiers.'];
        }

        if (UniquePicks::valid($picks, $definition) != $picks) {
            return ['A unique item picks an option it does not offer.'];
        }

        $records = $icons->uniqueModRecords($definition);
        $lines = [];

        foreach ([...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)] as $line) {
            if (isset($line['id'], $records[$line['id']])) {
                $lines[$line['id']] = true;
            }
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
    private static function baseVariantErrors(array $item, IconResolver $icons): array
    {
        $row = $item['baseVariant'] ?? null;
        $base = is_array($item['base'] ?? null) ? $item['base'] : null;

        if (! is_string($row) || $row === '' || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null)) {
            return [];
        }

        foreach ($icons->baseRows($base['id']) as $candidate) {
            if ($candidate['id'] === $row) {
                return $candidate['uniqueOnly'] ? ['Only a unique item is on this base\'s row.'] : [];
            }
        }

        return ['This base has no such row.'];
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
    private static function jewelErrors(array $item, IconResolver $icons, ModCatalogue $catalogue): array
    {
        $errors = [];
        $jewels = is_array($item['jewels'] ?? null) ? array_values($item['jewels']) : [];
        $filled = array_keys(array_filter($jewels, is_array(...)));

        $sockets = $icons->jewelSockets(is_array($item['base'] ?? null) ? $item['base'] : null, PlanItemSchema::runeNames($item));

        if ($filled !== [] && max($filled) >= $sockets) {
            $errors[] = $sockets === 0 ? 'This item has no jewel sockets.' : "This item has {$sockets} jewel sockets.";
        }

        foreach ($jewels as $jewel) {
            $id = is_array($jewel) && is_string($jewel['base']['id'] ?? null) ? $jewel['base']['id'] : null;

            if ($id === null) {
                continue;
            }

            if ($icons->itemClass($id) !== 'Jewel') {
                $errors[] = 'A jewel socket holds a jewel only.';

                continue;
            }

            $stats = is_array($jewel['stats'] ?? null) ? array_values($jewel['stats']) : [];
            $rarity = PlanItemSchema::rarityOf(['type' => 'base', 'id' => $id], $stats, $jewel['rarity'] ?? null);

            array_push($errors, ...$catalogue->modErrors($rarity, $stats, $icons->itemModDomain($id), $icons->itemTags($id), 'Jewel', corrupted: ($jewel['corrupted'] ?? false) === true, implicitRolls: $icons->itemImplicitRolls($id), base: $id));
        }

        return $errors;
    }

    /**
     * The canonicalised plan JSON to persist: base-tab prefix enforced, orphan
     * sections dropped, every entry normalised, its priority reset to list order, and
     * every item's defensive properties clamped against its resolved base's real GGPK
     * defensive stats.
     *
     * @return array<string, mixed>
     */
    public function planData(): array
    {
        $canonical = PlanSchema::canonicalize([
            'description' => (string) $this->input('description', ''),
            'mode' => (string) $this->input('mode'),
            'build' => is_array($this->input('build')) ? $this->input('build') : [],
            'tabs' => is_array($this->input('tabs')) ? $this->input('tabs') : [],
            'sections' => is_array($this->input('sections')) ? $this->input('sections') : [],
        ]);

        return self::clampDefenceProps($canonical, app(IconResolver::class));
    }

    /**
     * Clamp every item's armour/evasion/energy shield/block to 0 for a defence type its
     * resolved base (or, for a unique, its own synced base type - see
     * {@see IconResolver::uniqueBaseType}) doesn't actually have. This is a silent
     * correction, not a rejection: `props` was free-typed with no validation at all
     * before this base defensive data existed, so a stored plan can already carry a
     * value GGPK now says is impossible (a stale value left over from a base swap that
     * never reset it, a typo, ...). Rejecting the whole save on an untouched slot would
     * make an existing plan impossible to save again until the author found and fixed a
     * field the editor may not even show anymore; clamping it here instead makes every
     * save self-healing, with no dead end. Unresolved/unsynced items are left exactly
     * as submitted - there's nothing to clamp against yet.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function clampDefenceProps(array $data, IconResolver $icons): array
    {
        $sections = is_array($data['sections'] ?? null) ? $data['sections'] : [];

        foreach ($sections as $sectionKey => $section) {
            $slots = is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [];

            foreach ($slots as $slotKey => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $data['sections'][$sectionKey]['items']['slots'][$slotKey]['props']
                    = self::clampItemProps($item, $icons);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{quality: int, armour: int, evasion: int, energyShield: int, block: int}
     */
    private static function clampItemProps(array $item, IconResolver $icons): array
    {
        /** @var array{quality: int, armour: int, evasion: int, energyShield: int, block: int} $props */
        $props = is_array($item['props'] ?? null) ? $item['props'] : [];
        $base = $item['base'] ?? null;

        if (! is_array($base) || ! is_string($base['id'] ?? null)) {
            return $props;
        }

        $type = $base['type'] ?? null;

        $armour = match ($type) {
            'base' => $icons->itemArmour($base['id']),
            'unique' => $icons->itemArmour($icons->uniqueBaseType($base['id'])),
            default => null,
        };

        if ($armour === null) {
            return $props;
        }

        foreach (['armour', 'evasion', 'energyShield', 'block'] as $key) {
            if ($armour[$key] === 0) {
                $props[$key] = 0;
            }
        }

        return $props;
    }

    public function title(): string
    {
        return trim((string) $this->input('title'));
    }
}
