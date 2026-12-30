<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Tree\TreeAllocation;

/**
 * The stored shape of a phase's gem groups: a skill and its supports, and what Path of
 * Building knows of the skill besides (the weapon sets it is used with, what grants it).
 *
 * @phpstan-import-type Source from SkillSource
 * @phpstan-import-type Minion from GemMinion
 *
 * @phpstan-type PlannedGem array{type: string, id: string, level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int, minion?: Minion, parts?: array<string, int>, calcsParts?: array<string, int>}
 * @phpstan-type PlannedGroup array{id: string, gems: list<PlannedGem>, weaponSets?: list<int>, source?: Source, main?: true, mainSkill?: int, calcsMainSkill?: int}
 */
final class GemGroupSchema
{
    /**
     * Most gem groups a phase holds. Beside its socketed skill gems a build has the
     * skills its items, tree and weapons grant, each a group of its own with real
     * supports (PoB exports them all), so the bound is generous rather than a game rule.
     */
    private const int MAX_GROUPS = 20;

    /** One active skill plus its 5 support gems - the in-game per-skill support cap. */
    public const int MAX_GEMS = 6;

    /** A gem may have several skills, so a group has more of them than gems. */
    public const int MAX_MAIN_SKILL = 50;

    /**
     * An ordered list of groups, each an ordered list of gem references (the first is the
     * active skill, the rest its supports). Malformed gems and empty groups are dropped.
     *
     * @param  array<int|string, mixed>  $groups
     * @return list<PlannedGroup>
     */
    public static function canonical(array $groups): array
    {
        $result = [];

        foreach (array_slice(array_values($groups), 0, self::MAX_GROUPS) as $index => $group) {
            if (! is_array($group)) {
                continue;
            }

            $gems = [];
            $rawGems = is_array($group['gems'] ?? null) ? $group['gems'] : [];

            foreach (array_slice(array_values($rawGems), 0, self::MAX_GEMS) as $gem) {
                if (is_array($gem) && ($gem['type'] ?? null) === 'gem' && is_string($gem['id'] ?? null) && $gem['id'] !== '') {
                    $gems[] = ['type' => 'gem', 'id' => $gem['id'], ...GemValues::canonical($gem), ...array_filter([
                        'minion' => GemMinion::canonical($gem['minion'] ?? null),
                        'parts' => GemParts::canonical($gem['parts'] ?? null),
                        'calcsParts' => GemParts::canonical($gem['calcsParts'] ?? null),
                    ])];
                }
            }

            if ($gems === []) {
                continue;
            }

            $id = $group['id'] ?? null;
            $result[] = [
                'id' => is_string($id) && $id !== '' ? $id : 'g-'.($index + 1),
                'gems' => $gems,
                ...array_filter([
                    'weaponSets' => self::canonicalWeaponSets($group['weaponSets'] ?? null),
                    'source' => SkillSource::canonical($group['source'] ?? null),
                ]),
                // The group Path of Building shows the numbers of.
                ...(($group['main'] ?? false) ? ['main' => true] : []),
                ...self::mainSkills($group),
            ];
        }

        return $result;
    }

    /**
     * Which of the group's active skills Path of Building shows the numbers of, and which in
     * its Calcs tab, counted from 1 (Spellslinger's Skyfall is its second); only one that is
     * not the first.
     *
     * @param  array<array-key, mixed>  $group
     * @return array{mainSkill?: int, calcsMainSkill?: int}
     */
    public static function mainSkills(array $group): array
    {
        $picked = [];

        foreach (['mainSkill', 'calcsMainSkill'] as $key) {
            if (is_numeric($group[$key] ?? null) && (int) $group[$key] > 1 && (int) $group[$key] <= self::MAX_MAIN_SKILL) {
                $picked[$key] = (int) $group[$key];
            }
        }

        return $picked;
    }

    /**
     * The weapon sets a skill is used with, none where it is with them all: not said and all
     * are one, as in Path of Building.
     *
     * @return list<int>
     */
    private static function canonicalWeaponSets(mixed $sets): array
    {
        $used = array_values(array_intersect(TreeAllocation::WEAPON_SETS, is_array($sets) ? array_filter($sets, is_numeric(...)) : []));

        return count($used) === count(TreeAllocation::WEAPON_SETS) ? [] : $used;
    }
}
