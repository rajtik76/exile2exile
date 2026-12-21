<?php

declare(strict_types=1);

use App\Pob\GameData\GemCatalog;
use App\Pob\GameData\GemVariants;

/**
 * @param  list<array{0: string, 1: string}>  $pairs
 * @param  list<string>  $origins
 * @return array<string, mixed>
 */
function variantGem(string $name, array $origins = ['uncut'], array $pairs = [], ?string $weapon = null): array
{
    return [
        'name' => $name,
        'kind' => 'active',
        'origins' => $origins,
        'weaponPairs' => array_map(fn (array $pair): array => ['mainHand' => $pair[0], 'offHand' => $pair[1]], $pairs),
        'weaponRequirement' => $weapon === null ? null : ['text' => $weapon],
    ];
}

it('tells weapon default attacks apart by the weapons they are used with', function () {
    expect(GemVariants::labels([
        'OneHand' => variantGem('Slash', ['weapon'], [['One Hand Sword', 'Unarmed'], ['Unarmed', 'One Hand Sword']]),
        'Shield' => variantGem('Slash', ['weapon'], [['One Hand Sword', 'Any']]),
        'Dual' => variantGem('Slash', ['weapon'], [['One Hand Sword', 'One Hand Sword']]),
    ]))->toBe([
        'OneHand' => 'One Hand Sword, empty off hand',
        'Shield' => 'One Hand Sword',
        'Dual' => 'Dual wield',
    ]);
});

it('falls back to the weapon requirement when the weapons leave a gem unlabelled', function () {
    expect(GemVariants::labels([
        'Buckler' => variantGem('Parry', ['weapon'], [['Any', 'Buckler']], 'Buckler'),
        'Sword' => variantGem('Parry', ['weapon'], [['One Hand Sword', 'One Hand Sword']], 'One Hand Sword'),
    ]))->toBe(['Buckler' => 'Buckler', 'Sword' => 'One Hand Sword']);
});

it('names the origin beside the weapons where two gems need the same ones', function () {
    expect(GemVariants::labels([
        'Buckler' => variantGem('Parry', ['itemBase', 'weapon'], [['Any', 'Buckler']], 'Buckler'),
        'Sword' => variantGem('Parry', ['itemBase', 'weapon'], [['One Hand Sword', 'One Hand Sword']], 'Sword'),
        'Longsword' => variantGem('Parry', ['itemBase'], [], 'Sword'),
    ]))->toBe(['Buckler' => 'Buckler', 'Sword' => 'Sword', 'Longsword' => 'Item base: Sword']);
});

it('labels an item or ascendancy copy of a gem by where it comes from', function () {
    expect(GemVariants::labels([
        'Gem' => variantGem('Herald', ['uncut', 'itemBase']),
        'Unique' => variantGem('Herald', ['itemMod']),
        'Ascendancy' => variantGem('Herald', ['passive']),
    ]))->toBe(['Unique' => 'Item modifier', 'Ascendancy' => 'Ascendancy']);
});

it('labels no group the data cannot tell apart, nor a gem without a namesake', function () {
    expect(GemVariants::labels([
        'Cold' => variantGem('Storm', ['itemMod']),
        'Lightning' => variantGem('Storm', ['itemMod']),
        'Lone' => variantGem('Lone', ['itemMod']),
        'Dropped' => variantGem('Lone', []),
    ]))->toBe([]);
});

it('reads a gem\'s type, a meta gem of data from before the field by its spirit kind', function (array $gem, string $type) {
    expect(GemCatalog::typeOf($gem))->toBe($type);
})->with([
    'typed' => [['kind' => 'spirit', 'type' => 'meta'], 'meta'],
    'untyped meta' => [['kind' => 'spirit'], 'meta'],
    'untyped support' => [['kind' => 'support'], 'support'],
]);
