<?php

declare(strict_types=1);

namespace App\Tree;

use App\Pob\GameData\JewelLimits;
use App\Pob\IconResolver;
use App\Support\Planner\PlanItemRules;
use Illuminate\Support\Facades\Validator;

/**
 * What the jewels of a passive tree must be to be saved. One that carries its item is held
 * to the rules of any other item ({@see PlanItemRules}), on a jewel base or a unique jewel
 * and in a jewel socket; one that is text alone (imported, or saved before the editor
 * existed) only to its shape, so its tree stays savable.
 *
 * @phpstan-import-type JewelLimit from JewelLimits
 */
final readonly class TreeJewelRules
{
    /** The game's "Basic Jewels": those that affect no passives in a radius. */
    private const array BASIC_JEWELS = ['Metadata/Items/Jewels/JewelStr', 'Metadata/Items/Jewels/JewelDex', 'Metadata/Items/Jewels/JewelInt', 'Metadata/Items/Jewels/JewelDiamond'];

    public function __construct(
        private PlanItemRules $items,
        private IconResolver $icons,
        private TreeIndex $tree,
    ) {}

    /**
     * The field rules of the jewels at a path of the request ("jewels").
     *
     * @return array<string, list<string>>
     */
    public static function shape(string $jewels): array
    {
        $rules = [
            $jewels => ['nullable', 'array', 'max:'.TreeJewels::MAX_JEWELS],
            "{$jewels}.*" => ['array'],
            "{$jewels}.*.icon" => ['nullable', 'string', 'max:300'],
            "{$jewels}.*.mods" => ['nullable', 'array', 'max:'.TreeJewels::MAX_MODS],
            "{$jewels}.*.mods.*" => ['string', 'max:'.TreeJewels::MAX_MOD_LENGTH],
            "{$jewels}.*.item" => ['nullable', 'array'],
            ...PlanItemRules::shape("{$jewels}.*.item"),
        ];

        foreach (TreeJewels::TEXTS as $key => $length) {
            $rules["{$jewels}.*.{$key}"] = ['nullable', 'string', "max:{$length}"];
        }

        return $rules;
    }

    /**
     * The jewels with their items' values fitted (see {@see PlanItemRules::fitted}).
     *
     * @param  array<array-key, mixed>  $jewels
     * @return array<array-key, mixed>
     */
    public function fitted(array $jewels): array
    {
        foreach ($jewels as $socket => $jewel) {
            if (is_array($jewel) && is_array($jewel['item'] ?? null)) {
                $jewels[$socket]['item'] = $this->items->fitted($jewel['item']);
            }
        }

        return $jewels;
    }

    /**
     * What is wrong with the jewels, by socket node id; empty when they are all legal.
     * Only the sockets among the `$allocated` nodes count towards a jewel's limit.
     *
     * @param  list<int>  $allocated
     * @return array<array-key, list<string>>
     */
    public function errors(mixed $jewels, array $allocated): array
    {
        $errors = [];
        $counts = $this->limitedCounts(is_array($jewels) ? array_intersect_key($jewels, array_flip($allocated)) : []);

        foreach (is_array($jewels) ? $jewels : [] as $socket => $jewel) {
            $item = is_array($jewel) ? ($jewel['item'] ?? null) : null;

            if (! is_array($item)) {
                continue;
            }

            $messages = [
                ...$this->isJewel($item) ? $this->items->errors('jewel', $item) : ['A jewel socket holds a jewel only.'],
                ...array_filter([$this->socketError((int) $socket, $item)]),
            ];
            $limit = $this->limitOf($jewel);
            $count = $counts[$limit['group'] ?? ''] ?? 0;

            if ($limit !== null && $count > $limit['count']) {
                $messages[] = "Limited to {$limit['count']}: the tree has {$count} {$this->icons->uniqueName($limit['group'])} jewels.";
            }

            if ($messages !== []) {
                $errors[$socket] = $messages;
            }
        }

        return $errors;
    }

    /**
     * Jewels from outside the editor, made fit to be saved: Path of Building takes any text
     * for an item, so an item the rules refuse, or that is past what a request may carry,
     * goes and its jewel stays as text.
     *
     * @param  array<array-key, mixed>  $jewels
     * @param  list<int>  $allocated
     * @return array<int, array<string, mixed>>
     */
    public function savable(array $jewels, array $allocated): array
    {
        $jewels = TreeJewels::canonical($this->fitted($jewels));
        $misshapen = array_map(
            static fn (string $key): int => (int) explode('.', $key)[1],
            Validator::make(['jewels' => $jewels], self::shape('jewels'))->errors()->keys(),
        );

        foreach ([...array_keys($this->errors($jewels, $allocated)), ...$misshapen] as $socket) {
            unset($jewels[$socket]['item']);
        }

        return $jewels;
    }

    /**
     * How many jewels count towards each limit, by its group: the text ones too.
     *
     * @param  array<array-key, mixed>  $jewels
     * @return array<string, int>
     */
    private function limitedCounts(array $jewels): array
    {
        $groups = [];

        foreach ($jewels as $jewel) {
            $limit = is_array($jewel) ? $this->limitOf($jewel) : null;

            if ($limit !== null) {
                $groups[] = $limit['group'];
            }
        }

        return array_count_values($groups);
    }

    /**
     * The limit of a unique jewel, by its item's unique or by the name it shows.
     *
     * @param  array<array-key, mixed>  $jewel
     * @return JewelLimit|null
     */
    private function limitOf(array $jewel): ?array
    {
        $item = is_array($jewel['item'] ?? null) ? $jewel['item'] : null;

        if ($item !== null) {
            $id = $this->isUnique($item) ? ($item['base']['id'] ?? null) : null;

            return is_string($id) ? $this->icons->uniqueJewelLimit($id, $this->icons->itemBase($item)) : null;
        }

        return ($jewel['rarity'] ?? null) === 'UNIQUE' && is_string($jewel['name'] ?? null)
            ? $this->icons->uniqueJewelLimit($this->icons->uniqueId($jewel['name']), is_string($jewel['base'] ?? null) ? $jewel['base'] : null)
            : null;
    }

    /** @param  array<array-key, mixed>  $item */
    private function isUnique(array $item): bool
    {
        return ($item['base']['type'] ?? null) === 'unique';
    }

    /**
     * Why a node does not take the jewel, or null. One the tree has no more is let be: the
     * editor drops it with its jewel.
     *
     * @param  array<array-key, mixed>  $item
     */
    private function socketError(int $node, array $item): ?string
    {
        $nodes = $this->tree->nodes();

        if (! isset($nodes[$node])) {
            return null;
        }

        return match ($nodes[$node]['jewelSocket']) {
            null => 'A jewel goes in a jewel socket only.',
            TreeIndex::NON_UNIQUE_JEWELS => $this->isUnique($item) ? 'A Sinister Jewel Socket takes no unique jewel.' : null,
            TreeIndex::BASIC_JEWELS => $this->isUnique($item) || ! in_array($item['base']['id'] ?? null, self::BASIC_JEWELS, true)
                ? "{$nodes[$node]['name']} takes a basic jewel only: a Ruby, an Emerald, a Sapphire or a Diamond."
                : null,
            default => null,
        };
    }

    /**
     * Whether an item is on a jewel base. A unique whose base is not known (not synced yet)
     * is taken for one.
     *
     * @param  array<array-key, mixed>  $item
     */
    private function isJewel(array $item): bool
    {
        $type = $item['base']['type'] ?? null;
        $id = $item['base']['id'] ?? null;

        if (! is_string($id) || $id === '') {
            return false;
        }

        if ($type !== 'unique') {
            return $this->icons->itemClass($id) === 'Jewel';
        }

        $base = $this->icons->itemBase($item);

        return $base === null || $this->icons->itemClass($base) === 'Jewel';
    }
}
