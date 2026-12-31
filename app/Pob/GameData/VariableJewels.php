<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The definitions of the unique jewels whose modifiers are drawn from a whole pool of the
 * game's (any notable, any keystone, any skill), as {@see UniqueCatalog} takes them, and the
 * modifiers other uniques draw beside their own (Loreweave's of unique rings). The pools are
 * read from the game's data, so what a patch adds to one is offered by itself.
 */
final readonly class VariableJewels
{
    /** The keystones no jewel gives. */
    private const array KEYSTONES_LEFT_OUT = ['Acrobatics', 'Dance with Death', 'Walker of the Wilds'];

    /** Bonuses of Against the Darkness from before 0.2.0, which no new one rolls. */
    private const array OLD_RADIUS_BONUSES = ['UniqueJewelRadiusLife', 'UniqueJewelRadiusMana'];

    /** The mod of From Nothing: its keystone, a passive's id. */
    private const string AROUND_KEYSTONE = 'JewelUniqueAllocateDisconnectedPassivesAroundKeystone';

    /** The mod of Flesh Crucible: its keystone, by its number in the game's list. */
    private const string LISTED_KEYSTONE = 'UniqueRandomKeystoneFromTable1';

    /** The mod of Prism of Belief that rolls all of its levels: its skill, by its number in the game's list. */
    private const string LISTED_SKILL = 'UniqueJewelSpecificSkillLevelBonus1';

    /** The mods of Megalomaniac's notables, numbered from 1. */
    private const string GRANTED_NOTABLE = 'UniqueJewelGrantedPassive';

    /** The option of a choice that may bring nothing. */
    public const string NONE = 'None';

    /** The uniques that draw modifiers beside their own: what the ids of these start with, and how many they have. */
    private const array DRAWN_MODS = [
        'Grip of Kulemak' => ['PassageUnique', 4],
        'Loreweave' => ['UniqueLoreweave', 3],
    ];

    /** The unique a desecration adds mods to, from four pools, one of each. */
    private const string DESECRATED_JEWEL = 'Undying Hate';

    /** The notables a jewel's mod puts in place of the tree's. */
    private const string JEWEL_PASSIVES = 'public/tree/current/jewel-passives.json';

    /** Its pools, by the tag their mods roll on. */
    private const array DESECRATION_POOLS = [
        'historic_abyss_jewel_1' => ['desecrated1', 'Desecrated: attributes'],
        'historic_abyss_jewel_2' => ['desecrated2', 'Desecrated: small passives'],
        'historic_abyss_jewel_3' => ['desecrated3', 'Desecrated: notable 1'],
        'historic_abyss_jewel_4' => ['desecrated4', 'Desecrated: notable 2'],
    ];

    /** The skill Prism of Belief never names. */
    private const string SKILL_LEFT_OUT = 'Detonate Minion';

    public function __construct(
        private GameDataStore $store,
        private NotableCatalog $notables,
        private GemCatalog $gems,
        private UniqueModCatalog $mods,
        private StatNames $names,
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
     * A keystone at a price; the keystone a line of text in data without the names of the
     * game's list.
     *
     * @return array<string, mixed>|null
     */
    private function fleshCrucible(): ?array
    {
        $listed = $this->listed(self::LISTED_KEYSTONE);

        return self::definition('Flesh Crucible', 'Diamond', [
            $listed !== [] ? $this->rollPool('keystone', 'Keystone', self::LISTED_KEYSTONE, '%s', $listed) : self::textPool('keystone', 'Keystone', array_map(static fn (string $name): array => [$name, $name], $this->keystones())),
            ...self::modPools($this->modsNamed('UniqueVivisectionPrice'), 1, 'Price'),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function fromNothing(): ?array
    {
        return self::definition('From Nothing', 'Diamond', [
            $this->passivePool('keystone', 'Keystone', self::AROUND_KEYSTONE, "Passives in Radius of %s can be Allocated\nwithout being connected to your tree", $this->keystones()),
        ]);
    }

    /**
     * Four modifiers, on some of them a fifth.
     *
     * @return array<string, mixed>|null
     */
    private function heartOfTheWell(): ?array
    {
        $mods = $this->modsNamed('UniqueHeart');

        return self::definition('Heart of the Well', 'Diamond', [...self::modPools($mods, 4, 'Modifier'), self::optionalPool('modifier5', 'Modifier 5', $mods)], isDistinct: true);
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
            $pools[] = $this->passivePool("notable{$number}", "Notable {$number}", self::GRANTED_NOTABLE.$number, 'Allocates %s', self::rotated($names, $number - 1), isOptional: $number === 3);
        }

        return self::definition('Megalomaniac', 'Diamond', $pools, isDistinct: true);
    }

    /**
     * One to three levels of one skill, one the game's list has.
     *
     * @return array<string, mixed>|null
     */
    private function prismOfBelief(): ?array
    {
        $listed = $this->listed(self::LISTED_SKILL);

        return $listed === []
            ? $this->unlistedPrismOfBelief()
            : self::definition('Prism of Belief', 'Diamond', [$this->rollPool('skill', 'Skill', self::LISTED_SKILL, '+(1-3) to Level of all %s Skills', $listed)]);
    }

    /**
     * Prism of Belief in data without the names of the game's list: a line of text for each
     * skill and level.
     *
     * @return array<string, mixed>|null
     */
    private function unlistedPrismOfBelief(): ?array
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
     * A choice of passives a mod names by their ids.
     *
     * @param  list<string>  $names
     * @param  array<string, int>|null  $ids  by name; the tree's own passives' without
     * @return array{choice: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private function passivePool(string $choice, string $label, string $modId, string $line, array $names, bool $isOptional = false, ?array $ids = null): array
    {
        $ids ??= array_map(static fn (array $notable): ?int => $notable['passive'], $this->notables->all());
        $values = [];

        foreach ($names as $name) {
            if (isset($ids[$name])) {
                $values[(int) $ids[$name]] = $name;
            }
        }

        return $this->rollPool($choice, $label, $modId, $line, $values, $isOptional);
    }

    /**
     * A choice of what a mod picks by a number, each option by that number, with the line it
     * shows; no lines where the data lacks the mod.
     *
     * @param  array<int, string>  $values  what each number stands for
     * @return array{choice: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private function rollPool(string $choice, string $label, string $modId, string $line, array $values, bool $isOptional = false): array
    {
        $mod = $this->mods->mods([$modId])[$modId] ?? null;
        $stat = $mod === null ? null : $this->pickingStat($mod);
        $values = $stat === null ? [] : $values;
        $lines = [];

        foreach ($values as $value => $name) {
            $lines[] = PickedRollLines::line($modId, $mod, $stat, $value, sprintf($line, $name), [$choice => [(string) $value]]);
        }

        return ['choice' => ['id' => $choice, 'label' => $label, 'options' => [
            ...($isOptional ? self::options([self::NONE]) : []),
            ...array_map(static fn (int $value, string $name): array => ['id' => (string) $value, 'label' => $name], array_keys($values), $values),
        ]], 'lines' => $lines];
    }

    /**
     * The stat of a mod whose number picks something: a passive's id, or one the game has names for.
     *
     * @param  array<string, mixed>  $mod
     */
    private function pickingStat(array $mod): ?string
    {
        return array_find($mod['rolls'], fn (array $roll): bool => ($roll['passive'] ?? false) || $this->names->of($roll['stat']) !== [])['stat'] ?? null;
    }

    /**
     * What the number of a mod stands for, by name: of two of one name the first, as no line
     * tells them apart.
     *
     * @return array<int, string>
     */
    private function listed(string $modId): array
    {
        $mod = $this->mods->mods([$modId])[$modId] ?? null;
        $stat = $mod === null ? null : $this->pickingStat($mod);
        $names = $stat === null ? [] : array_unique($this->names->of($stat));
        asort($names);

        return $names;
    }

    /**
     * A definition with a choice for each mod the unique draws beside its own, none by
     * default: those a desecration may add to Undying Hate, those of {@see DRAWN_MODS}. Any
     * other definition as it is.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function withDrawnMods(string $unique, array $definition): array
    {
        $pools = match (true) {
            $unique === self::DESECRATED_JEWEL => $this->desecrationPools(),
            isset(self::DRAWN_MODS[$unique]) => $this->drawnPools($unique),
            default => [],
        };

        foreach ($pools as $pool) {
            $definition['choices'][] = $pool['choice'];
            array_push($definition['explicits'], ...$pool['lines']);
        }

        return $pools !== [] && isset(self::DRAWN_MODS[$unique]) ? ['distinct' => true] + $definition : $definition;
    }

    /** @return list<array{choice: array<string, mixed>, lines: list<array<string, mixed>>}> */
    private function drawnPools(string $unique): array
    {
        return $this->store->remembered("drawn_pools.{$unique}", function () use ($unique): array {
            [$prefix, $count] = self::DRAWN_MODS[$unique];
            $mods = array_filter($this->modsNamed($prefix), static fn (array $mod): bool => $mod['stats'] !== []);

            return $mods === [] ? [] : array_map(
                static fn (int $number): array => self::optionalPool("drawn{$number}", "Modifier {$number}", $mods),
                range(1, $count),
            );
        });
    }

    /** @return list<array{choice: array<string, mixed>, lines: list<array<string, mixed>>}> */
    private function desecrationPools(): array
    {
        return $this->store->remembered('desecration_pools', function (): array {
            $mods = $this->modsNamed('HistoricAbyssJewel');
            $notables = array_column($this->store->loadJson(self::JEWEL_PASSIVES), 'skill', 'name');
            ksort($notables);
            $pools = [];

            foreach (self::DESECRATION_POOLS as $tag => [$id, $label]) {
                $own = array_filter($mods, static fn (array $mod): bool => ($mod['spawnWeights'][0]['tag'] ?? null) === $tag);
                $named = array_key_first(array_filter($own, static fn (array $mod): bool => $mod['stats'] === []));

                $pool = $named === null
                    ? self::optionalPool($id, $label, $own)
                    : $this->passivePool($id, $label, $named, 'One Conquered Notable Passive Skill becomes %s', array_map(strval(...), array_keys($notables)), isOptional: true, ids: $notables);

                if ($pool['lines'] !== []) {
                    $pools[] = $pool;
                }
            }

            return $pools;
        });
    }

    /**
     * A choice of one of the mods, or none.
     *
     * @param  array<string, array<string, mixed>>  $mods
     * @return array{choice: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private static function optionalPool(string $id, string $label, array $mods): array
    {
        if ($mods === []) {
            return ['choice' => [], 'lines' => []];
        }

        [$pool] = self::modPools($mods, 1, $label);
        $options = [...self::options([self::NONE]), ...$pool['choice']['options']];

        return [
            'choice' => ['id' => $id, 'label' => $label, 'options' => $options],
            'lines' => array_map(static fn (array $line): array => ['when' => [$id => [$line['id']]]] + $line, $pool['lines']),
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
     * A choice of names, each with the line it brings.
     *
     * @param  list<array{string, string}>  $entries
     * @return array{choice: array<string, mixed>, lines: list<array<string, mixed>>}
     */
    private static function textPool(string $id, string $label, array $entries): array
    {
        return [
            'choice' => ['id' => $id, 'label' => $label, 'options' => self::options(array_column($entries, 0))],
            'lines' => array_map(static fn (array $entry): array => ['text' => $entry[1], 'when' => [$id => [$entry[0]]]], $entries),
        ];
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
        return array_filter(
            $this->store->load('ggpk/unique_mods.json'),
            static fn (string $id): bool => str_starts_with($id, $prefix),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
