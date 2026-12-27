<?php

declare(strict_types=1);

namespace App\Tree;

use App\Pob\IconResolver;
use App\Support\Planner\PlanItemRules;

/**
 * What the jewels of a passive tree must be to be saved. One that carries its item is held
 * to the rules of any other item ({@see PlanItemRules}), on a jewel base or a unique jewel
 * and in a jewel socket; one that is text alone (imported, or saved before the editor
 * existed) only to its shape, so its tree stays savable.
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
     *
     * @return array<array-key, list<string>>
     */
    public function errors(mixed $jewels): array
    {
        $errors = [];

        foreach (is_array($jewels) ? $jewels : [] as $socket => $jewel) {
            $item = is_array($jewel) ? ($jewel['item'] ?? null) : null;

            if (! is_array($item)) {
                continue;
            }

            $messages = [
                ...$this->isJewelSocket((int) $socket) ? [] : ['A jewel goes in a jewel socket only.'],
                ...$this->isJewel($item) ? $this->items->errors('jewel', $item) : ['A jewel socket holds a jewel only.'],
            ];

            if ($messages !== []) {
                $errors[$socket] = $messages;
            }
        }

        return $errors;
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
