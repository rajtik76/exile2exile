<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\Data\Gem;
use App\Pob\Data\GemGroup;
use App\Pob\IconResolver;

/**
 * Turns the skill groups of a Path of Building export into the planner's gem groups.
 *
 * @phpstan-import-type PlannedGroup from GemGroupSchema
 */
final readonly class PobGemMapper
{
    public function __construct(private IconResolver $icons) {}

    /**
     * Each group's gems in source order (the active skill first, then its supports), keeping
     * only gems whose id resolves to a known GGPK gem. `dropped` says what of them the plan
     * could not take.
     *
     * @param  list<GemGroup>  $skillGroups
     * @return array{groups: list<PlannedGroup>, dropped: list<string>}
     */
    public function map(array $skillGroups): array
    {
        $groups = [];
        $dropped = [];

        foreach ($skillGroups as $index => $group) {
            $gems = [];
            $isSourceKept = $isMainKept = true;

            foreach ($group->gems as $position => $gem) {
                if ($gem->gemId === null || $this->icons->resolveReference('gem', $gem->gemId) === null) {
                    $dropped[] = ($gem->name ?: $gem->gemId).': no gem of this name';
                    // What granted it does not grant the gem after it, and the main skill is a place among the active ones.
                    $isSourceKept = $isSourceKept && $position > 0;
                    $isMainKept = $isMainKept && $gem->isSupport;

                    continue;
                }

                ['values' => $values, 'problems' => $problems] = $this->values($gem, $gem->gemId);
                $gems[] = ['type' => 'gem', 'id' => $gem->gemId, ...$values, ...array_filter(['minion' => $gem->minion, 'parts' => $gem->parts, 'calcsParts' => $gem->calcsParts])];

                if ($gem->hasMinionItemSet) {
                    $dropped[] = "{$gem->name}: the item set of its minion";
                }

                foreach ($problems as $problem) {
                    $dropped[] = "{$gem->name}: {$problem}";
                }
            }

            if ($gems === []) {
                continue;
            }

            $source = $isSourceKept ? SkillSource::fromPob($group->source, $group->slot) : null;

            if ($isSourceKept && $source === null && $group->source !== null) {
                $dropped[] = "{$group->gems[0]->name}: what grants it, ".($group->slot ?? $group->source);
            }

            $groups[] = [
                'id' => 'g-'.($index + 1),
                'gems' => $gems,
                'weaponSets' => $group->weaponSets,
                ...($group->isMain ? ['main' => true] : []),
                ...($isMainKept ? GemGroupSchema::mainSkills(['mainSkill' => $group->mainSkill, 'calcsMainSkill' => $group->calcsMainSkill]) : []),
                ...($source === null ? [] : ['source' => $source]),
            ];
        }

        return ['groups' => new GrantedSkillPairs($this->icons)->join($groups), 'dropped' => $dropped];
    }

    /**
     * The gem's level, quality and corruption, which older exports leave unsaid
     * ({@see GemValues::withImpliedCorruption}). A value past what the gem can have is a
     * problem, not kept: the plan could not be saved with it. A support is always level 1
     * without quality, so it has none to keep.
     *
     * @return array{values: array{level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}, problems: array<string, string>}
     */
    private function values(Gem $gem, string $gemId): array
    {
        $values = GemValues::withImpliedCorruption(
            GemValues::canonical([
                'level' => $gem->level,
                'quality' => $gem->quality,
                'corrupted' => $gem->corrupted,
                'levelFromCorruption' => $gem->levelFromCorruption,
            ]),
            $this->icons->gemLimits($gemId),
            $this->icons->gemLimits($gemId, true),
        );
        $problems = GemValues::problems($values, $this->icons->gemLimits($gemId, isset($values['corrupted'])));

        return [
            'values' => $gem->isSupport ? [] : GemValues::canonical(array_diff_key($values, $problems)),
            'problems' => $problems,
        ];
    }
}
