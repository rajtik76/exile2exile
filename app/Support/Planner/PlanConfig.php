<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\PobConfig;

/**
 * The stored shape of what Path of Building's Config tab has for a phase. The planner shows
 * none of it: it is kept for the export, which then has the numbers of the build imported.
 *
 * @phpstan-import-type Config from PobConfig
 */
final class PlanConfig
{
    /** Several times what a real build has: some fifty values, and a few kilobytes in all. */
    private const int MAX_VALUES = 1000;

    private const int MAX_BLOCKS = 50;

    private const int MAX_NAME_LENGTH = 200;

    /** Of one value, and of the text of a block of modifiers. */
    private const int MAX_TEXT_LENGTH = 20000;

    /**
     * Whether all of it can be stored: a part would count other numbers than the whole.
     *
     * @param  Config  $config
     */
    public static function isWhole(array $config): bool
    {
        $kept = self::canonical($config);

        return $kept === null ? array_filter($config) === [] : $kept === $config;
    }

    /**
     * @return Config|null null for a phase without one
     */
    public static function canonical(mixed $config): ?array
    {
        if (! is_array($config)) {
            return null;
        }

        $modifiers = [];

        foreach (array_slice(array_values(is_array($config['modifiers'] ?? null) ? $config['modifiers'] : []), 0, self::MAX_BLOCKS) as $block) {
            if (is_array($block) && is_string($block['text'] ?? null)) {
                $modifiers[] = [
                    'title' => self::text($block['title'] ?? null, self::MAX_NAME_LENGTH),
                    'enabled' => ($block['enabled'] ?? true) !== false,
                    'text' => self::text($block['text'], self::MAX_TEXT_LENGTH),
                ];
            }
        }

        $inputs = self::values($config['inputs'] ?? null);
        $placeholders = self::values($config['placeholders'] ?? null);

        return $inputs === [] && $placeholders === [] && $modifiers === []
            ? null
            : ['inputs' => $inputs, 'placeholders' => $placeholders, 'modifiers' => $modifiers];
    }

    /**
     * @return array<string, int|float|string|bool>
     */
    private static function values(mixed $values): array
    {
        $kept = [];

        foreach (array_slice(is_array($values) ? $values : [], 0, self::MAX_VALUES, true) as $name => $value) {
            if (is_string($name) && $name !== '' && mb_strlen($name) <= self::MAX_NAME_LENGTH && is_scalar($value)) {
                $kept[$name] = is_string($value) ? self::text($value, self::MAX_TEXT_LENGTH) : $value;
            }
        }

        return $kept;
    }

    private static function text(mixed $text, int $most): string
    {
        return is_string($text) ? mb_substr($text, 0, $most) : '';
    }
}
