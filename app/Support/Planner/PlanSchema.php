<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Models\BuildPlan;
use App\Support\Planner\Upgrades\PlanUpgrades;
use App\Support\Planner\Upgrades\UpgradeV4ToV5;
use App\Tree\TreeAllocation;
use App\Tree\TreeSnapshot;

/**
 * The single source of truth for a build plan's stored JSON shape.
 *
 * A plan's whole guide lives in one JSON blob ({@see BuildPlan::$data}).
 * This class owns that shape: the empty-plan template and the canonicaliser that repairs
 * and normalises any blob before it is stored or rendered. The phase-tab rules live in
 * {@see PlanTabs} and the equipped-item shape in {@see PlanItemSchema}; their public
 * constants are re-exported here so callers keep one schema entry point.
 *
 * Versioning is deliberate: production rows are written under {@see CURRENT_VERSION},
 * and when the shape changes we bump the constant and add a {@see PlanUpgrades} step so
 * an older row is migrated on read (and can be rewritten by a data migration). Never
 * change the meaning of an existing version in place - add a new one.
 */
final class PlanSchema
{
    /**
     * Current JSON schema version. Bump this (and add a step to {@see PlanUpgrades}) on any
     * change to the stored shape.
     */
    public const int CURRENT_VERSION = 9;

    /** The version of a browser's draft written before drafts said theirs. */
    public const int FIRST_DRAFT_VERSION = 7;

    /** The version of a plan sent without one: tabs opened before version 9 say only an older one. */
    public const int UNSAID_VERSION = 8;

    /** The version from which a unique's mods are stored by its definition (see {@see UpgradeV4ToV5}). */
    public const int UNIQUE_DEFINITIONS_VERSION = 5;

    /** The character level cap. */
    public const int MAX_CHARACTER_LEVEL = 100;

    /**
     * The fixed base phases, in their immutable display order (see {@see PlanTabs}).
     *
     * @var list<array{id: string, label: string}>
     */
    public const array BASE_TABS = PlanTabs::BASE_TABS;

    public const int MAX_CUSTOM_TABS = PlanTabs::MAX_CUSTOM_TABS;

    /**
     * The three content groups every phase holds.
     *
     * @var list<string>
     */
    public const array SECTION_KEYS = ['items', 'gems', 'tree'];

    /**
     * The reserved section key used when tabs are switched off (mode "single"): the
     * whole plan then has one set of sections under this id instead of one per tab.
     */
    public const string SINGLE_KEY = 'single';

    /**
     * @var list<string>
     */
    public const array MODES = ['phases', 'single'];

    /**
     * @var list<string>
     */
    public const array GEM_KINDS = ['active', 'support'];

    /**
     * @var list<string>
     */
    public const array ATTRIBUTES = TreeAllocation::ATTRIBUTES;

    /**
     * The equipped-item shape's limits, re-exported from {@see PlanItemSchema}.
     *
     * @var list<string>
     */
    public const array ITEM_RARITIES = PlanItemSchema::ITEM_RARITIES;

    public const int MAX_ITEM_NAME_LENGTH = PlanItemSchema::MAX_ITEM_NAME_LENGTH;

    /** @var list<string> */
    public const array ITEM_PROP_KEYS = PlanItemSchema::ITEM_PROP_KEYS;

    /** @var list<string> */
    public const array ITEM_DEFENCE_KEYS = PlanItemSchema::ITEM_DEFENCE_KEYS;

    public const int MAX_ITEM_QUALITY = PlanItemSchema::MAX_ITEM_QUALITY;

    public const int MAX_ITEM_LEVEL = PlanItemSchema::MAX_ITEM_LEVEL;

    /** @var list<string> */
    public const array EQUIPMENT_SLOTS = PlanItemSchema::EQUIPMENT_SLOTS;

    public const int MAX_PRIORITY = PlanItemSchema::MAX_PRIORITY;

    /** Upper bound on allocated passive nodes stored per phase tree. */
    private const int MAX_ALLOCATED = TreeAllocation::MAX_NODES;

    private const int MAX_ENTRIES_PER_SECTION = 200;

    /**
     * A blank plan: no description, phase mode, only the first phase ("Act I") and an
     * empty set of sections (plus the single-mode set, so toggling loses nothing).
     *
     * @return array<string, mixed>
     */
    public static function blank(): array
    {
        return self::canonicalize([
            'description' => '',
            'mode' => 'phases',
            'tabs' => self::initialTabs(),
            'sections' => [],
        ]);
    }

    /**
     * The six base tabs, each stamped with kind "base".
     *
     * @return list<array{id: string, label: string, kind: string}>
     */
    public static function baseTabs(): array
    {
        return PlanTabs::base();
    }

    /**
     * The tabs a brand-new plan opens with: only the first phase ("Act I").
     *
     * @return list<array{id: string, label: string, kind: string}>
     */
    public static function initialTabs(): array
    {
        return PlanTabs::initial();
    }

    /**
     * @return list<string>
     */
    public static function baseTabIds(): array
    {
        return PlanTabs::baseIds();
    }

    /**
     * Validate a submitted tabs list (see {@see PlanTabs::error}). Returns the first
     * violation message, or null.
     */
    public static function tabsError(mixed $tabs): ?string
    {
        return PlanTabs::error($tabs);
    }

    /**
     * Shape-level validation messages for one authored equipment item, empty when it
     * is legal (see {@see PlanItemSchema::itemErrors}).
     *
     * @param  array<string, mixed>  $item
     * @param  array{socketCap: int, rarities: list<string>|null, cells: int}|null  $limits
     * @return list<string>
     */
    public static function itemErrors(string $slot, array $item, ?array $limits): array
    {
        return PlanItemSchema::itemErrors($slot, $item, $limits);
    }

    /**
     * Bring a stored blob up to {@see CURRENT_VERSION}, then canonicalise it. Older
     * rows are stepped forward one version at a time ({@see PlanUpgrades}); the result is
     * always a clean, fully-populated current-shape plan safe to render.
     *
     * @param  array<string, mixed>  $data
     * @param  ?GrantedSkills  $granted  what the plan's own game era grants; null for the live one
     * @return array<string, mixed>
     */
    public static function normalize(array $data, int $fromVersion, ?GrantedSkills $granted = null): array
    {
        return self::canonicalize(PlanUpgrades::apply($data, $fromVersion, $granted));
    }

    /**
     * Repair any plan blob into the canonical current shape: reduce the tabs list to
     * well-formed entries in their submitted order (see {@see PlanTabs::canonical}),
     * guarantee a section set for every tab (and for single mode), drop orphaned
     * sections, and normalise every entry with its priority recomputed from list
     * order.
     *
     * @param  array<string, mixed>  $data
     * @return array{description: string, mode: string, build: array{className: ?string, ascendId: ?string, spectres?: list<string>, beastCompanions?: list<string>}, tabs: list<array{id: string, label: string, kind: string}>, sections: array<string, array<string, mixed>>}
     */
    public static function canonicalize(array $data): array
    {
        $mode = in_array($data['mode'] ?? null, self::MODES, true) ? (string) $data['mode'] : 'phases';
        $tabs = PlanTabs::canonical(is_array($data['tabs'] ?? null) ? $data['tabs'] : []);
        $rawSections = is_array($data['sections'] ?? null) ? $data['sections'] : [];

        // A section set for every tab plus the reserved single-mode key; anything
        // else (e.g. a removed custom tab's leftovers) is dropped.
        $keepKeys = [...array_column($tabs, 'id'), self::SINGLE_KEY];
        $sections = [];

        foreach ($keepKeys as $key) {
            $section = is_array($rawSections[$key] ?? null) ? $rawSections[$key] : [];
            $sections[$key] = self::canonicalSection($section) + array_filter(['config' => PlanConfig::canonical($section['config'] ?? null)]);
        }

        return [
            'description' => is_string($data['description'] ?? null) ? $data['description'] : '',
            'mode' => $mode,
            'build' => self::canonicalBuild(is_array($data['build'] ?? null) ? $data['build'] : []),
            'tabs' => $tabs,
            'sections' => $sections,
        ];
    }

    /**
     * The build-level class + ascendancy (one per plan), or nulls when unset, and the
     * monsters picked as spectres and tamed beasts, where there are any.
     *
     * @param  array<int|string, mixed>  $build
     * @return array{className: ?string, ascendId: ?string, spectres?: list<string>, beastCompanions?: list<string>}
     */
    private static function canonicalBuild(array $build): array
    {
        return [
            'className' => is_string($build['className'] ?? null) && $build['className'] !== '' ? $build['className'] : null,
            'ascendId' => is_string($build['ascendId'] ?? null) && $build['ascendId'] !== '' ? $build['ascendId'] : null,
            ...array_filter([
                'spectres' => GemMinion::canonicalMonsters($build['spectres'] ?? null),
                'beastCompanions' => GemMinion::canonicalMonsters($build['beastCompanions'] ?? null),
            ]),
        ];
    }

    /**
     * A phase's passive-tree allocation: the same shape every tree surface uses,
     * repaired by {@see TreeAllocation::fromArray()} (integer node ids, whitelisted
     * attribute choices, weapon sets and variant picks, unknown extras dropped).
     *
     * @param  array<int|string, mixed>  $allocation
     * @return array{allocated: list<int>, attributeChoices: array<int, string>, weaponSets: array<int, int>, jewels: array<int|string, mixed>, treeVersion: ?string, variantChoices: array<int, int>}
     */
    private static function canonicalAllocation(array $allocation): array
    {
        return TreeAllocation::fromArray($allocation)->toArray();
    }

    /**
     * The passive-tree priority: notable/keystone ids in the author's take order.
     * Coerced to a unique integer list and capped. The client reconciles it against the
     * live allocation on render, so a stale id here is harmless (dropped on display).
     *
     * @param  array<mixed>  $priority
     * @return list<int>
     */
    private static function canonicalNotablePriority(array $priority): array
    {
        return array_slice(self::uniqueIds($priority), 0, self::MAX_ALLOCATED);
    }

    /**
     * @return list<int>
     */
    private static function uniqueIds(mixed $ids): array
    {
        return array_values(array_unique(array_map(intval(...), is_array($ids) ? $ids : [])));
    }

    /**
     * Normalise one phase's three groups.
     *
     * @param  array<int|string, mixed>  $section
     * @return array<string, array<string, mixed>>
     */
    private static function canonicalSection(array $section): array
    {
        $result = [];

        foreach (self::SECTION_KEYS as $key) {
            $group = is_array($section[$key] ?? null) ? $section[$key] : [];
            $entries = is_array($group['entries'] ?? null) ? array_values($group['entries']) : [];

            $result[$key] = [
                'notes' => is_string($group['notes'] ?? null) ? $group['notes'] : '',
                'entries' => self::canonicalEntries($entries, $key),
            ];

            // Only the tree group carries a visual passive-tree allocation and the
            // notable priority the author built from it, and the passives quests granted.
            if ($key === 'tree') {
                $result[$key]['allocation'] = self::canonicalAllocation(
                    is_array($group['allocation'] ?? null) ? $group['allocation'] : [],
                );
                $result[$key]['notablePriority'] = self::canonicalNotablePriority(
                    is_array($group['notablePriority'] ?? null) ? $group['notablePriority'] : [],
                );
                $result[$key]['questRewards'] = TreeSnapshot::canonicalQuestRewards($group['questRewards'] ?? null);
                $result[$key] += array_filter(['attributeOptions' => AttributeOptions::canonical($group['attributeOptions'] ?? null)]);
            }

            // Only the items group carries the equipment paper-doll's slots, which of its
            // flasks and charms are off, and the weapon set in hand where not the first.
            if ($key === 'items') {
                $result[$key]['slots'] = PlanItemSchema::canonicalSlots(
                    is_array($group['slots'] ?? null) ? $group['slots'] : [],
                );
                $result[$key] += array_filter([
                    'offSlots' => self::canonicalOffSlots($group['offSlots'] ?? null),
                    'bodyRunes' => BodyRunes::canonical($group['bodyRunes'] ?? null),
                    'weaponSet' => in_array($set = (int) (is_numeric($group['weaponSet'] ?? null) ? $group['weaponSet'] : 1), [2, 3], true) ? $set : null,
                ]);
            }

            // Only the gems group carries the visual gem groups (skill + supports) and the
            // character level that sets how many sockets an ascendancy's skill has, and the
            // attributes that set how many supports it may have.
            if ($key === 'gems') {
                $result[$key]['groups'] = GemGroupSchema::canonical(
                    is_array($group['groups'] ?? null) ? $group['groups'] : [],
                );
                $result[$key]['characterLevel'] = self::canonicalCharacterLevel($group['characterLevel'] ?? null);
                $result[$key] += array_filter(['attributes' => CharacterAttributes::canonical($group['attributes'] ?? null)]);
            }
        }

        return $result;
    }

    /**
     * The slots whose flask or charm Path of Building has off, and so counts no effect of.
     *
     * @return list<string>
     */
    private static function canonicalOffSlots(mixed $slots): array
    {
        return array_values(array_intersect(
            array_filter(self::EQUIPMENT_SLOTS, static fn (string $slot): bool => preg_match('/^(flask|charm)\d$/', $slot) === 1),
            is_array($slots) ? array_filter($slots, is_string(...)) : [],
        ));
    }

    /**
     * The character's level in the phase, 1..{@see MAX_CHARACTER_LEVEL}; null when the
     * author gave none (an import without one says 0).
     */
    private static function canonicalCharacterLevel(mixed $level): ?int
    {
        if (! is_numeric($level) || (int) $level < 1) {
            return null;
        }

        return min(self::MAX_CHARACTER_LEVEL, (int) $level);
    }

    /**
     * Coerce a group's entries and recompute their priority from list order (1..n):
     * the array order the author arranged is the priority.
     *
     * @param  list<mixed>  $entries
     * @return list<array<string, mixed>>
     */
    private static function canonicalEntries(array $entries, string $sectionKey): array
    {
        $result = [];

        foreach (array_slice($entries, 0, self::MAX_ENTRIES_PER_SECTION) as $index => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = $entry['id'] ?? null;
            $clean = [
                'id' => is_string($id) && $id !== '' ? $id : 'e-'.($index + 1),
                'name' => is_string($entry['name'] ?? null) ? $entry['name'] : '',
                'note' => is_string($entry['note'] ?? null) ? $entry['note'] : '',
                'priority' => count($result) + 1,
            ];

            if ($sectionKey === 'gems') {
                $clean['kind'] = in_array($entry['kind'] ?? null, self::GEM_KINDS, true) ? (string) $entry['kind'] : 'active';
            }

            $result[] = $clean;
        }

        return $result;
    }
}
