<?php

declare(strict_types=1);

use App\Pob\RangedModLine;

test('it writes a ranged line out at its roll', function (string $line, string $rolled) {
    expect(RangedModLine::resolve($line))->toBe($rolled);
})->with([
    'signed' => ['{range:0.7}+(20-30) to Evasion Rating', '{range:0.7}+27 to Evasion Rating'],
    'percentage' => ['{range:0.2}(15-30)% increased Elemental Damage', '{range:0.2}18% increased Elemental Damage'],
    'position rounded by the export' => ['{range:0.833333}Gain (9-15)% of Damage', '{range:0.833333}Gain 14% of Damage'],
    'half rounds up' => ['{range:0.5}+(10-15)% to Fire Resistance', '{range:0.5}+13% to Fire Resistance'],
    'decimal bounds' => ['{range:0.4}Gains (0.15-0.2) Charges per Second', '{range:0.4}Gains 0.17 Charges per Second'],
    'one position for two ranges' => ['{range:1}Adds (21-24) to (32-37) Cold damage', '{range:1}Adds 24 to 37 Cold damage'],
    'a position per range' => ['{range:0,1}Adds (21-24) to (32-37) Cold damage', '{range:0,1}Adds 21 to 37 Cold damage'],
    'negated' => ['{range:0}-(20-10) to Strength', '{range:0}-20 to Strength'],
    'negative roll of a signed range' => ['{range:0}+(-10-10) to Strength', '{range:0}-10 to Strength'],
    'negative percentage turns into its opposite' => ['{range:0.2}(-10-10)% reduced Mana Cost', '{range:0.2}6% increased Mana Cost'],
]);

test('it leaves a line without a roll position alone', function (string $line) {
    expect(RangedModLine::resolve($line))->toBe($line);
})->with(['+30 to Intelligence', '{tags:life}+(40-60) to maximum Life']);
