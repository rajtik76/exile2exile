<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * What a planned skill is from, null for a gem: the item in a slot, a passive of the tree or
 * the weapon of a slot whose attack it is. Path of Building's `source` and `slot`, but for the
 * item's id and name there: the plan has the item in the slot.
 *
 * @phpstan-type Source array{type: 'item', slot: string}|array{type: 'tree', node: int}|array{type: 'attack', slot: string}
 */
final class SkillSource
{
    /** @var list<string> */
    public const array TYPES = ['item', 'tree', 'attack'];

    private const string DEFAULT_ATTACK = 'Default Attack';

    /**
     * @return Source|null
     */
    public static function canonical(mixed $source): ?array
    {
        $type = $source['type'] ?? null;
        $slot = $source['slot'] ?? null;
        $node = $source['node'] ?? null;

        return match (true) {
            $type === 'tree' && is_numeric($node) && (int) $node > 0 => ['type' => 'tree', 'node' => (int) $node],
            in_array($type, ['item', 'attack'], true) && in_array($slot, PlanItemSchema::EQUIPMENT_SLOTS, true) => ['type' => $type, 'slot' => $slot],
            default => null,
        };
    }

    /**
     * Path of Building's as the plan has it; null for none, or one the plan has no place for.
     *
     * @return Source|null
     */
    public static function fromPob(?string $source, ?string $slot): ?array
    {
        $slotKey = PobPlanMapper::SLOT_MAP[$slot ?? ''] ?? null;

        return self::canonical(match (true) {
            $source === null => null,
            $source === self::DEFAULT_ATTACK => ['type' => 'attack', 'slot' => $slotKey],
            str_starts_with($source, 'Tree:') => ['type' => 'tree', 'node' => substr($source, strlen('Tree:'))],
            str_starts_with($source, 'Item:') => ['type' => 'item', 'slot' => $slotKey],
            default => null,
        });
    }

    /**
     * The plan's as Path of Building has it.
     *
     * @param  Source  $source
     * @param  array<string, string>  $items  the items of the export by slot, each as `<id>:<name>`
     * @param  list<int>  $passives  the passives allocated
     * @return array{source: string, slot: ?string}|null null where the plan no longer has the item or passive
     */
    public static function toPob(array $source, array $items, array $passives): ?array
    {
        if ($source['type'] === 'tree') {
            return in_array($source['node'], $passives, true) ? ['source' => "Tree:{$source['node']}", 'slot' => null] : null;
        }

        $slot = array_flip(PobPlanMapper::SLOT_MAP)[$source['slot']];

        if ($source['type'] === 'attack') {
            return ['source' => self::DEFAULT_ATTACK, 'slot' => $slot];
        }

        return isset($items[$source['slot']]) ? ['source' => "Item:{$items[$source['slot']]}", 'slot' => $slot] : null;
    }

    /**
     * The one weapon set a skill of the source is used with, null where it is not a weapon's.
     *
     * @param  Source  $source
     */
    public static function weaponSet(array $source): ?int
    {
        return match ($source['slot'] ?? null) {
            'weapon1', 'weapon2' => 1,
            'weapon1swap', 'weapon2swap' => 2,
            'weapon1set3', 'weapon2set3' => 3,
            default => null,
        };
    }
}
