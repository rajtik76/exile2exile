<?php

declare(strict_types=1);

use App\Support\Planner\GemValues;

test('a gem keeps only the values given, a quality of 0 among them', function (array $gem, array $values) {
    expect(GemValues::canonical($gem))->toBe($values);
})->with([
    'none' => [['type' => 'gem', 'id' => 'A'], []],
    'nulls' => [['level' => null, 'quality' => null, 'corrupted' => null, 'levelFromCorruption' => null], []],
    'a quality of 0' => [['quality' => 0], ['quality' => 0]],
    'all' => [['level' => '20', 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1], ['level' => 20, 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1]],
    'a change without corruption' => [['level' => 20, 'levelFromCorruption' => 1], ['level' => 20]],
    'a change of no known level' => [['corrupted' => true, 'levelFromCorruption' => 1], ['corrupted' => true]],
]);

test('values past what the gem can have are named', function (array $values, array $limits, array $problems) {
    expect(array_keys(GemValues::problems($values, $limits)))->toBe($problems);
})->with([
    'the highest' => [['level' => 20, 'quality' => 20], ['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 20], []],
    'the highest corrupted' => [['level' => 20, 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1], ['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 1, 'quality' => 23], []],
    'over both' => [['level' => 21, 'quality' => 21], ['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 20], ['level', 'quality']],
    'a support corrupted' => [['corrupted' => true], ['minLevel' => 1, 'level' => 1, 'corruptible' => false, 'levelFromCorruption' => 0, 'quality' => 0], ['corrupted']],
    'under a gem of one level alone' => [['level' => 19], ['minLevel' => 20, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 20], ['level']],
    'a gem of one level alone corrupted' => [['level' => 20, 'quality' => 23, 'corrupted' => true], ['minLevel' => 20, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 23], []],
    'below level 1' => [['level' => 1, 'corrupted' => true, 'levelFromCorruption' => -1], ['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 1, 'quality' => 23], ['levelFromCorruption']],
]);

test('values only corruption reaches make the gem corrupted', function (array $values, array $expected) {
    $plain = ['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 20];
    $corrupted = ['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 1, 'quality' => 23];

    expect(GemValues::withImpliedCorruption($values, $plain, $corrupted))->toBe($expected)
        ->and(GemValues::withImpliedCorruption($values, null, null))->toBe($values);
})->with([
    'the highest without it' => [['level' => 20, 'quality' => 20], ['level' => 20, 'quality' => 20]],
    'level 21' => [['level' => 21, 'quality' => 20], ['level' => 20, 'quality' => 20, 'corrupted' => true, 'levelFromCorruption' => 1]],
    'quality 23' => [['level' => 18, 'quality' => 23], ['level' => 18, 'quality' => 23, 'corrupted' => true]],
    'both, said to be corrupted' => [['level' => 21, 'quality' => 23, 'corrupted' => true], ['level' => 20, 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1]],
    'past any corruption' => [['level' => 25, 'quality' => 30], ['level' => 25, 'quality' => 30]],
]);
