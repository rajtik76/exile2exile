<?php

declare(strict_types=1);

use App\Pob\Uniques\UniqueModLine;

test('it parses a ranged line into a stable key and its rolls', function () {
    $line = UniqueModLine::parse('+(80-120) to maximum Life');

    expect($line->template)->toBe('+(80-120) to maximum Life')
        ->and($line->key)->toBe('+# to maximum Life')
        ->and($line->rolls)->toBe([['min' => 80.0, 'max' => 120.0]]);
});

test('it parses decimal ranges', function () {
    $line = UniqueModLine::parse('(3.1-6) Life Regeneration per second');

    expect($line->rolls)->toBe([['min' => 3.1, 'max' => 6.0]]);
});

test('a line with no ranges has no rolls and is its own key', function () {
    $line = UniqueModLine::parse('Unwavering Stance');

    expect($line->rolls)->toBe([])
        ->and($line->key)->toBe('Unwavering Stance');
});

test('matchConcrete extracts the rolled values from a matching concrete line', function () {
    $line = UniqueModLine::parse('+(80-120) to maximum Life');

    expect($line->matchConcrete('+110 to maximum Life'))->toBe([110.0]);
});

test('matchConcrete supports decimal concrete values', function () {
    $line = UniqueModLine::parse('(8-12) Life Regeneration per second');

    expect($line->matchConcrete('11.9 Life Regeneration per second'))->toBe([11.9]);
});

test('matchConcrete returns null for a line that does not match the template', function () {
    $line = UniqueModLine::parse('+(80-120) to maximum Life');

    expect($line->matchConcrete('+110 to maximum Mana'))->toBeNull();
});

test('matchConcrete on a no-range line only matches its exact text', function () {
    $line = UniqueModLine::parse('Unwavering Stance');

    expect($line->matchConcrete('Unwavering Stance'))->toBe([])
        ->and($line->matchConcrete('Something Else'))->toBeNull();
});

test('matchConcrete rejects a line with the wrong number of values', function () {
    $line = UniqueModLine::parse('+(80-120) to maximum Life');

    expect($line->matchConcrete('+110 to maximum Life and +5 to Spirit'))->toBeNull();
});

test('matchConcrete tolerates PoB templating a countable noun in the singular while the export pluralises it', function () {
    $line = UniqueModLine::parse('Has (1-3) Charm Slot');

    expect($line->matchConcrete('Has 3 Charm Slots'))->toBe([3.0])
        ->and($line->matchConcrete('Has 1 Charm Slot'))->toBe([1.0]);
});

test('it sorts the bounds of a roll PoB writes high to low', function () {
    $line = UniqueModLine::parse('-(20-10) to Strength');

    expect($line->key)->toBe('-# to Strength')
        ->and($line->rolls)->toBe([['min' => 10.0, 'max' => 20.0]]);
});

test('matchConcrete reads a negated roll as the number inside its parentheses', function () {
    expect(UniqueModLine::parse('-(20-10) to Strength')->matchConcrete('-11 to Strength'))->toBe([11.0])
        ->and(UniqueModLine::parse('-(10-5)% to all Maximum Elemental Resistances')->matchConcrete('-8% to all Maximum Elemental Resistances'))->toBe([8.0]);
});

test('matchConcrete reads a roll that spans zero, with or without its plus sign', function () {
    $line = UniqueModLine::parse('+(-40-40)% to Lightning Resistance');

    expect($line->matchConcrete('-9% to Lightning Resistance'))->toBe([-9.0])
        ->and($line->matchConcrete('+13% to Lightning Resistance'))->toBe([13.0])
        ->and($line->matchConcrete('0% to Lightning Resistance'))->toBe([0.0]);
});

test('matchConcrete reads a negative roll exported under the antonym of its wording', function () {
    $line = UniqueModLine::parse('(-10-10)% reduced Charm Charges used');

    expect($line->matchConcrete('6% increased Charm Charges used'))->toBe([-6.0])
        ->and($line->matchConcrete('6% reduced Charm Charges used'))->toBe([6.0])
        ->and($line->matchConcrete('-6% increased Charm Charges used'))->toBeNull();
});

test('matchConcrete keeps a fixed number beside a roll as literal text', function () {
    $line = UniqueModLine::parse('Adds 1 to (19-29) Lightning Damage');

    expect($line->matchConcrete('Adds 1 to 25 Lightning Damage'))->toBe([25.0])
        ->and($line->matchConcrete('Adds 2 to 25 Lightning Damage'))->toBeNull();
});

test('matchConcrete leaves the antonym wording to a roll that can go negative', function () {
    $implicit = UniqueModLine::parse('(6-15)% increased Rarity of Items found');
    $explicit = UniqueModLine::parse('(-25-25)% reduced Rarity of Items found');

    expect($implicit->matchConcrete('25% reduced Rarity of Items found'))->toBeNull()
        ->and($explicit->matchConcrete('25% reduced Rarity of Items found'))->toBe([25.0])
        ->and($explicit->matchConcrete('12% increased Rarity of Items found'))->toBe([-12.0]);
});

test('matchConcrete reads a sign only where the template can show one', function () {
    expect(UniqueModLine::parse('Has (1-3) Charm Slot')->matchConcrete('Has +2 Charm Slots'))->toBeNull()
        ->and(UniqueModLine::parse('+(80-120) to maximum Life')->matchConcrete('110 to maximum Life'))->toBeNull()
        ->and(UniqueModLine::parse('+(80-120) to maximum Life')->matchConcrete('-110 to maximum Life'))->toBeNull()
        ->and(UniqueModLine::parse('+(0-80) to maximum Life')->matchConcrete('0 to maximum Life'))->toBe([0.0])
        ->and(UniqueModLine::parse('-(20-10) to Strength')->matchConcrete('11 to Strength'))->toBeNull();
});
