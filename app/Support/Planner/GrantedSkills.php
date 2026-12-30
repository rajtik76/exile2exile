<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\IconResolver;
use App\Tree\ClassCatalog;
use App\Tree\TreeAllocation;

/**
 * The skills the passives and items of a phase grant, each with its source.
 *
 * @phpstan-import-type Source from SkillSource
 */
final readonly class GrantedSkills
{
    private GrantedSkillLines $lines;

    public function __construct(private IconResolver $icons, private ClassCatalog $classes)
    {
        $this->lines = new GrantedSkillLines($icons);
    }

    /**
     * @param  array{className?: ?string, ascendId?: ?string, ...}  $build
     * @param  array<string, mixed>  $section  a phase of a plan
     * @return list<array{gem: string, source: Source}>
     */
    public function of(array $build, array $section): array
    {
        $granted = [];
        $allocation = TreeAllocation::fromArray($section['tree']['allocation'] ?? []);
        $ascendancy = $this->classes->ascendancy($build['className'] ?? null, $build['ascendId'] ?? null)['id'] ?? null;

        foreach ($this->icons->ascendancySkills($ascendancy, $allocation->allocated, $allocation->variantChoices) as $node => $gem) {
            $granted[] = ['gem' => $gem, 'source' => ['type' => 'tree', 'node' => $node]];
        }

        foreach ($section['items']['slots'] ?? [] as $slot => $item) {
            foreach (is_array($item) ? $this->ofItem($item) : [] as $gem) {
                $granted[] = ['gem' => $gem, 'source' => ['type' => 'item', 'slot' => $slot]];
            }
        }

        return $granted;
    }

    /**
     * The sources that are certain: of each skill that is no gem a player cuts and that one
     * thing in the phase grants, by its gem.
     *
     * @param  array{className?: ?string, ascendId?: ?string, ...}  $build
     * @param  array<string, mixed>  $section
     * @return array<string, Source>
     */
    public function certain(array $build, array $section): array
    {
        $granted = $this->of($build, $section);
        $times = array_count_values(array_column($granted, 'gem'));

        return array_filter(
            array_column($granted, 'source', 'gem'),
            fn (string $gem): bool => $times[$gem] === 1 && $this->icons->isOnlyGranted($gem),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * The groups with the source of each skill that has none and whose is certain, and the
     * weapon set of a weapon's. Of two copies of a skill, which one is the granted is not known.
     *
     * @param  array<array-key, mixed>  $groups
     * @param  array{className?: ?string, ascendId?: ?string, ...}  $build
     * @param  array<string, mixed>  $section
     * @param  list<string>  $types  the kinds of source to give
     * @return array<array-key, mixed>
     */
    public function withCertain(array $groups, array $build, array $section, array $types = SkillSource::TYPES): array
    {
        $sources = array_filter($this->certain($build, $section), static fn (array $source): bool => in_array($source['type'], $types, true));
        $skills = array_map(static fn (mixed $group): ?string => $group['gems'][0]['id'] ?? null, $groups);

        foreach ($skills as $index => $skill) {
            $source = $sources[$skill ?? ''] ?? null;

            if ($source !== null && ! isset($groups[$index]['source']) && count(array_keys($skills, $skill, true)) === 1) {
                $set = SkillSource::weaponSet($source);
                $groups[$index] = [...($set === null ? [] : ['weaponSets' => [$set]]), ...$groups[$index], 'source' => $source];
            }
        }

        return $groups;
    }

    /**
     * The gems of the skills an item grants: by its base, by the mods of its unique, and
     * those its lines name.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function ofItem(array $item): array
    {
        $id = $item['base']['id'] ?? null;

        if ($id === null) {
            return [];
        }

        $row = $item['baseVariant'] ?? null;
        $definition = $this->icons->itemDefinition($item);
        $isBase = $item['base']['type'] === 'base';
        $skills = match (true) {
            ! $isBase => $this->icons->grantedSkills($this->icons->uniqueBaseType($id) ?? '', null),
            // Of a base that grants one of several, the item says which.
            $this->icons->skillChoices($id, $row) !== [] => [],
            default => $this->icons->grantedSkills($id, $row),
        };

        foreach ($definition === null ? [] : $this->icons->uniqueModRecords($definition) as $record) {
            $skills = [...$skills, ...($record['grantedSkills'] ?? [])];
        }

        $lines = $definition === null ? [] : [...$definition['implicits'] ?? [], ...$definition['explicits'] ?? []];

        return array_values(array_unique(array_filter([
            $item['grantedSkill'] ?? null,
            ...array_keys($item['grantedLevels'] ?? []),
            ...array_column($skills, 'gem'),
            ...array_column($lines, 'skill'),
            ...array_keys($this->lines->levels(array_column($item['stats'] ?? [], 'text'))),
        ], is_string(...))));
    }
}
