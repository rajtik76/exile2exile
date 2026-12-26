<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\RangedModLine;

// The expected lines are what PathOfBuilding-PoE2's own itemLib.applyRange gives.
beforeEach(fn () => fakeGameData(files: ['public/tree/current/stat-descriptions.json' => [[
    'blocks' => [
        ['stats' => ['base_evasion_rating'], 'lines' => ['# "{0:+d} to [Evasion|Evasion Rating]"']],
        ['stats' => ['base_life_regeneration_rate_per_minute'], 'lines' => ['# "{0} Life Regeneration per second" per_minute_to_per_second 1']],
        ['stats' => ['charges_per_minute'], 'lines' => ['# "Gains {0} Charges per Second" per_minute_to_per_second_2dp 1']],
        ['stats' => ['base_mana_cost_-%'], 'lines' => ['1|# "{0}% reduced Mana Cost"', '#|-1 "{0}% increased Mana Cost" negate 1']],
        ['stats' => ['minimum_added_cold', 'maximum_added_cold'], 'lines' => ['# # "Adds {0} to {1} Cold damage"']],
        // Worded alike: one with a fixed number beside the one that rolls.
        ['stats' => ['bleed_chance'], 'lines' => ['# "{0}% chance to inflict Bleeding"']],
        ['stats' => ['bleed_always'], 'lines' => ['1 "100% chance to inflict Bleeding"']],
        ['stats' => ['accuracy_per_2_intelligence'], 'lines' => ['# "{0} Accuracy Rating per 2 Intelligence"']],
    ],
]]]));

function rolledLine(string $line): string
{
    return new RangedModLine((new IconResolver)->statLineFormats())->resolve($line);
}

test('it writes a line out at its roll', function (string $line, string $rolled) {
    expect(rolledLine($line))->toBe($rolled);
})->with([
    'signed' => ['{range:0.7}+(20-30) to Evasion Rating', '+27 to Evasion Rating'],
    'other tags' => ['{tags:evasion}{range:0.7}+(20-30) to Evasion Rating', '+27 to Evasion Rating'],
    'rolled in units finer than its bounds' => ['{range:0.37}(2-4) Life Regeneration per second', '2.7 Life Regeneration per second'],
    'fixed decimals' => ['{range:0.5}Gains (0.3-0.35) Charges per Second', 'Gains 0.33 Charges per Second'],
    'one position for two ranges' => ['{range:1}Adds (21-24) to (32-37) Cold damage', 'Adds 24 to 37 Cold damage'],
    'a position per range' => ['{range:0,1}Adds (21-24) to (32-37) Cold damage', 'Adds 21 to 37 Cold damage'],
    'negated' => ['{range:0}-(20-10) to Evasion Rating', '-20 to Evasion Rating'],
    'negative roll of a signed range' => ['{range:0}+(-10-10) to Evasion Rating', '-10 to Evasion Rating'],
    'negative percentage' => ['{range:0.2}(-10-10)% reduced Mana Cost', '6% increased Mana Cost'],
    'fixed numbers of a wording the descriptions lack' => ['{range:0.5}(10-20)% chance to foo for 2.5 seconds', '15% chance to foo for 2.5 seconds'],
    'a wording another description fixes' => ['{range:0.33}(10-20)% chance to inflict Bleeding', '13% chance to inflict Bleeding'],
    'wording the descriptions lack' => ['{range:0.5}+(10-15)% to Something New', '+13% to Something New'],
]);

test('it multiplies the numbers of a corrupted line', function (string $line, string $rolled) {
    expect(rolledLine($line))->toBe($rolled);
})->with([
    'a roll' => ['{corruptedRange:1.2}{range:0.5}+(20-30) to Evasion Rating', '+30 to Evasion Rating'],
    'fixed numbers' => ['{corruptedRange:1.2}Adds 10 to 20 Cold damage', 'Adds 12 to 24 Cold damage'],
    'the first number of a wording the descriptions lack' => ['{corruptedRange:1.2}Foo 1.5% of bar for 3 seconds', 'Foo 1.8% of bar for 3 seconds'],
    'not a number of the wording' => ['{corruptedRange:1.2}10 Accuracy Rating per 2 Intelligence', '12 Accuracy Rating per 2 Intelligence'],
]);

test('it leaves a line that needs no rolling alone', function (string $line) {
    expect(rolledLine($line))->toBe($line);
})->with(['+30 to Intelligence', '{tags:life}+(40-60) to maximum Life']);
