<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use Closure;

/**
 * A unique definition's lines as plain text: a mod's lines and the skills it grants, a
 * skill line's skill, or the line's own text.
 */
final class UniqueLines
{
    /**
     * The lines a definition gives a mod by the option that brings it (`shown`), null for one
     * it does not word or leaves a roll of to the item.
     *
     * @param  array<string, mixed>  $line
     * @return list<string>|null
     */
    public static function fixedWording(array $line): ?array
    {
        $shown = $line['shown'] ?? null;

        return $shown === null || preg_match('/\(-?[\d.]+-[\d.]+\)/', $shown) === 1 ? null : explode("\n", $shown);
    }

    /**
     * The lines of one kind at the options picked, each mod's with its rolls as ranges
     * unless `$modLines` words it another way.
     *
     * @param  array<string, mixed>|null  $definition
     * @param  array<string, array<string, mixed>>  $mods  the mods the definition names, by id
     * @param  array<string, array<string, mixed>>  $gems  the gems its skill lines name, by key
     * @param  'implicits'|'explicits'  $kind
     * @param  array<string, string>  $picks
     * @param  (Closure(array<string, mixed>, array<string, mixed>): list<string>)|null  $modLines  a mod's lines by the definition's line and the mod's entry
     * @param  list<string>  $absent  the lines the item does not have
     * @return list<string>
     */
    public static function text(?array $definition, array $mods, array $gems, string $kind, array $picks = [], ?Closure $modLines = null, array $absent = []): array
    {
        if ($definition === null) {
            return [];
        }

        $lines = [];
        $modLines ??= static fn (array $line, array $mod): array => isset($line['shown']) ? explode("\n", $line['shown']) : ($mod['stats'] ?? []);
        $grants = static fn (?array $skill): array => $skill !== null ? ['Grants Skill: '.($skill['skillName'] ?? $skill['name'])] : [];

        foreach (UniqueCatalog::activeLines($definition, $kind, $picks, $absent) as $line) {
            array_push($lines, ...match (true) {
                // A mod that writes its "Grants Skill" line itself (Conquerors' Unleash) shows it once.
                isset($line['id']) => array_values(array_unique([
                    ...$modLines($line, $mods[$line['id']] ?? []),
                    ...array_merge([], ...array_map($grants, $mods[$line['id']]['grantedSkills'] ?? [])),
                ])),
                isset($line['skill']) => $grants($gems[(string) $line['skill']] ?? null),
                default => [(string) ($line['text'] ?? '')],
            });
        }

        return array_map(strval(...), $lines);
    }
}
