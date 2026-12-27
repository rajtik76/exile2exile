<?php

declare(strict_types=1);

namespace App\Tree;

use App\Pob\GameData\JewelLimits;
use App\Pob\IconResolver;
use App\Support\Planner\PlanItemRules;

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
                ...$this->isJewelSocket((int) $socket) ? [] : ['A jewel goes in a jewel socket only.'],
                ...$this->isJewel($item) ? $this->items->errors('jewel', $item) : ['A jewel socket holds a jewel only.'],
                ...$this->isUnique($item) && $this->isSinister((int) $socket) ? ['A Sinister Jewel Socket takes no unique jewel.'] : [],
            ];
            $limit = $this->limitOf($jewel);
            $count = $counts[$limit['group'] ?? ''] ?? 0;

            if ($limit !== null && $count > $limit['count']) {
                $messages[] = "Limited to {$limit['count']}: the tree has {$count} {$limit['group']} jewels.";
            }

            if ($messages !== []) {
                $errors[$socket] = $messages;
            }
        }

        return $errors;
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

            return is_string($id) ? $this->icons->uniqueJewelLimit($id, $this->icons->uniqueBaseType($id)) : null;
        }

        return ($jewel['rarity'] ?? null) === 'UNIQUE' && is_string($jewel['name'] ?? null)
            ? $this->icons->uniqueJewelLimit($this->icons->uniqueKey($jewel['name']), is_string($jewel['baseType'] ?? null) ? $jewel['baseType'] : null)
            : null;
    }

    /** @param  array<array-key, mixed>  $item */
    private function isUnique(array $item): bool
    {
        return ($item['base']['type'] ?? null) === 'unique';
    }

    private function isSinister(int $node): bool
    {
        return $this->tree->nodes()[$node]['sinister'] ?? false;
    }

    /** A node the tree has no more is let be: the editor drops it with its jewel. */
    private function isJewelSocket(int $node): bool
    {
        return ($this->tree->nodes()[$node]['kind'] ?? 'jewel') === 'jewel';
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

        $base = $this->icons->uniqueBaseType($id);

        return $base === null || $this->icons->itemClass($base) === 'Jewel';
    }
}
