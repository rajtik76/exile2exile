<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use App\Pob\PobName;

/**
 * The augment (rune / soul core / idol) catalogue keyed by the game's id, as the
 * rune-extractor writes it to `ggpk/runes.json`.
 *
 * @phpstan-type Augment array{name: string, effectStats?: list<array{slot: string, stats: list<array{stat: string, value: int|float}>}>, levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string, limit?: ?array{count: int, label: string, labelMarkup?: string}, stackSize?: ?int, description?: ?string, flavourText?: ?string, socketBound?: bool, slotClasses?: array<string, list<string>>, slotFlags?: array<string, ?string>, itemTags?: list<array{slot: string, tags: list<string>}>}
 * @phpstan-type StoredAugment array{name?: string, levelRequirement: ?int, effects: list<string>, bonded: list<string>, type?: ?string, limit?: ?array{count: int, label: string, labelMarkup?: string}, stackSize?: ?int, description?: ?string, flavourText?: ?string, socketBound?: bool, slotClasses?: array<string, list<string>>, slotFlags?: array<string, ?string>, itemTags?: list<array{slot: string, tags: list<string>}>, icon?: ?string}
 */
final class RuneCatalog
{
    /**
     * @var array<string, Augment>|null
     */
    private ?array $runeIndex = null;

    /** @var array<string, string>|null name => id */
    private ?array $idsByName = null;

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * Every augment keyed by its id, for callers that scan the whole catalogue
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
    public function data(?string $id): ?array
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $this->runes()[$id] ?? null;
    }

    /** The augment of the name, the game's or Path of Building's (see {@see PobName}); null for none. */
    public function idOf(string $name): ?string
    {
        $this->idsByName ??= array_flip(array_reverse(array_map(static fn (array $rune): string => $rune['name'], $this->runes()), true));

        return $this->idsByName[$name] ?? $this->idsByName[PobName::find($name, array_map(strval(...), array_keys($this->idsByName))) ?? ''] ?? null;
    }

    /**
     * The tags the augments give an item of the base (item-core's `augmentTags`):
     * those of their slots that apply to it, each once - a warping rune's `soul` on a body
     * armour. An id the data lacks gives none.
     *
     * @param  array{itemClass: ?string, socketsAs: ?string, classFlags: list<string>|null}  $base
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function augmentTags(array $base, array $ids): array
    {
        $tags = [];

        foreach ($ids as $id) {
            $augment = $this->data($id);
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
     * The stats the augments give an item of the base, those of their slots that apply
     * to it, each as a roll of one value.
     *
     * @param  array{itemClass: ?string, socketsAs: ?string, classFlags: list<string>|null}  $base
     * @param  list<string>  $ids
     * @return list<array{stat: string, min: int|float, max: int|float}>
     */
    public function augmentRolls(array $base, array $ids): array
    {
        $rolls = [];

        foreach ($ids as $id) {
            $augment = $this->data($id);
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

            foreach ($decoded as $id => $rune) {
                unset($rune['icon']);
                $index[(string) $id] = [...$rune, 'name' => $rune['name'] ?? (string) $id];
            }

            return $index;
        });
    }
}
