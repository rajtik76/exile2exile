<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The lines of a unique whose option picks a roll of one mod (the conqueror of a timeless
 * jewel, the ring of Controlled Metamorphosis, a legacy of Mageblood), as mods: Path of
 * Building has such lines as text alone, or as the mod with a number for what it picks. The mod's own line names one roll only, so each line says beside its mod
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

    /** The uniques Path of Building has as text whose every choice picks the one roll of a mod of its own, in order. */
    private const array CHOSEN_MODS = [
        'Mageblood' => ['UniqueMagesLegacy01', 'UniqueMagesLegacy02', 'UniqueMagesLegacy03', 'UniqueMagesLegacy04'],
    ];

    public function __construct(private UniqueModCatalog $mods, private StatNames $names) {}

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
            return $this->withNamedRolls($definition, self::CHOSEN_MODS[$unique] ?? []);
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
     * A definition whose lines that pick something by its number say what it is ("Legacy of
     * Topaz", "Grants Lesser Molten Affinity"), as the option that brings them does.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<string>  $chosen  the mods of its choices, where Path of Building has their lines as text
     * @return array<string, mixed>
     */
    private function withNamedRolls(array $definition, array $chosen): array
    {
        $choices = array_column($definition['choices'] ?? [], null, 'id');
        $records = $this->mods->mods([...$chosen, ...array_values(array_filter(array_column($definition['explicits'], 'id'), is_string(...)))]);

        foreach ($definition['explicits'] as $index => $line) {
            $choice = array_key_first($line['when'] ?? []);

            if ($choice === null) {
                continue;
            }

            $id = $line['id'] ?? $chosen[array_search($choice, array_keys($choices), true)] ?? null;
            $mod = $records[$id ?? ''] ?? null;

            if ($mod === null || count($mod['rolls']) !== 1 || count($mod['stats']) !== 1) {
                continue;
            }

            $stat = $mod['rolls'][0]['stat'];
            $names = $this->names->of($stat);
            $label = array_column($choices[$choice]['options'], 'label', 'id')[$line['when'][$choice][0]] ?? '';
            $value = isset($line['id']) ? $line['rolls'][0][0] ?? null : array_find_key($names, static fn (string $name): bool => str_ends_with((string) $line['text'], " {$name}"));

            // Data from before the names has an affinity's in its option alone.
            $name = $names[$value ?? ''] ?? (str_ends_with($label, ' Affinity') ? $label : null);

            if ($name === null || $value === null) {
                continue;
            }

            $definition['explicits'][$index] = self::line((string) $id, $mod, $stat, (int) $value, self::named($mod['stats'][0], $name), $line['when']);
        }

        if ($chosen === []) {
            return $definition;
        }

        // The game shows these mods in the order of their ids, whatever each picks.
        $own = array_filter($definition['explicits'], static fn (array $line): bool => in_array($line['id'] ?? null, $chosen, true));
        usort($own, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        return ['explicits' => [...$own, ...array_values(array_filter($definition['explicits'], static fn (array $line): bool => ! in_array($line['id'] ?? null, $chosen, true)))]] + $definition;
    }

    /** A line of a mod with a name for the range of numbers it picks from ("Legacy of (1-14)"). */
    public static function named(string $line, string $name): string
    {
        return (string) preg_replace_callback('/\(\d+-\d+\)/', static fn (): string => $name, $line, 1);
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
