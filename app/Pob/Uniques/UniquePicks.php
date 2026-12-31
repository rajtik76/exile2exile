<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

use App\Pob\GameData\VariableJewels;

/**
 * The options a unique has picked (item-core's `UniquePicks`: a choice's id to the id of its
 * option), as {@see PobUniqueDefinitionParser} names them: `variant` and `alt1`..`alt5` for
 * PoB's variant and alt variants, `group1`.. for its variant groups, `base` for one name on
 * several bases, each option a PoB variant's 1-based index (a base's name).
 */
final class UniquePicks
{
    /**
     * A PoB item's variant pick as the definition's choices name it; a choice the pick says
     * nothing of, or names an option the definition lacks, is left to its default.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, string>
     */
    public static function fromSelection(?VariantSelection $selection, ?string $baseType, array $definition): array
    {
        $picks = [];

        if ($selection?->variant !== null) {
            $picks['variant'] = (string) $selection->variant;
        }

        foreach ($selection->alts ?? [] as $slot => $variant) {
            $picks['alt'.$slot] = (string) $variant;
        }

        foreach ($selection->groups ?? [] as $group => $variant) {
            $picks['group'.$group] = (string) $variant;
        }

        if ($baseType !== null) {
            $picks['base'] = $baseType;
        }

        return self::valid($picks, $definition);
    }

    /**
     * The picks the definition offers: each kept where its choice has that option.
     *
     * @param  array<array-key, mixed>  $picks
     * @param  array<string, mixed>  $definition
     * @return array<string, string>
     */
    public static function valid(array $picks, array $definition): array
    {
        $valid = [];

        foreach ($definition['choices'] ?? [] as $choice) {
            $pick = $picks[$choice['id']] ?? null;

            if (is_string($pick) && in_array($pick, array_column($choice['options'], 'id'), true)) {
                $valid[$choice['id']] = $pick;
            }
        }

        return $valid;
    }

    /**
     * Whether a unique whose choices share one pool (`distinct`) has an option picked twice,
     * a choice without a pick counting as its first option. One that brings nothing is none.
     *
     * @param  array<array-key, mixed>  $picks
     * @param  array<string, mixed>  $definition
     */
    public static function repeats(array $picks, array $definition): bool
    {
        if (($definition['distinct'] ?? false) !== true) {
            return false;
        }

        $picked = array_filter(
            array_map(static fn (array $choice): mixed => $picks[$choice['id']] ?? $choice['options'][0]['id'] ?? null, $definition['choices'] ?? []),
            static fn (mixed $pick): bool => $pick !== VariableJewels::NONE,
        );

        return count($picked) !== count(array_unique($picked));
    }

    /**
     * A plan's stored PoB variant pick (schema v4's `variant`) as picks, the definition not
     * known: every choice it could stand for.
     *
     * @return array<string, string>
     */
    public static function fromStoredVariant(mixed $variant): array
    {
        $selection = VariantSelection::fromArray($variant);
        $picks = $selection->variant !== null ? ['variant' => (string) $selection->variant] : [];

        foreach ($selection->alts as $slot => $alt) {
            $picks['alt'.$slot] = (string) $alt;
        }

        foreach ($selection->groups as $group => $pick) {
            $picks['group'.$group] = (string) $pick;
        }

        return $picks;
    }
}
