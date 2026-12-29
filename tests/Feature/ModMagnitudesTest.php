<?php

declare(strict_types=1);

use App\Support\Planner\Matching\ModMagnitudes;
use App\Support\Planner\Matching\RollUnit;

/** A mod whose roll raises the item's explicit mods with the tag. */
function raisingMod(string $line, array $raises): array
{
    return ['stats' => [$line], 'rolls' => [['min' => 100, 'max' => 100, 'scalable' => false, 'raises' => ['tags' => [], 'implicits' => false, 'explicits' => true, ...$raises]]]];
}

/** The kind of quality of a Catalyst for the tag. */
function catalystFor(string $tag): array
{
    return ['tags' => [$tag], 'implicits' => true, 'explicits' => true];
}

function raisingMods(): array
{
    return [
        raisingMod('(20-30)% increased Explicit Resistance Modifier magnitudes', ['tags' => ['resistance']]),
        raisingMod('(15-20)% increased Explicit Cold Modifier magnitudes', ['tags' => ['cold']]),
        raisingMod('(10-15)% increased Explicit Physical Modifier magnitudes', ['tags' => ['physical']]),
        raisingMod('(40-60)% increased Effect of Suffixes', ['generationType' => 'Suffix']),
        raisingMod('Implicit Modifier magnitudes are doubled', ['implicits' => true, 'explicits' => false]),
    ];
}

/** @return array<string, array{array<string, mixed>}> tooltip-core's own cases of the rule, by name */
function raisedValues(): array
{
    $cases = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/node_modules/@poe2-toolkit/tooltip-core/examples/raised-values.json'), true);

    return array_map(static fn (array $case): array => [$case], array_column($cases, null, 'name'));
}

it('raises a roll as poe2-toolkit does', function (array $case) {
    $scale = ModMagnitudes::of([], [], ['tags' => [], 'implicits' => true, 'explicits' => true], $case['percent'])->scaleOf(['rolls' => [$case['roll']]]);
    $unit = RollUnit::of($case['roll']);
    $rolled = array_values(array_filter(range($case['roll']['min'], $case['roll']['max']), static fn (int $roll): bool => $unit->shown($scale === 1.0 ? $roll : ModMagnitudes::raisedRaw($roll, $scale)) == $case['shown']));

    expect($rolled)->toBe($case['rolled']);

    if ($rolled !== []) {
        expect(array_map($unit->shown(...), $rolled))->toContain(ModMagnitudes::roll($case['shown'], $scale, $unit, $case['roll']));
    }
})->with(raisedValues());

it('raises prefixes or suffixes alone, and implicits', function (string $line, array $mod, bool $isImplicit, float $scale) {
    expect(ModMagnitudes::of([$line], raisingMods())->scaleOf($mod, isImplicit: $isImplicit))->toBe($scale);
})->with([
    ['50% increased Effect of Suffixes', ['type' => 'suffix'], false, 1.5],
    ['50% increased Effect of Suffixes', ['type' => 'prefix'], false, 1.0],
    ['50% increased Effect of Suffixes', ['type' => 'suffix'], true, 1.0],
    ['Implicit Modifier magnitudes are doubled', ['generationType' => 'Unique'], true, 2.0],
    ['Implicit Modifier magnitudes are doubled', ['generationType' => 'Unique'], false, 1.0],
]);

it('scales a modifier once for each that names a tag of it', function (array $tags, float $scale) {
    $magnitudes = ModMagnitudes::of(['29% increased Explicit Resistance Modifier magnitudes', '15% increased Explicit Cold Modifier magnitudes', '+41% to Cold Resistance'], raisingMods());

    expect($magnitudes->scaleOf(['tagIds' => $tags]))->toEqualWithDelta($scale, 0.0001);
})->with([
    [['cold', 'resistance'], 1.44],
    [['fire', 'resistance'], 1.29],
    [['life'], 1.0],
]);

it('leaves a modifier the game does not scale', function () {
    expect(ModMagnitudes::of(['15% increased Explicit Physical Modifier magnitudes'], raisingMods())->scaleOf(['tagIds' => ['physical'], 'rawRolls' => [['scalable' => false]]]))->toBe(1.0);
});

it('adds what a Catalyst raises to the same sum', function (array $tags, float $scale) {
    $magnitudes = ModMagnitudes::of(['29% increased Explicit Resistance Modifier magnitudes'], raisingMods(), catalystFor('cold'), 20);

    expect($magnitudes->scaleOf(['tagIds' => $tags]))->toEqualWithDelta($scale, 0.0001);
})->with([
    [['cold', 'resistance'], 1.49],
    [['fire', 'resistance'], 1.29],
    [['cold'], 1.2],
]);

it('keeps the numbers of the wording', function (string $line, float $scale, string $stat, ?string $rolled) {
    $rolls = [['min' => 4, 'max' => 5], ['min' => 10, 'max' => 10]];

    expect(ModMagnitudes::unscaled($line, $scale, $stat, $rolls))->toBe($rolled);
})->with([
    ['5% increased Spell Damage per 100 maximum Mana', 1.25, '(4-5)% increased Spell Damage per 100 maximum Mana', '4% increased Spell Damage per 100 maximum Mana'],
    ['5% increased Spell Damage per 100 maximum Mana', 1.28, '(4-5)% increased Spell Damage per 100 maximum Mana', '4% increased Spell Damage per 100 maximum Mana'],
    'a fixed roll' => ['+12 to maximum Mana', 1.25, '+10 to maximum Mana', '+10 to maximum Mana'],
    'another fixed roll' => ['+15 to maximum Mana', 1.25, '+10 to maximum Mana', null],
]);

it('scales a mod by the parts the game does scale', function (array $mod, float $scale) {
    expect(ModMagnitudes::of([], [], catalystFor('speed'), 20)->scaleOf(['tagIds' => ['speed'], ...$mod]))->toBe($scale);
})->with([
    'none, by the rolls of a unique' => [['rolls' => [['scalable' => false]]], 1.0],
    'one beside a hidden one' => [['rawRolls' => [['min' => 8], ['scalable' => false]]], 1.2],
]);

it('finds a roll of tenths behind a whole number', function (string $line, float $scale, string $rolled) {
    $records = ['Regeneration' => ['stats' => ['(2-4) Life Regeneration per second'], 'tagIds' => ['life'], 'rolls' => [['stat' => 'base_life_regeneration_rate_per_minute', 'min' => 120, 'max' => 240, 'unit' => ['divisor' => 60, 'decimals' => 1, 'rounding' => 'down']]]]];

    expect(ModMagnitudes::of([], [], catalystFor('life'), (int) round(($scale - 1) * 100))->rolledLine($line, $records))->toBe($rolled);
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
    $raised = ModMagnitudes::of(['29% increased Explicit Cold Modifier magnitudes'], raisingMods(), catalystFor('cold'), 20);

    expect($raised->rolledLine($line, $records, ['Cold', 'Life']))->toBe($rolled);
})->with([
    ['+36% to Cold Resistance', '+30% to Cold Resistance'],
    ['+15 to maximum Life', '+15 to maximum Life'],
    ['+15 to Strength', '+15 to Strength'],
]);

it('words a line as the item shows it', function (string $line, array $mod, string $shown) {
    $raised = ModMagnitudes::of(['29% increased Explicit Resistance Modifier magnitudes'], raisingMods(), catalystFor('mana'), 25);

    expect($raised->raisedLine($line, $mod))->toBe($shown);
})->with([
    'a roll' => ['+41% to Cold Resistance', ['stats' => ['+(41-45)% to Cold Resistance'], 'tagIds' => ['resistance']], '+52% to Cold Resistance'],
    'not of the kind' => ['+121 to maximum Life', ['stats' => ['+(120-139) to maximum Life'], 'tagIds' => ['life']], '+121 to maximum Life'],
    'a number of the wording' => ['4% increased Spell Damage per 100 maximum Mana', ['stats' => ['(4-5)% increased Spell Damage per 100 maximum Mana'], 'tagIds' => ['mana'], 'rolls' => [['min' => 4, 'max' => 5]]], '5% increased Spell Damage per 100 maximum Mana'],
    'a roll of one value' => ['+10 to maximum Mana', ['stats' => ['+10 to maximum Mana'], 'tagIds' => ['mana'], 'rolls' => [['min' => 10, 'max' => 10]]], '+12 to maximum Mana'],
    'still in its range' => ['+(41-45)% to Cold Resistance', ['stats' => ['+(41-45)% to Cold Resistance'], 'tagIds' => ['resistance']], '+(41-45)% to Cold Resistance'],
]);

it('keeps the word of a roll below zero', function (string $shown, string $rolled) {
    $mod = ['stats' => ['(-30-30)% increased Mana Regeneration Rate'], 'tagIds' => ['mana'], 'rolls' => [['min' => -30, 'max' => 30]]];
    $raised = ModMagnitudes::of([], [], catalystFor('mana'), 20);

    expect($raised->rolledLine($shown, ['Regeneration' => $mod]))->toBe($rolled)
        ->and($raised->raisedLine($rolled, $mod))->toBe($shown);
})->with([
    ['24% reduced Mana Regeneration Rate', '20% reduced Mana Regeneration Rate'],
    ['24% increased Mana Regeneration Rate', '20% increased Mana Regeneration Rate'],
]);
