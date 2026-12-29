<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use App\Pob\Uniques\ManualUniqueStore;
use App\Pob\Uniques\PobUniqueDefinitionParser;
use App\Pob\Uniques\PobUniqueStore;
use Illuminate\Support\Str;

/**
 * The uniques' definitions as poe2-toolkit's item-core takes them (`UniqueDefinition`):
 * base, sockets, jewel sockets, mod lines by GGPK mod id, choices. The game's data has no
 * unique's base or mods, so they come from Path of Building - the one documented exception
 * to the project's GGPK-only sourcing ({@see PobUniqueStore}, {@see PobUniqueDefinitionParser})
 * - and the hand-kept list ({@see ManualUniqueStore}) fills in the uniques PoB lacks: PoB's
 * definition wins under the same key. The jewels drawn from a whole pool of modifiers come
 * from the game's data itself ({@see VariableJewels}).
 *
 * Both name a unique as they please, some by the name the game shows and some by its
 * internal one (PoB's Kingsguard is the game's The Biting Gale). A definition is keyed by
 * item-extractor's unique list (`uniques.json`: the shown name, beside its `internalName`),
 * the key the GGPK data and poe2-toolkit address a unique by.
 */
final class UniqueCatalog
{
    private const string AFFINITY_MOD = '/^UniqueConquerorJewel\w+Affinity\d+$/';

    private const string AFFINITY_LINE = 'Grants ';

    /** The affinity not every Pale Sovereign's Demand has. */
    private const string OPTIONAL_AFFINITY = 'Greater ';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $definitions = null;

    /** @var array<string, array<string, mixed>|null> the definitions {@see VariableJewels} built, by name */
    private array $variable = [];

    /** @var array<string, string>|null internal or shown name => shown name */
    private ?array $shownNames = null;

    public function __construct(
        private readonly ?PobUniqueStore $store = null,
        private readonly ?ManualUniqueStore $manual = null,
        private readonly ?GameDataStore $data = null,
        private readonly ?ItemCatalog $items = null,
        private readonly ?UniqueModCatalog $mods = null,
        private readonly ?GemCatalog $gems = null,
        private readonly ?VariableJewels $variableJewels = null,
        private readonly ?PickedRollLines $pickedRolls = null,
    ) {}

    /**
     * Every definition but those of {@see VariableJewels}, which {@see find()} alone gives,
     * keyed by the unique's shown name. Read straight from the stores
     * rather than through {@see GameDataStore::remembered()}: the PoB sync moves on its own
     * daily cadence, unrelated to the GGPK data version that cache is keyed by.
     *
     * A definition takes its base's implicits as its own where PoB gives them to it
     * (`baseImplicits`), the way PoB's own export does; a snapshot of an older shape (text
     * lines, before definitions) gives none.
     *
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $definitions = [];

        foreach ([$this->manual?->read() ?? [], $this->store?->read()['uniques'] ?? []] as $source) {
            foreach ($source as $unique) {
                if (! is_array($unique['explicits'] ?? null) || ! is_string($unique['unique'] ?? null) || ! is_string($unique['base'] ?? null)) {
                    continue;
                }

                $key = $this->shownName($unique['unique']);
                $definitions[$key] = $this->definition($key, $unique);
            }
        }

        ksort($definitions);

        return $this->definitions = $definitions;
    }

    /** Whether a definition of the unique is known. */
    public function knows(string $key): bool
    {
        return $this->find($key) !== null;
    }

    /**
     * The unique's definition, or null when neither list has it and it is no variable jewel.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array
    {
        return $this->definitions()[$key] ?? $this->variable[$key] ??= $this->variableJewels?->find($key);
    }

    /**
     * The unique's base: its definition's (the first option's for a unique its options put
     * on other bases), or null without a definition.
     */
    public function baseType(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        $base = $this->find($key)['base'] ?? null;

        return is_string($base) && $base !== '' ? $base : null;
    }

    /**
     * A unique's "Grants Skill: ..." lines (Path of Building writes the skill its base's row
     * grants as text) as that row of its base (item-extractor's `baseVariants`): the row on
     * the definition for a line every option has, on the options for a line that comes with
     * them (Guiding Palm's Purity of Ice on a Shrine Sceptre's FourSceptre6b). A skill its
     * base's first row grants needs no row; a skill no row grants stays a text line.
     *
     * @param  array<string, mixed>  $unique
     * @param  list<array<string, mixed>>  $implicits
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function withSkillRows(array $unique, array $implicits): array
    {
        $item = $this->items?->tooltipItem((string) $unique['base']);
        $rows = is_array($item['baseVariants'] ?? null) ? $item['baseVariants'] : [];
        $first = array_column($item['grantedSkills'] ?? [], 'name');
        $kept = [];

        foreach ($implicits as $line) {
            $skill = is_string($line['text'] ?? null) && preg_match('/^Grants Skill: (?:Level \S+ )?(.+)$/', $line['text'], $match) === 1 ? $match[1] : null;
            $row = array_find($rows, fn ($candidate) => in_array($skill, array_column($candidate['grantedSkills'] ?? [], 'name'), true));

            if ($skill === null || ($row === null && ! in_array($skill, $first, true))) {
                $kept[] = $line;

                continue;
            }

            // The base's first row is the base itself: no row to name.
            $id = $row !== null && $row !== $rows[0] ? (string) $row['id'] : null;
            $when = is_array($line['when'] ?? null) ? $line['when'] : [];

            if ($when === []) {
                if ($id !== null) {
                    $unique['baseVariant'] = $id;
                }

                continue;
            }

            foreach ($unique['choices'] ?? [] as $c => $choice) {
                foreach ($choice['options'] as $o => $option) {
                    if (in_array((string) $option['id'], $when[$choice['id']] ?? [], true) && $id !== null) {
                        $unique['choices'][$c]['options'][$o]['baseVariant'] = $id;
                    }
                }
            }
        }

        return [$unique, $kept];
    }

    /**
     * The names of the skills the mods of a definition's lines grant (mod-extractor's
     * `grantedSkills`): tooltip-core draws their "Grants Skill" lines from the mods.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<string>
     */
    private function modSkills(array $lines): array
    {
        $ids = array_values(array_filter(array_column($lines, 'id'), is_string(...)));
        $names = [];

        foreach ($this->mods?->mods($ids) ?? [] as $mod) {
            // A line names the skill (`skillName`), else its gem.
            foreach (is_array($mod['grantedSkills'] ?? null) ? $mod['grantedSkills'] : [] as $skill) {
                array_push($names, ...array_filter([$skill['skillName'] ?? null, $skill['name'] ?? null], is_string(...)));
            }
        }

        return $names;
    }

    /**
     * A definition's lines with its "Grants Skill: ..." text lines as item-core's skill
     * lines (`UniqueModLine.skill`, gem-extractor's key of the skill's gem): a line whose
     * skill a mod of the definition grants goes, as the mod draws it; one no mod grants
     * names its gem (Grasp of Undeath's Mana Drain). A skill no gem has stays a text line.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<string>  $granted  the skills the definition's mods grant
     * @return list<array<string, mixed>>
     */
    private function skillLines(array $lines, array $granted): array
    {
        $kept = [];

        foreach ($lines as $line) {
            $skill = is_string($line['text'] ?? null) && preg_match('/^Grants Skill: (?:Level \S+ )?(.+)$/', $line['text'], $match) === 1 ? $match[1] : null;

            if ($skill === null) {
                $kept[] = $line;

                continue;
            }

            if (in_array($skill, $granted, true)) {
                continue;
            }

            $gem = $this->gems?->skillGemKey($skill);
            $kept[] = $gem !== null
                ? array_filter(['skill' => $gem, 'when' => $line['when'] ?? null], static fn (mixed $value): bool => $value !== null)
                : $line;
        }

        return $kept;
    }

    /**
     * The art variant each option of a unique's choice shows (`UniqueOption.variant`, an
     * index into item-extractor's `variants`): the game ties none to Path of Building's
     * variants, so an option takes the variant whose art's name holds its label (Guiding
     * Palm's Cold, GuidingPalmCold.dds); a choice whose every option's label names one this
     * way. Where no choice does, a choice of as many options as the unique has variants
     * takes them in order (their order is PoB's on the uniques seen).
     *
     * @param  array<string, mixed>  $unique
     * @return array<string, mixed>
     */
    private function withArtVariants(string $key, array $unique): array
    {
        $icons = $this->items?->artVariants($key) ?? [];

        if (count($icons) < 2) {
            return $unique;
        }

        $names = array_map(static fn (?string $icon): string => strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', pathinfo((string) $icon, PATHINFO_FILENAME))), $icons);
        $label = static fn (array $option): string => strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $option['label']));
        $choices = $unique['choices'] ?? [];

        foreach ($choices as $c => $choice) {
            $picked = [];

            foreach ($choice['options'] as $option) {
                $matches = array_keys(array_filter($names, static fn (string $name): bool => $label($option) !== '' && str_contains($name, $label($option))));
                $picked[] = count($matches) === 1 ? $matches[0] : null;
            }

            if (! in_array(null, $picked, true) && count(array_unique($picked)) === count($picked)) {
                foreach ($picked as $o => $variant) {
                    $unique['choices'][$c]['options'][$o]['variant'] = $variant;
                }

                return $unique;
            }
        }

        foreach ($choices as $c => $choice) {
            if (count($choice['options']) === count($icons)) {
                foreach (array_keys($choice['options']) as $o) {
                    $unique['choices'][$c]['options'][$o]['variant'] = $o;
                }

                return $unique;
            }
        }

        return $unique;
    }

    /**
     * The implicits a unique takes from its base: its base's, or each base's its options put
     * it on, that base's coming with that option (Grand Spectrum on a Ruby or an Emerald).
     *
     * @param  array<string, mixed>  $unique
     * @return list<array<string, mixed>>
     */
    private function baseImplicits(array $unique): array
    {
        $implicits = fn (string $base): array => $this->items?->tooltipItem($base)['implicits'] ?? [];

        foreach ($unique['choices'] ?? [] as $choice) {
            $bases = array_filter($choice['options'], static fn (array $option): bool => is_string($option['base'] ?? null));

            if ($bases !== []) {
                return array_merge([], ...array_map(
                    static fn (array $option): array => array_map(
                        static fn (string $id): array => ['id' => $id, 'when' => [$choice['id'] => [(string) $option['id']]]],
                        $implicits($option['base']),
                    ),
                    array_values($bases),
                ));
            }
        }

        return array_map(static fn (string $id): array => ['id' => $id], $implicits((string) $unique['base']));
    }

    /**
     * A definition's lines of one kind at the options picked, each choice its first option
     * where `$picks` names none: item-core's `uniqueLines` rule (a line comes when every
     * choice its `when` names is picked to one of its options).
     *
     * @param  array<string, mixed>  $definition
     * @param  'implicits'|'explicits'  $kind
     * @param  array<string, string>  $picks
     * @param  list<string>  $absent  the lines the item does not have (see {@see lineKey})
     * @return list<array<string, mixed>>
     */
    public static function activeLines(array $definition, string $kind, array $picks = [], array $absent = []): array
    {
        foreach ($definition['choices'] ?? [] as $choice) {
            $options = array_column($choice['options'], 'id');

            if (! in_array($picks[$choice['id']] ?? null, $options, true)) {
                $picks[$choice['id']] = (string) ($options[0] ?? '');
            }
        }

        return array_values(array_filter(
            $definition[$kind] ?? [],
            static fn (array $line): bool => ! in_array(self::lineKey($line), $absent, true) && array_all(
                $line['when'] ?? [],
                static fn (array $options, string $choice): bool => in_array($picks[$choice] ?? null, $options, true),
            ),
        ));
    }

    /**
     * What a definition's line goes by: its mod's id, or its text where no mod has it.
     *
     * @param  array<string, mixed>  $line
     */
    public static function lineKey(array $line): string
    {
        return (string) ($line['id'] ?? $line['text'] ?? '');
    }

    /**
     * The name the game shows for a unique named either way; the name itself when the
     * unique list has neither (a unique the list lacks).
     */
    public function shownName(string $name): string
    {
        if ($this->shownNames === null) {
            $this->shownNames = [];

            $list = $this->data?->load('ggpk/uniques.json') ?? [];

            // A shown name is always its own unique's; an internal name only where no unique
            // shows that name.
            foreach ($list as $unique) {
                $this->shownNames[(string) $unique['name']] = (string) $unique['name'];
            }

            foreach ($list as $unique) {
                $this->shownNames[(string) ($unique['internalName'] ?? $unique['name'])] ??= (string) $unique['name'];
                // PoB writes names in plain letters ("Mjolner").
                $this->shownNames[Str::ascii((string) $unique['name'])] ??= (string) $unique['name'];
            }
        }

        return $this->shownNames[$name] ?? $name;
    }

    /**
     * A stored definition under its key, the base's implicits put in front of its own where
     * it takes them, the exile-only `baseImplicits` taken off. A base's implicit Path of
     * Building writes out on the unique as well (Rearguard's) is one line, the unique's own.
     *
     * @param  array<string, mixed>  $unique
     * @return array<string, mixed>
     */
    private function definition(string $key, array $unique): array
    {
        $baseImplicits = ($unique['baseImplicits'] ?? false) === true ? $this->baseImplicits($unique) : [];
        $ownImplicits = is_array($unique['implicits'] ?? null) ? array_values(array_filter($unique['implicits'], is_array(...))) : [];
        $ownIds = array_column($ownImplicits, 'id');
        $implicits = [
            ...array_values(array_filter($baseImplicits, static fn (array $line): bool => ! in_array($line['id'], $ownIds, true))),
            ...$ownImplicits,
        ];
        unset($unique['baseImplicits'], $unique['implicits']);
        [$unique, $implicits] = $this->withSkillRows($unique, $implicits);
        $explicits = is_array($unique['explicits'] ?? null) ? array_values(array_filter($unique['explicits'], is_array(...))) : [];
        $unique['sockets'] ??= self::writtenSockets($explicits);
        $granted = $this->modSkills([...$implicits, ...$explicits]);
        $implicits = $this->skillLines($implicits, $granted);
        $unique['explicits'] = self::affinityLines($this->skillLines($explicits, $granted), $unique['choices'] ?? []);
        $unique['choices'] = self::withOptionalAffinity($unique['explicits'], $unique['choices'] ?? []);
        $unique = $this->withArtVariants($key, $unique);
        $unique = $this->pickedRolls?->of($key, $unique) ?? $unique;
        $unique = $this->variableJewels?->withDesecrations($key, $unique) ?? $unique;

        return array_filter(
            [...$unique, 'unique' => $key, 'implicits' => $implicits],
            static fn (mixed $value, string $field): bool => $field === 'explicits' || ($value !== null && $value !== []),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * The choices with none for the affinity a jewel may lack: Path of Building always gives
     * it one, real ones have two affinities or three.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array{id: string, label: string, options: list<array{id: string, label: string}>}>  $choices
     * @return list<array<string, mixed>>
     */
    private static function withOptionalAffinity(array $lines, array $choices): array
    {
        $line = array_find($lines, static fn (array $line): bool => str_starts_with($line['text'] ?? '', self::AFFINITY_LINE.self::OPTIONAL_AFFINITY));

        return array_map(static fn (array $choice): array => isset($line['when'][$choice['id']])
            ? ['options' => [['id' => 'None', 'label' => 'None'], ...$choice['options']]] + $choice
            : $choice, $choices);
    }

    /**
     * The lines of a mod whose roll picks an affinity (Pale Sovereign's Demand) as the game
     * writes them, by the affinity's name: the mod's own line has its number ("Grants 17"),
     * the option that brings it has the name.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array{id: string, options: list<array{id: string, label: string}>}>  $choices
     * @return list<array<string, mixed>>
     */
    private static function affinityLines(array $lines, array $choices): array
    {
        $labels = array_map(
            static fn (array $choice): array => array_column($choice['options'], 'label', 'id'),
            array_column($choices, null, 'id'),
        );

        return array_map(static function (array $line) use ($labels): array {
            $choice = array_key_first($line['when'] ?? []);
            $label = $labels[$choice][$line['when'][$choice][0] ?? ''] ?? null;

            return $label !== null && preg_match(self::AFFINITY_MOD, (string) ($line['id'] ?? '')) === 1
                ? ['text' => self::AFFINITY_LINE.$label, 'when' => $line['when']]
                : $line;
        }, $lines);
    }

    /**
     * The sockets a unique says it has in a line no mod of the game stands for ("Has 4 Augment
     * Sockets" on The Bringer of Rain), null without one. Path of Building gives no `Sockets:` then.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private static function writtenSockets(array $lines): ?int
    {
        foreach ($lines as $line) {
            if (! isset($line['when']) && preg_match('/^Has (\d+) Augment Sockets?$/', (string) ($line['text'] ?? ''), $match) === 1) {
                return (int) $match[1];
            }
        }

        return null;
    }
}
