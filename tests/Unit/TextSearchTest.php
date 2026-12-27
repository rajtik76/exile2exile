<?php

declare(strict_types=1);

use App\Pob\TextSearch;

test('a query finds a name written with a hyphen or an apostrophe', function (string $query, string $name) {
    expect(TextSearch::matches($name, TextSearch::terms($query)))->toBeTrue();
})->with([
    ['time-lost ruby', 'Time-Lost Ruby'],
    ['time lost', 'Time-Lost Ruby'],
    ["giant's", "Giant's Blood"],
    ['lig res', '(10-19)% to Lightning Resistance'],
]);

test('a query of punctuation alone finds nothing', function () {
    expect(TextSearch::matches('Time-Lost Ruby', TextSearch::terms(' - ')))->toBeFalse();
});
