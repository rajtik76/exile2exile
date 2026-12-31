<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;

/**
 * The affixes behind the lines of a base item: {@see AffixMatcher} with what the item's base,
 * rarity and runes let it carry. A line left as text goes by the mod of the game it is worded
 * as, where there is one: an affix past its range or two added together, a corruption's
 * implicit, an instilled passive.
 *
 * @phpstan-import-type AffixCandidate from AffixMatcher
 */
final readonly class ItemAffixes
{
    private AffixMatcher $affixes;

    private EnchantMatcher $enchants;

    public function __construct(private IconResolver $icons, private ModCatalogue $mods)
    {
        $this->affixes = new AffixMatcher($mods);
        $this->enchants = new EnchantMatcher($icons->enchants(), new UniqueModMatcher($icons));
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $runes  the ids of the runes in its sockets, which give it tags
     * @param  list<array{id: string, positions: list<float>}>  $affixes  the affixes the item names itself
     * @param  list<string>  $desecrated  the lines the item says are of a desecrated affix
     * @param  list<string>  $fractured  the lines the item says are fractured
     * @return array{stats: list<array{shown?: string, modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>}>, dropped: list<string>, wordedAs: array<string, string>}
     */
    public function read(array $lines, string $rarity, ?string $base, array $runes, ?int $itemLevel, bool $isCorrupted, bool $isSanctified, array $desecrated, array $fractured, array $affixes = [], ?ModMagnitudes $magnitudes = null): array
    {
        $result = $this->affixes->match(
            $lines,
            $this->icons->itemModDomain($base),
            $this->icons->itemTags($base),
            $this->icons->itemClass($base),
            // Its rarity's prefixes and suffixes, its base's implicits' (a Dusk Amulet's) and
            // its runes' (Serle's Triumph's).
            $this->mods->affixLimits($rarity, [], $this->icons->itemImplicitRolls($base, $runes), $this->icons->itemClass($base), $isCorrupted),
            $this->icons->augmentTags($base, $runes),
            $rarity,
            $itemLevel,
            $affixes,
            $base,
            $magnitudes,
            $desecrated,
            $isSanctified,
            $fractured,
        );

        foreach ($result['dropped'] as $line) {
            $id = $result['wordedAs'][$line] ?? $this->enchantOf($line, $base);

            if ($id !== null) {
                $result['wordedAs'][$line] = $id;
            }
        }

        return $result;
    }

    /** The mod of the enchantment a line is worded as, null where none is. */
    public function enchantOf(string $line, ?string $base): ?string
    {
        // Of two passives of one name (Devastation) the line does not say which, only what instils it.
        return $this->enchants->match([$line], $this->icons->itemTags($base))['enchants'][0]['id']
            ?? (str_starts_with($line, 'Allocates ') ? EnchantCatalog::INSTILLED[0] : null);
    }
}
