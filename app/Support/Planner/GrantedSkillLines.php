<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\IconResolver;

/**
 * Reads the "Grants Skill" lines of an item.
 */
final readonly class GrantedSkillLines
{
    public function __construct(private IconResolver $icons) {}

    /**
     * The gem of the skill an item has of the several its base grants one of, by its "Grants
     * Skill" line.
     *
     * @param  list<string>  $lines
     */
    public function chosen(string $base, ?string $row, array $lines): ?string
    {
        foreach ($this->icons->skillChoices($base, $row) as $skill) {
            if (array_any($lines, static fn (string $line): bool => preg_match('/^Grants Skill: (?:Level \S+ )?(.+?)(?: \(Max Level \d+\))?$/', $line, $match) === 1 && $match[1] === $skill['name'])) {
                return $skill['gem'];
            }
        }

        return null;
    }

    /**
     * The levels an item's "Grants Skill" lines give, by the gem of the skill.
     *
     * @param  list<string>  $lines
     * @return array<string, int>
     */
    public function levels(array $lines): array
    {
        $levels = [];

        foreach ($lines as $line) {
            // A character too low for it has the item's own level after the name.
            $gem = preg_match('/^Grants Skill: Level (\d+) (.+?)(?: \(Max Level (\d+)\))?$/', $line, $match) === 1 ? $this->icons->skillGemKey($match[2]) : null;

            if ($gem !== null) {
                $levels[$gem] = (int) ($match[3] ?? $match[1]);
            }
        }

        return $levels;
    }
}
