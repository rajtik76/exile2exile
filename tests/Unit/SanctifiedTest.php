<?php

declare(strict_types=1);

use App\Pob\Sanctified;

it('widens an amount, and leaves a value that stands for a name or a passive', function (array $raw, array $range) {
    $roll = ['stat' => 'a', 'min' => 1, 'max' => 14];

    expect(Sanctified::rolls(['rolls' => [$roll], 'rawRolls' => [[...$roll, ...$raw]]]))->toBe([['stat' => 'a', 'min' => $range[0], 'max' => $range[1]]]);
})->with([
    'an amount' => [[], [0, 18]],
    'a name' => [['named' => true], [1, 14]],
    'a passive' => [['passive' => true], [1, 14]],
]);

it('widens the rolls of a mod whose raw ones the data leaves out', function () {
    expect(Sanctified::rolls(['rolls' => [['stat' => 'a', 'min' => 10, 'max' => 20]]]))->toBe([['stat' => 'a', 'min' => 7, 'max' => 25]]);
});
