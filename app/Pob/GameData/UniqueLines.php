<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * A unique definition's lines as plain text: a mod's lines and the skills it grants, a
 * skill line's skill, or the line's own text.
 */
final class UniqueLines
{
    private const string RANGE = '/\((-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)\)/';

    /**
     * The lines of one kind at the options picked, each roll as its range unless the
     * unique's own values are given.
     *
     * @param  array<string, mixed>|null  $definition
     * @param  array<string, array<string, mixed>>  $mods  the mods the definition names, by id
     * @param  array<string, array<string, mixed>>  $gems  the gems its skill lines name, by key
     * @param  'implicits'|'explicits'  $kind
     * @param  array<string, string>  $picks
     * @param  array<string, list<int|float>>  $values  raw rolled values by mod id
     * @return list<string>
     */
    public static function text(?array $definition, array $mods, array $gems, string $kind, array $picks = [], array $values = []): array
    {
        if ($definition === null) {
            return [];
        }

        $lines = [];
        $grants = static fn (?array $skill): array => $skill !== null ? ['Grants Skill: '.($skill['skillName'] ?? $skill['name'])] : [];

        foreach (UniqueCatalog::activeLines($definition, $kind, $picks) as $line) {
            array_push($lines, ...match (true) {
                // A mod that writes its "Grants Skill" line itself (Conquerors' Unleash) shows it once.
                isset($line['id']) => array_values(array_unique([
                    ...self::rolled($mods[$line['id']] ?? [], $values[$line['id']] ?? []),
                    ...array_merge([], ...array_map($grants, $mods[$line['id']]['grantedSkills'] ?? [])),
                ])),
                isset($line['skill']) => $grants($gems[(string) $line['skill']] ?? null),
                default => [(string) ($line['text'] ?? '')],
            });
        }

        return array_map(strval(...), $lines);
    }

    /**
     * A mod's lines with each range replaced by the value rolled in it. A stored value is
     * the stat's raw one (life per minute), the line shows `displayMin`..`displayMax` (per
     * second). A range that is not its next roll's own stays as it is, never guessed at.
     *
     * @param  array<string, mixed>  $mod
     * @param  list<int|float>  $values
     * @return list<string>
     */
    private static function rolled(array $mod, array $values): array
    {
        $lines = array_values($mod['stats'] ?? []);
        $rolls = [];

        foreach (array_values($mod['rolls'] ?? []) as $index => $roll) {
            $low = $roll['displayMin'] ?? null;
            $high = $roll['displayMax'] ?? null;

            if (isset($values[$index]) && $low !== null && $high !== null && $roll['min'] !== $roll['max']) {
                $share = ($values[$index] - $roll['min']) / ($roll['max'] - $roll['min']);
                $rolls[] = ['low' => $low, 'high' => $high, 'value' => round($low + $share * ($high - $low), 2)];
            }
        }

        return array_map(static fn (string $line): string => (string) preg_replace_callback(
            self::RANGE,
            static function (array $range) use (&$rolls): string {
                foreach ($rolls as $index => $roll) {
                    if ((float) $range[1] === (float) $roll['low'] && (float) $range[2] === (float) $roll['high']) {
                        unset($rolls[$index]);

                        return (string) $roll['value'];
                    }
                }

                return $range[0];
            },
            $line,
        ), $lines);
    }
}
