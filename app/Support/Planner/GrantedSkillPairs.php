<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\IconResolver;
use App\Tree\TreeAllocation;

/**
 * Joins the two gem groups an export may have of one granted skill: the character's own,
 * with its supports and no source, and the one Path of Building made for the item or passive.
 * It joins most itself on loading (CalcSetup.lua), but not a skill it knows from items alone
 * where a passive grants it (a Blood Mage's Exsanguinate), nor did its older versions.
 *
 * @phpstan-import-type PlannedGroup from GemGroupSchema
 * @phpstan-import-type Source from SkillSource
 */
final readonly class GrantedSkillPairs
{
    public function __construct(private IconResolver $icons) {}

    /**
     * Each granted group takes the first of its skill without a source, one of its own level
     * before any other, and once all have one, whatever more there is: the skill is granted
     * once, and an export of the plan joined has to be read as the same plan. A skill players cut as a gem too is never joined: both may be meant.
     * Nor are two groups whose supports do not fit in one, or a weapon's skill with one not
     * used with its weapon set.
     *
     * @param  list<PlannedGroup>  $groups
     * @return list<PlannedGroup>
     */
    public function join(array $groups): array
    {
        do {
            $before = count($groups);
            $groups = $this->joinOnce($groups);
        } while (count($groups) < $before);

        return $groups;
    }

    /**
     * @param  list<PlannedGroup>  $groups
     * @return list<PlannedGroup>
     */
    private function joinOnce(array $groups): array
    {
        $own = array_filter($groups, static fn (array $group): bool => ! isset($group['source']));

        foreach ($groups as $index => $granted) {
            if (! isset($granted['source']) || ! $this->icons->isOnlyGranted($granted['gems'][0]['id'])) {
                continue;
            }

            $match = self::match($granted, $granted['source'], $own);
            $joined = $match === null ? null : self::joined($granted, $granted['source'], $own[$match]);

            if ($joined === null || count($joined['gems']) > GemGroupSchema::MAX_GEMS) {
                continue;
            }

            $groups[$match] = $joined;
            unset($groups[$index], $own[$match]);
        }

        return array_values($groups);
    }

    /**
     * @param  PlannedGroup  $granted
     * @param  Source  $source
     * @param  array<int, PlannedGroup>  $own
     */
    private static function match(array $granted, array $source, array $own): ?int
    {
        $skill = $granted['gems'][0];
        $set = SkillSource::weaponSet($source);
        $same = array_filter($own, static fn (array $group): bool => $group['gems'][0]['id'] === $skill['id']
            && ($set === null || in_array($set, $group['weaponSets'] ?? TreeAllocation::WEAPON_SETS, true)));

        return array_find_key($same, static fn (array $group): bool => ($group['gems'][0]['level'] ?? null) === ($skill['level'] ?? null))
            ?? array_key_first($same);
    }

    /**
     * The character's group with the skill as granted, and the supports only the granted one
     * has after its own. A weapon's skill is used with the weapon's set.
     *
     * @param  PlannedGroup  $granted
     * @param  Source  $source
     * @param  PlannedGroup  $own
     * @return PlannedGroup
     */
    private static function joined(array $granted, array $source, array $own): array
    {
        $supports = array_slice($own['gems'], 1);
        $present = array_column($supports, 'id');
        $added = array_filter(array_slice($granted['gems'], 1), static fn (array $gem): bool => ! in_array($gem['id'], $present, true));
        // What the author picked of the skill.
        $picked = array_intersect_key($own['gems'][0], ['minion' => 1, 'parts' => 1, 'calcsParts' => 1]);

        // Path of Building shows the numbers of the main group's; of two that are not, the author's own pick goes first.
        $mainSkills = match (true) {
            isset($granted['main']) => GemGroupSchema::mainSkills($granted),
            isset($own['main']) => GemGroupSchema::mainSkills($own),
            default => [...GemGroupSchema::mainSkills($granted), ...GemGroupSchema::mainSkills($own)],
        };

        $group = [...$own, ...(SkillSource::weaponSet($source) === null ? [] : $granted)];
        unset($group['mainSkill'], $group['calcsMainSkill']);

        return [
            ...$group,
            ...$mainSkills,
            'id' => $own['id'],
            'source' => $source,
            ...(isset($own['main']) || isset($granted['main']) ? ['main' => true] : []),
            'gems' => [[...$granted['gems'][0], ...$picked], ...$supports, ...array_values($added)],
        ];
    }
}
