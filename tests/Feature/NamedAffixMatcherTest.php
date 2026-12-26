<?php

declare(strict_types=1);

use App\Pob\ModCatalogue;
use App\Support\Planner\Matching\NamedAffixMatcher;

/*
 * A pure and a hybrid Physical Damage affix, worded alike, as PoB exports both on one
 * weapon: only their ids and roll positions tell which line is whose.
 */
beforeEach(function () {
    $mod = static fn (string $id, array $stats, array $rolls): array => [
        'id' => $id, 'name' => $id, 'domain' => 'Item', 'group' => $id, 'type' => 'prefix', 'tier' => 1, 'level' => 1,
        'stats' => $stats, 'rolls' => $rolls, 'families' => [$id], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]],
    ];
    $damage = ['stat' => 'damage', 'min' => 50, 'max' => 64];

    fakeGameData(['resources/poe2/ggpk/mods.json' => [
        $mod('Physical', ['(50-64)% increased Physical Damage'], [$damage]),
        $mod('Hybrid', ['(50-64)% increased Physical Damage', '+(80-120) to Accuracy Rating'], [$damage, ['stat' => 'accuracy', 'min' => 80, 'max' => 120]]),
    ]]);

    $this->matcher = new NamedAffixMatcher(new ModCatalogue);
});

test('affixes worded alike each take the line nearest to their roll', function () {
    [$context, $left] = $this->matcher->place(
        ['64% increased Physical Damage', '50% increased Physical Damage', '+100 to Accuracy Rating', '+5 to Strength'],
        [['id' => 'Hybrid', 'positions' => [0.0, 0.5]], ['id' => 'Physical', 'positions' => [1.0]]],
        ['Hybrid', 'Physical'],
        ['prefix' => 3, 'suffix' => 3],
    );

    expect(array_column($context->stats, 'values', 'modId'))->toBe(['Hybrid' => [50, 100], 'Physical' => [64]])
        ->and(array_column($context->stats, 'text', 'modId')['Hybrid'])->toBe("50% increased Physical Damage\n+100 to Accuracy Rating")
        ->and($left)->toBe(['+5 to Strength']);
});

test('an affix whose lines are not there is left out', function () {
    [$context, $left] = $this->matcher->place(
        ['64% increased Physical Damage'],
        [['id' => 'Hybrid', 'positions' => []], ['id' => 'Unknown', 'positions' => []]],
        ['Hybrid', 'Physical'],
        ['prefix' => 3, 'suffix' => 3],
    );

    expect($context->stats)->toBe([])->and($left)->toBe(['64% increased Physical Damage']);
});

test('an affix past what the item takes is left as its line', function (array $allowed, int $prefixes) {
    [$context, $left] = $this->matcher->place(
        ['64% increased Physical Damage'],
        [['id' => 'Physical', 'positions' => [1.0]]],
        $allowed,
        ['prefix' => $prefixes, 'suffix' => 3],
    );

    expect($context->stats)->toBe([])->and($left)->toBe(['64% increased Physical Damage']);
})->with(['does not go on the base' => [[], 3], 'no prefix left' => [['Physical'], 0]]);

test('thousands of lines worded alike stay cheap to place', function () {
    $lines = array_merge(...array_fill(0, 3000, ['55% increased Physical Damage', '+100 to Accuracy Rating']));
    $before = memory_get_usage();

    [$context] = $this->matcher->place($lines, [['id' => 'Hybrid', 'positions' => []]], ['Hybrid'], ['prefix' => 3, 'suffix' => 3]);

    expect($context->stats)->toHaveCount(1)
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(64 * 1024 * 1024);
});
