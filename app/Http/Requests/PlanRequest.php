<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;
use App\Pob\Uniques\UniquePicks;
use App\Rules\LiveGameEra;
use App\Support\Planner\BodyRunes;
use App\Support\Planner\CharacterAttributes;
use App\Support\Planner\GemGroupSchema;
use App\Support\Planner\GemMinion;
use App\Support\Planner\GemValues;
use App\Support\Planner\OffHandRule;
use App\Support\Planner\PlanItemRules;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PlanTabs;
use App\Support\Planner\SkillSource;
use App\Support\Planner\Upgrades\PlanUpgrades;
use App\Tree\OffHandRules;
use App\Tree\TreeAllocation;
use App\Tree\TreeJewelRules;
use App\Tree\TreeSnapshot;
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
     * {@see PlanItemRules::fitted}): a plan saved before an extract changed a roll's
     * scale stays savable instead of failing on a value its author never touched.
     */
    protected function prepareForValidation(): void
    {
        $sections = $this->input('sections');

        if (! is_array($sections)) {
            return;
        }

        $sections = self::withConfigAsSent($sections, $this->isJson() ? json_decode($this->getContent(), true)['sections'] ?? [] : []);

        $this->merge(['sections' => self::fitted($sections)]);
    }

    /**
     * @param  array<array-key, mixed>  $sections
     * @return array<array-key, mixed>
     */
    private static function fitted(array $sections): array
    {
        $itemRules = app(PlanItemRules::class);
        $jewelRules = app(TreeJewelRules::class);

        foreach ($sections as $sectionKey => $section) {
            $slots = is_array($section) ? ($section['items']['slots'] ?? null) : null;
            $jewels = is_array($section) ? ($section['tree']['allocation']['jewels'] ?? null) : null;

            foreach (is_array($slots) ? $slots : [] as $slotKey => $item) {
                if (is_array($item)) {
                    $sections[$sectionKey]['items']['slots'][$slotKey] = $itemRules->fitted($item);
                }
            }

            if (is_array($jewels)) {
                $sections[$sectionKey]['tree']['allocation']['jewels'] = $jewelRules->fitted($jewels);
            }
        }

        return $sections;
    }

    /**
     * Bring a plan of an older version to the current one before its items are checked: the
     * rules read the current shape alone. Only for a plan that keeps to {@see contentRules}.
     */
    private function upgradePlan(): void
    {
        $version = (int) ($this->input('schemaVersion') ?? PlanSchema::UNSAID_VERSION);

        if ($version >= PlanSchema::CURRENT_VERSION) {
            return;
        }

        $plan = PlanUpgrades::apply($this->content(), $version);

        $this->merge([...$plan, 'sections' => self::fitted($plan['sections']), 'schemaVersion' => PlanSchema::CURRENT_VERSION]);
    }

    /**
     * @return array{description: string, mode: string, build: array<array-key, mixed>, tabs: array<array-key, mixed>, sections: array<array-key, mixed>}
     */
    private function content(): array
    {
        return [
            'description' => (string) $this->input('description', ''),
            'mode' => (string) $this->input('mode'),
            'build' => is_array($this->input('build')) ? $this->input('build') : [],
            'tabs' => is_array($this->input('tabs')) ? $this->input('tabs') : [],
            'sections' => is_array($this->input('sections')) ? $this->input('sections') : [],
        ];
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

            // The import the plan was made from, by the id the import answered with.
            'importId' => ['nullable', 'string', 'max:64'],

            // The version of the plan's shape; without one it is from a tab opened before version 9.
            'schemaVersion' => ['nullable', 'integer', 'between:'.PlanSchema::FIRST_DRAFT_VERSION.','.PlanSchema::CURRENT_VERSION],

            ...self::contentRules(),

            'tabs' => ['required', 'array', 'max:'.self::maxTabs()],
            'tabs.*.id' => ['required', 'string', 'max:60'],
            'tabs.*.label' => ['required', 'string', 'max:'.PlanTabs::MAX_LABEL_LENGTH],
            'tabs.*.kind' => ['required', 'string', 'in:base,custom'],
        ];
    }

    /** Most tabs a plan has. */
    private static function maxTabs(): int
    {
        return count(PlanSchema::BASE_TABS) + PlanSchema::MAX_CUSTOM_TABS;
    }

    /**
     * The sections with what Path of Building's Config tab has as it was sent: its own texts may
     * be empty or end with a space, which the middleware for typed input takes away.
     *
     * @param  array<array-key, mixed>  $sections
     * @param  mixed  $sent  the sections of the request's own body
     * @return array<array-key, mixed>
     */
    public static function withConfigAsSent(array $sections, mixed $sent): array
    {
        foreach ($sections as $key => $section) {
            if (is_array($section) && isset($sent[$key]['config'])) {
                $sections[$key]['config'] = $sent[$key]['config'];
            }
        }

        return $sections;
    }

    /**
     * The field rules of what a plan holds, its build and sections: those of a draft too, which
     * has to keep to them before anything reads it.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function contentRules(): array
    {
        return [
            // Build-level class + ascendancy (one per plan) for the visual tree.
            'build' => ['nullable', 'array'],
            'build.className' => ['nullable', 'string', 'max:50'],
            'build.ascendId' => ['nullable', 'string', 'max:50'],

            'build.spectres' => ['nullable', 'array', 'max:'.GemMinion::MAX_MONSTERS],
            'build.spectres.*' => ['string', 'max:'.GemMinion::MAX_ID_LENGTH],
            'build.beastCompanions' => ['nullable', 'array', 'max:'.GemMinion::MAX_MONSTERS],
            'build.beastCompanions.*' => ['string', 'max:'.GemMinion::MAX_ID_LENGTH],

            // Per-phase visual gem groups and character level (only the gems group carries them).
            'sections.*.gems.characterLevel' => ['nullable', 'integer', 'min:1', 'max:'.PlanSchema::MAX_CHARACTER_LEVEL],
            'sections.*.gems.attributes' => ['nullable', 'array:'.implode(',', array_keys(CharacterAttributes::POB_STATS))],
            'sections.*.gems.attributes.*' => ['integer', 'min:0', 'max:'.CharacterAttributes::MAX],
            'sections.*.gems.groups' => ['nullable', 'array', 'max:24'],
            'sections.*.gems.groups.*.id' => ['nullable', 'string', 'max:60'],
            'sections.*.gems.groups.*.gems' => ['nullable', 'array', 'max:12'],
            'sections.*.gems.groups.*.gems.*.type' => ['required', 'string', 'in:gem'],
            'sections.*.gems.groups.*.gems.*.id' => ['required', 'string', 'max:'.PlanItemSchema::MAX_ID_LENGTH],
            // Each only where the author gave it; how far it goes is validateGems()'.
            'sections.*.gems.groups.*.gems.*.level' => ['nullable', 'integer', 'min:1'],
            'sections.*.gems.groups.*.gems.*.quality' => ['nullable', 'integer', 'min:0'],
            'sections.*.gems.groups.*.gems.*.corrupted' => ['nullable', 'boolean'],
            'sections.*.gems.groups.*.gems.*.levelFromCorruption' => ['nullable', 'integer', 'in:-1,0,1'],
            'sections.*.gems.groups.*.gems.*.minion' => ['nullable', 'array'],
            'sections.*.gems.groups.*.gems.*.minion.id' => ['nullable', 'string', 'max:'.GemMinion::MAX_ID_LENGTH],
            'sections.*.gems.groups.*.gems.*.minion.skill' => ['nullable', 'integer', 'min:1'],
            'sections.*.gems.groups.*.gems.*.minion.calcsId' => ['nullable', 'string', 'max:'.GemMinion::MAX_ID_LENGTH],
            'sections.*.gems.groups.*.gems.*.minion.calcsSkill' => ['nullable', 'integer', 'min:1'],
            'sections.*.gems.groups.*.gems.*.parts' => ['nullable', 'array', 'max:20'],
            'sections.*.gems.groups.*.gems.*.parts.*' => ['integer', 'min:1'],
            'sections.*.gems.groups.*.gems.*.calcsParts' => ['nullable', 'array', 'max:20'],
            'sections.*.gems.groups.*.gems.*.calcsParts.*' => ['integer', 'min:1'],
            'sections.*.gems.groups.*.weaponSets' => ['nullable', 'array', 'max:'.count(TreeAllocation::WEAPON_SETS)],
            'sections.*.gems.groups.*.weaponSets.*' => ['integer', 'in:'.implode(',', TreeAllocation::WEAPON_SETS)],
            'sections.*.gems.groups.*.main' => ['nullable', 'boolean'],
            'sections.*.gems.groups.*.mainSkill' => ['nullable', 'integer', 'min:1', 'max:'.GemGroupSchema::MAX_MAIN_SKILL],
            'sections.*.gems.groups.*.calcsMainSkill' => ['nullable', 'integer', 'min:1', 'max:'.GemGroupSchema::MAX_MAIN_SKILL],
            'sections.*.gems.groups.*.source' => ['nullable', 'array'],
            'sections.*.gems.groups.*.source.type' => ['nullable', 'string', 'in:'.implode(',', SkillSource::TYPES)],
            'sections.*.gems.groups.*.source.slot' => ['nullable', 'string', 'in:'.implode(',', PlanSchema::EQUIPMENT_SLOTS)],
            'sections.*.gems.groups.*.source.node' => ['nullable', 'integer', 'min:1'],

            // What Path of Building's Config tab has, kept for the export (PlanConfig holds it to its shape).
            'sections.*.config' => ['nullable', 'array:inputs,placeholders,modifiers'],

            // Per-phase equipment slots: each is a full item (only the items group).
            'sections.*.items.slots' => ['nullable', 'array', 'max:'.count(PlanSchema::EQUIPMENT_SLOTS)],
            'sections.*.items.bodyRunes' => ['nullable', 'array', 'max:'.count(BodyRunes::POB_SLOTS)],
            'sections.*.items.bodyRunes.*.type' => ['nullable', 'string', 'in:rune'],
            'sections.*.items.bodyRunes.*.id' => ['nullable', 'string', 'max:'.PlanItemSchema::MAX_ID_LENGTH],
            'sections.*.items.weaponSet' => ['nullable', 'integer', 'in:'.implode(',', TreeAllocation::WEAPON_SETS)],
            'sections.*.items.offSlots' => ['nullable', 'array', 'max:20'],
            'sections.*.items.offSlots.*' => ['string', 'in:'.implode(',', PlanSchema::EQUIPMENT_SLOTS)],
            ...PlanItemRules::shape('sections.*.items.slots.*'),

            // Per-phase passive-tree allocation (only the tree group carries one).
            'sections.*.tree.attributeOptions' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.attributeOptions.*' => ['string', 'max:60'],
            'sections.*.tree.allocation' => ['nullable', 'array'],
            'sections.*.tree.allocation.allocated' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.allocated.*' => ['integer'],
            'sections.*.tree.notablePriority' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.notablePriority.*' => ['integer'],
            'sections.*.tree.questRewards' => ['nullable', 'array', 'max:'.TreeSnapshot::MAX_QUEST_REWARDS],
            'sections.*.tree.questRewards.*' => ['integer'],
            'sections.*.tree.allocation.treeVersion' => ['nullable', 'string', 'max:20'],
            'sections.*.tree.allocation.attributeChoices' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.weaponSets' => ['nullable', 'array', 'max:600'],
            'sections.*.tree.allocation.variantChoices' => ['nullable', 'array', 'max:600'],
            ...TreeJewelRules::shape('sections.*.tree.allocation.jewels'),

            // One set per tab, and as many again of tabs since removed.
            'sections' => ['nullable', 'array', 'max:'.(2 * self::maxTabs())],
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

                $this->upgradePlan();

                $error = PlanSchema::tabsError($this->input('tabs'));

                if ($error !== null) {
                    $validation->errors()->add('tabs', $error);
                }

                $this->validateItems($validation);
                $this->validateTreeJewels($validation);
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

    /** Hold the jewels of every phase's tree to {@see TreeJewelRules}. */
    private function validateTreeJewels(Validator $validation): void
    {
        $sections = $this->input('sections');
        $rules = app(TreeJewelRules::class);

        foreach (is_array($sections) ? $sections : [] as $sectionKey => $section) {
            $allocation = is_array($section['tree']['allocation'] ?? null) ? $section['tree']['allocation'] : [];
            $allocated = TreeAllocation::fromArray(['allocated' => $allocation['allocated'] ?? []])->allocated;

            foreach ($rules->errors($allocation['jewels'] ?? null, $allocated) as $socket => $messages) {
                foreach ($messages as $message) {
                    $validation->errors()->add("sections.{$sectionKey}.tree.allocation.jewels.{$socket}", $message);
                }
            }
        }
    }

    /**
     * Hold every equipped item to {@see PlanItemRules}, a phase's priority numbers to one
     * item each and its off hands to what their main hands let in.
     */
    private function validateItems(Validator $validation): void
    {
        $sections = $this->input('sections');

        if (! is_array($sections)) {
            return;
        }

        $icons = app(IconResolver::class);
        $itemRules = app(PlanItemRules::class);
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

                $messages = $itemRules->errors((string) $slot, $item);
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
                $main = $itemRules->handKind($slots[$weapon] ?? null);

                // A main hand whose base is not known (a unique not synced yet) decides nothing.
                if ($main === null && self::hasBase($slots[$weapon] ?? null)) {
                    continue;
                }

                $problem = OffHandRule::problem(
                    $main,
                    $itemRules->handKind($slots[$offhand] ?? null),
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
     * The stats the mods of a phase's uniques roll.
     *
     * @param  array<array-key, mixed>  $slots
     * @return list<string>
     */
    private static function uniqueModStats(array $slots, IconResolver $icons): array
    {
        $stats = [];

        foreach ($slots as $item) {
            $definition = is_array($item) ? $icons->itemDefinition($item) : null;

            if ($definition === null) {
                continue;
            }

            // Its definition's at its options picked: the editor stores only the mods whose
            // values the author set.
            $picks = UniquePicks::valid(is_array($item['picks'] ?? null) ? $item['picks'] : [], $definition);
            $absent = is_array($item['absentLines'] ?? null) ? array_values(array_filter($item['absentLines'], is_string(...))) : [];
            $lines = [...UniqueCatalog::activeLines($definition, 'implicits', $picks, $absent), ...UniqueCatalog::activeLines($definition, 'explicits', $picks, $absent)];
            $records = array_intersect_key($icons->uniqueModRecords($definition), array_flip(array_filter(array_column($lines, 'id'), is_string(...))));

            foreach ($records as $record) {
                $stats = [...$stats, ...array_column($record['rolls'] ?? [], 'stat')];
            }
        }

        return $stats;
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
        return self::clampDefenceProps(PlanSchema::canonicalize($this->content()), app(IconResolver::class));
    }

    /**
     * Clamp every item's armour/evasion/energy shield/block to 0 for a defence type its
     * resolved base (or, for a unique, its own synced base type - see
     * {@see IconResolver::itemBase}) doesn't actually have. This is a silent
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
            'unique' => $icons->itemArmour($icons->itemBase($item)),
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

    public function importId(): ?string
    {
        return $this->input('importId');
    }
}
