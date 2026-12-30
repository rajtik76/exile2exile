<?php

declare(strict_types=1);

namespace App\Pob;

use SimpleXMLElement;

/**
 * Reads a set of Path of Building's Config tab, as `ConfigTabClass:Load` (Classes/ConfigTab.lua)
 * does: what its numbers are counted for (the enemy, the conditions of a fight, quest rewards)
 * and the modifiers the author wrote there. Its title is that of the loadout it belongs to.
 *
 * @phpstan-type Config array{inputs: array<string, int|float|string|bool>, placeholders: array<string, int|float|string|bool>, modifiers: list<array{title: string, enabled: bool, text: string}>}
 */
final class PobConfig
{
    private const string DEFAULT_TITLE = 'Default';

    /** The set the build is on, else its first; the <Config> itself in an export from before there were sets. */
    public static function activeSet(SimpleXMLElement $root): ?SimpleXMLElement
    {
        $active = (string) ($root->Config['activeConfigSet'] ?? '1');

        foreach ($root->Config->ConfigSet ?? [] as $set) {
            if ((string) $set['id'] === $active) {
                return $set;
            }
        }

        return $root->Config->ConfigSet[0] ?? $root->Config[0] ?? null;
    }

    /**
     * @param  SimpleXMLElement  $set  a <ConfigSet>, or the <Config> of an export from before there were sets
     * @return Config
     */
    public static function read(SimpleXMLElement $set): array
    {
        $config = ['inputs' => [], 'placeholders' => [], 'modifiers' => []];

        foreach (['Input' => 'inputs', 'Placeholder' => 'placeholders'] as $element => $key) {
            foreach ($set->{$element} as $entry) {
                $value = self::value($entry);

                if ($value !== null && (string) $entry['name'] !== '') {
                    $config[$key][(string) $entry['name']] = $value;
                }
            }
        }

        foreach ($set->CustomModifierBlock as $block) {
            $config['modifiers'][] = [
                'title' => (string) ($block['title'] ?? self::DEFAULT_TITLE),
                'enabled' => (string) ($block['enabled'] ?? 'true') === 'true',
                'text' => (string) $block,
            ];
        }

        return $config;
    }

    private static function value(SimpleXMLElement $entry): int|float|string|bool|null
    {
        return match (true) {
            is_numeric((string) $entry['number']) => (string) $entry['number'] + 0,
            isset($entry['string']) => (string) $entry['string'],
            isset($entry['boolean']) => (string) $entry['boolean'] === 'true',
            default => null,
        };
    }
}
