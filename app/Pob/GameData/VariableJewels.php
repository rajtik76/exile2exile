<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The definitions of the unique jewels whose modifiers are drawn from a whole pool of the
 * game's (any notable, any keystone, any skill), as {@see UniqueCatalog} takes them. The
 * pools are read from the game's data, so what a patch adds to one is offered by itself.
 */
final readonly class VariableJewels
{
    /** The keystones no jewel gives. */
    private const array KEYSTONES_LEFT_OUT = ['Acrobatics', 'Dance with Death', 'Walker of the Wilds'];

    /** Bonuses of Against the Darkness from before 0.2.0, which no new one rolls. */
    private const array OLD_RADIUS_BONUSES = ['UniqueJewelRadiusLife', 'UniqueJewelRadiusMana'];

    /** The skill Prism of Belief never names. */
    private const string SKILL_LEFT_OUT = 'Detonate Minion';

    public function __construct(
        private GameDataStore $store,
        private NotableCatalog $notables,
        private GemCatalog $gems,
    ) {}

    /**
     * The definition of one jewel, or null for any other unique and for a jewel whose pool
     * the data lacks. Built when asked for: a pool has up to a thousand entries, which a
     * request for another unique must not pay for.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $name): ?array
    {
        $build = match ($name) {
            'Against the Darkness' => $this->againstTheDarkness(...),
            'Flesh Crucible' => $this->fleshCrucible(...),
            'From Nothing' => $this->fromNothing(...),
            'Heart of the Well' => $this->heartOfTheWell(...),
            'Megalomaniac' => $this->megalomaniac(...),
            'Prism of Belief' => $this->prismOfBelief(...),
            default => null,
        };

        return $build === null ? null : ($this->store->remembered("variable_jewel.{$name}", static fn (): array => $build() ?? []) ?: null);
    }

    /**
     * Two bonuses for the passives in its radius. Data that does not say which passives a
     * bonus is for (`radiusPassives`) would show it as the character's own.
     *
     * @return array<string, mixed>|null
     */
    private function againstTheDarkness(): ?array
    {
        $bonuses = array_filter(
            $this->modsNamed('UniqueJewelRadius'),
            static fn (array $mod, string $id): bool => isset($mod['radiusPassives']) && ! in_array($id, self::OLD_RADIUS_BONUSES, true),
            ARRAY_FILTER_USE_BOTH,
        );

        return self::definition('Against the Darkness', 'Time-Lost Diamond', self::modPools($bonuses, 2, 'Bonus'), 'Small', isDistinct: true);
    }

    /**
     * A keystone at a price.
     *
     * @return array<string, mixed>|null
     */
    private function fleshCrucible(): ?array
    {
        return self::definition('Flesh Crucible', 'Diamond', [
            self::textPool('keystone', 'Keystone', array_map(static fn (string $name): array => [$name, $name], $this->keystones())),
            ...self::modPools($this->modsNamed('UniqueVivisectionPrice'), 1, 'Price'),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function fromNothing(): ?array
    {
        return self::definition('From Nothing', 'Diamond', [
            self::textPool('keystone', 'Keystone', array_map(
                static fn (string $name): array => [$name, "Passives in Radius of {$name} can be Allocated\nwithout being connected to your tree"],
                $this->keystones(),
            )),
        ], 'Small');
    }

    /** @return array<string, mixed>|null */
    private function heartOfTheWell(): ?array
    {
        return self::definition('Heart of the Well', 'Diamond', self::modPools($this->modsNamed('UniqueHeart'), 4, 'Modifier'), isDistinct: true);
    }

    /**
     * Two or three notables, each one an amulet can be anointed with.
     *
     * @return array<string, mixed>|null
     */
    private function megalomaniac(): ?array
    {
        $names = array_keys(array_filter(
            $this->notables->all(),
            static fn (array $notable): bool => ! $notable['keystone'] && $notable['recipe'] !== [],
        ));
        sort($names);
        $pools = [];

        foreach ([1, 2, 3] as $number) {
            $entries = array_map(static fn (string $name): array => [$name, "Allocates {$name}"], self::rotated($names, $number - 1));
            $pools[] = self::textPool("notable{$number}", "Notable {$number}", $number === 3 && $entries !== [] ? [['None', null], ...$entries] : $entries);
        }

        return self::definition('Megalomaniac', 'Diamond', $pools, isDistinct: true);
    }

    /**
     * One to three levels of one skill.
     *
     * @return array<string, mixed>|null
     */
    private function prismOfBelief(): ?array
    {
        $names = array_unique(array_column(array_filter(
            $this->gems->all(),
            static fn (array $gem): bool => $gem['type'] !== 'support' && $gem['offered'] && $gem['name'] !== self::SKILL_LEFT_OUT,
        ), 'name'));
        sort($names);

        if ($names === []) {
            return null;
        }

        $levels = ['3', '2', '1'];
        $explicits = [];

        foreach ($names as $name) {
            foreach ($levels as $level) {
                $explicits[] = ['text' => "+{$level} to Level of all {$name} Skills", 'when' => ['skill' => [$name], 'level' => [$level]]];
            }
        }

        return [
            'unique' => 'Prism of Belief',
            'base' => 'Diamond',
            'explicits' => $explicits,
            'choices' => [
                ['id' => 'skill', 'label' => 'Skill', 'options' => self::options($names)],
                ['id' => 'level', 'label' => 'Levels', 'options' => self::options($levels)],
            ],
        ];
    }

    /**
     * A definition of pools that each bring one line; null where a pool is empty.
     *
     * @param  list<array{choice: array<string, mixed>, lines: list<array<string, mixed>>}>  $pools
     * @return array<string, mixed>|null
     */
    private static function definition(string $name, string $base, array $pools, ?string $radius = null, bool $isDistinct = false): ?array
    {
        if ($pools === [] || array_any($pools, static fn (array $pool): bool => $pool['lines'] === [])) {
            return null;
        }

        return [
            'unique' => $name,
            'base' => $base,
            ...($radius === null ? [] : ['radius' => $radius]),
            // Its choices share one pool, and a jewel does not have a modifier twice.
            ...($isDistinct ? ['distinct' => true] : []),
            'explicits' => array_merge(...array_column($pools, 'lines')),
            'choices' => array_column($pools, 'choice'),
        ];
    }

    /**
     * `$count` choices of the same mods, each starting on another one, as a jewel does not
     * have a mod twice.
     *
     * @param  array<string, array<string, mixed>>  $mods
     * @return list<array{choice: array<string, mixed>, lines: list<array<string, mixed>>}>
     */
    private static function modPools(array $mods, int $count, string $label): array
    {
        $labels = array_map(static fn (array $mod): string => implode(', ', $mod['stats']), $mods);
        asort($labels);
        $pools = [];

        foreach (range(1, $count) as $number) {
            $id = $count === 1 ? lcfirst($label) : lcfirst($label).$number;
            $ids = self::rotated(array_keys($labels), $number - 1);

            $pools[] = [
                'choice' => [
                    'id' => $id,
                    'label' => $count === 1 ? $label : "{$label} {$number}",
                    'options' => array_map(static fn (string $mod): array => ['id' => $mod, 'label' => $labels[$mod]], $ids),
                ],
                'lines' => array_map(static fn (string $mod): array => ['id' => $mod, 'when' => [$id => [$mod]]], $ids),
            ];
        }

        return $pools;
    }

    /**
     * A choice of names, each with the line it brings; null for none.
     *
     * @param  list<array{string, string|null}>  $entries
     * @return array{choice: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private static function textPool(string $id, string $label, array $entries): array
    {
        $lines = [];

        foreach ($entries as [$name, $text]) {
            if ($text !== null) {
                $lines[] = ['text' => $text, 'when' => [$id => [$name]]];
            }
        }

        return ['choice' => ['id' => $id, 'label' => $label, 'options' => self::options(array_column($entries, 0))], 'lines' => $lines];
    }

    /**
     * @param  array<array-key, string>  $names
     * @return list<array{id: string, label: string}>
     */
    private static function options(array $names): array
    {
        return array_values(array_map(static fn (string $name): array => ['id' => $name, 'label' => $name], $names));
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function rotated(array $names, int $by): array
    {
        return [...array_slice($names, $by), ...array_slice($names, 0, $by)];
    }

    /** @return list<string> */
    private function keystones(): array
    {
        $names = array_keys(array_filter(
            $this->notables->all(),
            static fn (array $notable, string $name): bool => $notable['keystone'] && ! $notable['ascendancy'] && ! in_array($name, self::KEYSTONES_LEFT_OUT, true),
            ARRAY_FILTER_USE_BOTH,
        ));
        sort($names);

        return $names;
    }

    /**
     * The uniques' mods whose id starts with `$prefix`, their lines as the item shows them.
     *
     * @return array<string, array<string, mixed>>
     */
    private function modsNamed(string $prefix): array
    {
        $mods = array_filter(
            $this->store->load('ggpk/unique_mods.json'),
            static fn (string $id): bool => str_starts_with($id, $prefix),
            ARRAY_FILTER_USE_KEY,
        );

        return array_map(static fn (array $mod): array => [...UniqueModCatalog::inRadius($mod), 'radiusPassives' => $mod['radiusPassives'] ?? null], $mods);
    }
}
