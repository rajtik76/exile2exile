<?php

declare(strict_types=1);

use App\Support\Planner\Matching\ModMagnitudes;

it('scales a modifier with every tag named, once for each that names it', function (array $tags, float $scale) {
    $magnitudes = ModMagnitudes::of(['29% increased Explicit Resistance Modifier magnitudes', '15% increased Explicit Cold Modifier magnitudes', '+41% to Cold Resistance']);

    expect($magnitudes->scaleOf(['tagIds' => $tags]))->toEqualWithDelta($scale, 0.0001);
})->with([
    [['cold', 'resistance'], 1.44],
    [['fire', 'resistance'], 1.29],
    [['life'], 1.0],
]);

it('leaves a modifier the game does not scale', function () {
    expect(ModMagnitudes::of(['15% increased Explicit Physical Modifier magnitudes'])->scaleOf(['tagIds' => ['physical'], 'rawRolls' => [['scalable' => false]]]))->toBe(1.0);
});

it('adds what a Catalyst raises to the same sum', function (array $tags, float $scale) {
    $magnitudes = ModMagnitudes::of(['29% increased Explicit Resistance Modifier magnitudes'], ['cold'], 20);

    expect($magnitudes->scaleOf(['tagIds' => $tags]))->toEqualWithDelta($scale, 0.0001);
})->with([
    [['cold', 'resistance'], 1.49],
    [['fire', 'resistance'], 1.29],
    [['cold'], 1.2],
]);

it('keeps the numbers of the wording', function (string $line, float $scale, string $stat, ?string $rolled) {
    expect(ModMagnitudes::unscaled($line, $scale, $stat))->toBe($rolled);
})->with([
    ['5% increased Spell Damage per 100 maximum Mana', 1.25, '(4-5)% increased Spell Damage per 100 maximum Mana', '4% increased Spell Damage per 100 maximum Mana'],
    ['5% increased Spell Damage per 100 maximum Mana', 1.28, '(4-5)% increased Spell Damage per 100 maximum Mana', '4% increased Spell Damage per 100 maximum Mana'],
    'a fixed roll' => ['+12 to maximum Mana', 1.25, '+10 to maximum Mana', '+10 to maximum Mana'],
    'another fixed roll' => ['+15 to maximum Mana', 1.25, '+10 to maximum Mana', null],
]);

it('scales a mod by the parts the game does scale', function (array $mod, float $scale) {
    expect(ModMagnitudes::of([], ['speed'], 20)->scaleOf(['tagIds' => ['speed'], ...$mod]))->toBe($scale);
})->with([
    'none, by the rolls of a unique' => [['rolls' => [['scalable' => false]]], 1.0],
    'one beside a hidden one' => [['rawRolls' => [['min' => 8], ['scalable' => false]]], 1.2],
]);

it('finds a roll of tenths behind a whole number', function (string $line, float $scale, string $rolled) {
    $records = ['Regeneration' => ['stats' => ['(2-4) Life Regeneration per second'], 'tagIds' => ['life'], 'rolls' => [['stat' => 'base_life_regeneration_rate_per_minute']]]];

    expect(ModMagnitudes::of([], ['life'], (int) round(($scale - 1) * 100))->rolledLine($line, $records))->toBe($rolled);
})->with([
    ['3 Life Regeneration per second', 1.2, '2.5 Life Regeneration per second'],
    ['4 Life Regeneration per second', 1.25, '3.2 Life Regeneration per second'],
]);

it('finds the roll a line shows raised', function (string $line, float $scale, ?string $rolled) {
    expect(ModMagnitudes::unscaled($line, $scale))->toBe($rolled);
})->with([
    ['+52% to Cold Resistance', 1.29, '+41% to Cold Resistance'],
    ['Adds 29 to 57 Physical Damage', 1.15, 'Adds 26 to 50 Physical Damage'],
    ['Regenerate 3.7 Life per second', 1.25, 'Regenerate 3 Life per second'],
    ['+50% to Cold Resistance', 1.29, '+39% to Cold Resistance'],
    ['+53% to Cold Resistance', 1.29, null],
]);

it('words a line as rolled by the mod it is of', function (string $line, string $rolled) {
    $records = ['Cold' => ['stats' => ['+(20-30)% to Cold Resistance'], 'tagIds' => ['cold']], 'Life' => ['stats' => ['+(10-20) to maximum Life'], 'tagIds' => ['life']]];
    $raised = ModMagnitudes::of(['29% increased Explicit Cold Modifier magnitudes'], ['cold'], 20)->ofImplicits();

    expect($raised->rolledLine($line, $records))->toBe($rolled);
})->with([
    ['+36% to Cold Resistance', '+30% to Cold Resistance'],
    ['+15 to maximum Life', '+15 to maximum Life'],
    ['+15 to Strength', '+15 to Strength'],
]);
