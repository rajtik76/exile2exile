<?php

declare(strict_types=1);

namespace App\Filter\Build;

use App\Filter\Action;
use App\Filter\Conditions;
use App\Filter\FilterBlock;
use App\Filter\ItemClassName;
use App\Filter\Operator;
use App\Filter\Rarity;
use App\Filter\StyleTheme;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;

/**
 * The build-aware overlay: highlights drops that matter for a specific build, read straight
 * from the saved plan. This is what a hand-tuned filter makes the player click - pick your
 * class, mark the mods you want - derived automatically instead.
 *
 * Two things a filter can key on are known from the plan alone, so no game-data guessing is
 * needed: the exact base types the build wears, and the affix names its items carry - read
 * straight off each stat's own frozen `name` snapshot (see
 * {@see ModCatalogue::modSnapshot}), never re-resolved against the live catalogue.
 * From those it emits:
 *  - an identified-item block (`HasExplicitMod`) per item class, for an item carrying at least
 *    {@see WANTED_AFFIXES} of the affixes the build has on that class;
 *  - unidentified-rare blocks (`UnidentifiedItemTier`) for the base types the build uses,
 *    so potential upgrades stand out.
 */
final readonly class BuildFilterBuilder
{
    /** One wanted affix alone is on every other drop, so it takes this many to highlight one. */
    private const int WANTED_AFFIXES = 2;

    /** The UnidentifiedItemTier from which a base upgrade gets the louder of its two looks. */
    private const int HIGH_UNIDENTIFIED_TIER = 3;

    public function __construct(private IconResolver $items) {}

    /**
     * @param  array<string, mixed>  $planData  a canonical plan blob
     * @param  int  $unidentifiedFloor  the lowest UnidentifiedItemTier a build-base rare must
     *                                  carry to be highlighted as a potential upgrade
     * @return list<FilterBlock>
     */
    public function blocks(array $planData, StyleTheme $theme, int $unidentifiedFloor = 2): array
    {
        [$baseTypes, $affixesByClass] = $this->collect($planData);

        $blocks = [];

        foreach ($affixesByClass as $class => $affixes) {
            if (count($affixes) < self::WANTED_AFFIXES) {
                continue;
            }

            $blocks[] = FilterBlock::show("build: wanted affixes, {$class}")
                ->when(
                    Conditions::identified(true),
                    Conditions::rarity(Rarity::Normal, Rarity::Magic, Rarity::Rare),
                    Conditions::itemClass($class),
                    Conditions::hasExplicitMod(Operator::AtLeast, self::WANTED_AFFIXES, ...$affixes),
                )
                ->style(...$theme->styleFor(1));
        }

        if ($baseTypes === []) {
            return $blocks;
        }

        // The higher tier first: the game takes the first block that matches.
        $blocks[] = $this->baseUpgrades($baseTypes, max($unidentifiedFloor, self::HIGH_UNIDENTIFIED_TIER), $theme->styleFor(2));

        if ($unidentifiedFloor < self::HIGH_UNIDENTIFIED_TIER) {
            $blocks[] = $this->baseUpgrades($baseTypes, $unidentifiedFloor, $theme->styleFor(3));
        }

        return $blocks;
    }

    /**
     * Unidentified rares of the base types the build wears, from an UnidentifiedItemTier up.
     *
     * @param  list<string>  $baseTypes
     * @param  list<Action>  $style
     */
    private function baseUpgrades(array $baseTypes, int $tier, array $style): FilterBlock
    {
        return FilterBlock::show("build: base upgrades, tier {$tier}+")
            ->when(
                Conditions::identified(false),
                Conditions::rarity(Rarity::Rare),
                Conditions::baseType(...$baseTypes),
                Conditions::unidentifiedItemTier(Operator::AtLeast, $tier),
            )
            ->style(...$style);
    }

    /**
     * Collect the base types the build wears and, per item class the filter knows, the affix
     * names its items of that class carry, across every phase's equipment. Uniques are
     * skipped: they have no base to upgrade and no affixes.
     *
     * @param  array<string, mixed>  $planData
     * @return array{0: list<string>, 1: array<string, list<string>>}
     */
    private function collect(array $planData): array
    {
        $baseTypes = [];
        $affixes = [];

        $sections = is_array($planData['sections'] ?? null) ? $planData['sections'] : [];

        foreach ($sections as $section) {
            $slots = is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [];

            foreach ($slots as $slot) {
                $base = is_array($slot['base'] ?? null) ? $slot['base'] : null;

                if ($base === null || ($base['type'] ?? null) !== 'base' || ! is_string($base['id'] ?? null) || $base['id'] === '') {
                    continue;
                }

                $baseTypes[$this->items->baseName($base['id']) ?? $base['id']] = true;
                $class = ItemClassName::of($this->items->itemClass($base['id']));

                if ($class === null) {
                    continue;
                }

                foreach (is_array($slot['stats'] ?? null) ? $slot['stats'] : [] as $stat) {
                    // The name is already frozen on the stat itself (see
                    // ModCatalogue::modSnapshot) - null on a plain-text (unmatched) line,
                    // which carries no affix name to key a filter on anyway.
                    $name = is_array($stat) && is_string($stat['name'] ?? null) ? $stat['name'] : '';

                    if ($name !== '') {
                        $affixes[$class][$name] = true;
                    }
                }
            }
        }

        // Only reference bases the game actually knows: one unknown `BaseType` rule makes
        // the game reject the whole filter, so drop anything not in the GGPK base list.
        $baseTypes = $this->items->keepKnownBaseTypes(array_keys($baseTypes));
        sort($baseTypes);
        ksort($affixes);

        return [$baseTypes, array_map(static function (array $names): array {
            $names = array_keys($names);
            sort($names);

            return $names;
        }, $affixes)];
    }
}
