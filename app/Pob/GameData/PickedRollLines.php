<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The lines of a unique whose option picks a roll of one mod (the conqueror of a timeless
 * jewel, the ring of Controlled Metamorphosis, From Nothing's keystone), as mods: Path of
 * Building has such lines as text alone, which the toolkit reads no radius, limit or
 * keystone from. The mod's own line names one roll only, so each line says beside its mod
 * how it reads with its option (`shown`): what the editor shows and an imported line is
 * matched by.
 */
final readonly class PickedRollLines
{
    /**
     * The uniques Path of Building has as text: the mod that is their lines, and the stat
     * their first choice picks, its options in the order of the stat's values.
     */
    private const array TEXT_UNIQUES = [
        'Controlled Metamorphosis' => ['JewelRingRadiusValuesUnique__1', 'local_jewel_variable_ring_radius_value'],
        'Heroic Tragedy' => ['UniqueJewelAlternateTreeInRadiusKalguur', 'local_unique_jewel_alternate_tree_keystone'],
        'Undying Hate' => ['UniqueJewelAlternateTreeInRadiusAbyssal', 'local_unique_jewel_alternate_tree_keystone'],
    ];

    public function __construct(private UniqueModCatalog $mods) {}

    /**
     * A definition with its text lines as the mod they are; as it is for any other unique,
     * and where the data lacks the mod or has another count of values than there are options.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function of(string $unique, array $definition): array
    {
        if (! isset(self::TEXT_UNIQUES[$unique])) {
            return $definition;
        }

        [$id, $stat] = self::TEXT_UNIQUES[$unique];
        $mod = $this->mods->mods([$id])[$id] ?? null;
        $choice = $definition['choices'][0] ?? null;
        $roll = array_find($mod['rolls'] ?? [], static fn (array $roll): bool => $roll['stat'] === $stat);

        if ($mod === null || $choice === null || $roll === null || count($choice['options']) !== $roll['max'] - $roll['min'] + 1) {
            return $definition;
        }

        $values = array_flip(array_column($choice['options'], 'id'));
        $rest = array_slice(explode("\n", implode("\n", $mod['stats'])), 1);
        $lines = [];

        foreach ($definition['explicits'] as $line) {
            $text = $line['text'] ?? null;
            $option = $line['when'][$choice['id']][0] ?? null;

            // A line every option has is one of the mod's own.
            if ($text !== null && $option === null && in_array($text, $rest, true)) {
                continue;
            }

            $lines[] = $text === null || $option === null
                ? $line
                : self::line($id, $mod, $stat, $roll['min'] + $values[$option], implode("\n", [$text, ...$rest]), $line['when']);
        }

        return ['explicits' => $lines] + $definition;
    }

    /**
     * One option's line: the mod with one of its stats at the value the option picks.
     *
     * @param  array<string, mixed>  $mod
     * @param  array<string, list<string>>  $when
     * @return array{id: string, rolls: list<array{int|float, int|float}>, shown: string, when: array<string, list<string>>}
     */
    public static function line(string $id, array $mod, string $stat, int $value, string $shown, array $when): array
    {
        return [
            'id' => $id,
            'rolls' => array_map(
                static fn (array $roll): array => $roll['stat'] === $stat ? [$value, $value] : [$roll['min'], $roll['max']],
                array_values($mod['rolls']),
            ),
            'shown' => $shown,
            'when' => $when,
        ];
    }
}
