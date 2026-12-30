<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use Illuminate\Support\Str;

/**
 * The augment (rune / soul core / idol) catalogue keyed by display name, as the
 * rune-extractor writes it to `ggpk/runes.json`.
 *
 * @phpstan-type Augment array{effectStats?: list<array{slot: string, stats: list<array{stat: string, value: int|float}>}>, levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string, limit?: ?array{count: int, label: string, labelMarkup?: string}, stackSize?: ?int, description?: ?string, flavourText?: ?string, socketBound?: bool, slotClasses?: array<string, list<string>>, slotFlags?: array<string, ?string>, itemTags?: list<array{slot: string, tags: list<string>}>}
 * @phpstan-type StoredAugment array{levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string, limit?: ?array{count: int, label: string, labelMarkup?: string}, stackSize?: ?int, description?: ?string, flavourText?: ?string, socketBound?: bool, slotClasses?: array<string, list<string>>, slotFlags?: array<string, ?string>, itemTags?: list<array{slot: string, tags: list<string>}>, icon?: ?string}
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

    /** The name of the augment Path of Building names so, which writes no diacritics ("Legacy of Mjolner"); null for none. */
    public function nameIn(string $pobName): ?string
    {
        $runes = $this->runes();

        return isset($runes[$pobName])
            ? $pobName
            : array_find(array_map(strval(...), array_keys($runes)), static fn (string $name): bool => self::pobName($name) === $pobName);
    }

    /** An augment's name as Path of Building has it in its data. */
    public static function pobName(string $name): string
    {
        return Str::ascii($name);
    }

    /**
     * The tags the named augments give an item of the base (item-core's `augmentTags`):
     * those of their slots that apply to it, each once - a warping rune's `soul` on a body
     * armour. A name the data lacks gives none.
     *
     * @param  array{itemClass: ?string, socketsAs: ?string, classFlags: list<string>|null}  $base
     * @param  list<string>  $names
     * @return list<string>
     */
    public function augmentTags(array $base, array $names): array
    {
        $tags = [];

        foreach ($names as $name) {
            $augment = $this->data($name);
            $slots = $augment === null ? [] : self::augmentSlots($base, $augment);

            foreach ($augment['itemTags'] ?? [] as $given) {
                if (in_array($given['slot'], $slots, true)) {
                    array_push($tags, ...$given['tags']);
                }
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * The stats the named augments give an item of the base, those of their slots that apply
     * to it, each as a roll of one value.
     *
     * @param  array{itemClass: ?string, socketsAs: ?string, classFlags: list<string>|null}  $base
     * @param  list<string>  $names
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    public function augmentRolls(array $base, array $names): array
    {
        $rolls = [];

        foreach ($names as $name) {
            $augment = $this->data($name);
            $slots = $augment === null ? [] : self::augmentSlots($base, $augment);

            foreach ($augment['effectStats'] ?? [] as $given) {
                foreach (in_array($given['slot'], $slots, true) ? $given['stats'] : [] as $stat) {
                    $rolls[] = ['stat' => $stat['stat'], 'min' => $stat['value'], 'max' => $stat['value']];
                }
            }
        }

        return $rolls;
    }

    /**
     * The slots of an augment that apply to a base (item-core's `augmentSlots`): those
     * whose item classes take the base's class, those whose flag the class has ("Martial
     * Weapon" a `WEAPON`), and one that names neither ("All Equipment"), which applies to
     * any. Jewellery socketable as other gear takes augments as that gear, which is armour.
     *
     * @param  array{itemClass: ?string, socketsAs: ?string, classFlags: list<string>|null}  $base
     * @param  Augment  $augment
     * @return list<string>
     */
    private static function augmentSlots(array $base, array $augment): array
    {
        $itemClass = $base['socketsAs'] ?? $base['itemClass'];
        $classFlags = $base['socketsAs'] !== null ? ['ARMOUR'] : ($base['classFlags'] ?? []);
        $slots = [];

        foreach ($augment['slotClasses'] ?? [] as $slot => $classes) {
            $flag = $augment['slotFlags'][$slot] ?? null;

            if (($classes === [] && $flag === null)
                || ($itemClass !== null && in_array($itemClass, $classes, true))
                || ($flag !== null && in_array($flag, $classFlags, true))) {
                $slots[] = (string) $slot;
            }
        }

        return $slots;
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
