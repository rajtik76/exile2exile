<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

use App\Models\BuildPlan;
use App\Pob\IconResolver;
use App\Pob\Uniques\UniquePicks;
use App\Support\Planner\Matching\UniqueModMatcher;
use App\Support\Planner\PlanSchema;

/**
 * A live-era plan saved before schema v5 moved onto the unique definitions (see
 * UniqueCatalog). Its uniques' stored text lines (`{key, values}`, a line with its numbers
 * blanked) are filled back in and read off by their definition ({@see UniqueModMatcher}):
 * their mods by GGPK mod id at raw values, a mod no line shows at the top of its range. A
 * PoB variant pick becomes the options picked; a unique once keyed "Name, Base" (one name on
 * several bases) becomes the name with its base as an option.
 *
 * Nothing is converted without the definitions (a PoB snapshot of the old shape, no sync
 * yet), nor a plan naming a unique no definition has: its lines would be lost for good.
 */
final readonly class LegacyUniqueMods
{
    public function __construct(private IconResolver $icons, private UniqueModMatcher $matcher) {}

    /** Whether the definitions are there to convert by. */
    public function ready(): bool
    {
        return $this->icons->hasUniqueDefinitions();
    }

    /**
     * The plan's data with its uniques on their definitions, or null where one of them has
     * none.
     *
     * @param  array<string, mixed>  $data
     * @return array{data: array<string, mixed>, uniques: int, unmatched: list<string>}|null
     */
    public function convert(array $data): ?array
    {
        $uniques = 0;
        $unmatched = [];

        foreach (is_array($data['sections'] ?? null) ? $data['sections'] : [] as $sectionKey => $section) {
            foreach (is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [] as $slotKey => $item) {
                if (! is_array($item) || ($item['base']['type'] ?? null) !== 'unique' || ! is_string($item['base']['id'] ?? null)) {
                    continue;
                }

                [$key, $base] = $this->keyOf($item['base']['id']);
                $definition = $this->icons->uniqueDefinition($key);

                if ($definition === null) {
                    return null;
                }

                $picks = UniquePicks::valid([...UniquePicks::fromStoredVariant($item['variant'] ?? null), ...($base !== null ? ['base' => $base] : [])], $definition);
                $lines = array_merge([], ...array_map(self::filledLines(...), array_values(array_filter(is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : [], is_array(...)))));
                $result = $this->matcher->match($key, $picks, $lines);

                $converted = ['base' => ['type' => 'unique', 'id' => $key], 'uniqueMods' => $result['mods'], 'picks' => $picks] + $item;
                unset($converted['variant']);
                $data['sections'][$sectionKey]['items']['slots'][$slotKey] = $converted;
                $uniques++;
                array_push($unmatched, ...array_map(static fn (string $line): string => "{$key}: {$line}", $result['unmatched']));
            }
        }

        return ['data' => $data, 'uniques' => $uniques, 'unmatched' => $unmatched];
    }

    /**
     * Bring a live-era plan saved before schema v5 onto the definitions and store it at the
     * current version. False where it stays as it is: another era's, already current, no
     * definitions, a unique without one.
     */
    public function upgrade(BuildPlan $plan): bool
    {
        if ($plan->schema_version >= PlanSchema::UNIQUE_DEFINITIONS_VERSION || ! $plan->isFromCurrentEra() || ! $this->ready()) {
            return false;
        }

        $result = $this->convert($plan->data);

        if ($result === null) {
            return false;
        }

        $plan->data = PlanSchema::normalize($result['data'], $plan->schema_version);
        $plan->schema_version = PlanSchema::CURRENT_VERSION;
        $plan->save();

        return true;
    }

    /**
     * The key a stored unique id names and the base it names beside it: "Grand Spectrum,
     * Ruby" (a name once on several bases) is Grand Spectrum on a Ruby.
     *
     * @return array{0: string, 1: ?string}
     */
    private function keyOf(string $id): array
    {
        $key = $this->icons->uniqueId($id);

        if ($this->icons->uniqueDefinition($key) === null && str_contains($id, ', ')) {
            [$name, $base] = explode(', ', $id, 2);

            return [$this->icons->uniqueId($name), $this->icons->basesNamed($base)[0] ?? $base];
        }

        return [$key, null];
    }

    /**
     * A stored v4 line, its `#`s filled with its values as the game shows them, one line per
     * line of its key (a mod of several lines was stored as one key).
     *
     * @param  array<string, mixed>  $mod
     * @return list<string>
     */
    private static function filledLines(array $mod): array
    {
        $values = is_array($mod['values'] ?? null) ? array_values($mod['values']) : [];
        $index = 0;
        $filled = (string) preg_replace_callback('/#/', static function () use ($values, &$index): string {
            $value = $values[$index++] ?? null;

            return is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '#';
        }, is_string($mod['key'] ?? null) ? $mod['key'] : '');

        return array_values(array_filter(explode("\n", $filled), static fn (string $line): bool => $line !== ''));
    }
}
