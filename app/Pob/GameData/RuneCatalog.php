<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * The augment (rune / soul core / idol) catalogue keyed by display name, as the
 * rune-extractor writes it to `ggpk/runes.json`.
 *
 * @phpstan-type Augment array{levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string, limit?: ?array{count: int, label: string, labelMarkup?: string}, stackSize?: ?int, description?: ?string, flavourText?: ?string, socketBound?: bool}
 * @phpstan-type StoredAugment array{levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string, limit?: ?array{count: int, label: string, labelMarkup?: string}, stackSize?: ?int, description?: ?string, flavourText?: ?string, socketBound?: bool, icon?: ?string}
 */
final class RuneCatalog
{
    /**
     * @var array<string, Augment>|null
     */
    private ?array $runeIndex = null;

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * Every augment keyed by display name, for callers that scan the whole catalogue
     * (the reference-picker search).
     *
     * @return array<string, Augment>
     */
    public function all(): array
    {
        return $this->runes();
    }

    /**
     * The extractor's own entry for an augment, or null if unknown.
     *
     * @return Augment|null
     */
    public function data(?string $name): ?array
    {
        if ($name === null || $name === '') {
            return null;
        }

        return $this->runes()[$name] ?? null;
    }

    /**
     * @return array<string, Augment>
     */
    private function runes(): array
    {
        return $this->runeIndex ??= $this->store->remembered('runes', function (): array {
            /** @var array<string, StoredAugment> $decoded */
            $decoded = $this->store->load('ggpk/runes.json');
            $index = [];

            foreach ($decoded as $name => $rune) {
                unset($rune['icon']);
                $index[(string) $name] = $rune;
            }

            return $index;
        });
    }
}
