<?php

declare(strict_types=1);

use App\Pob\GameData\GameDataStore;
use App\Pob\GameData\RolledStatLines;

test('the toolkit words rolled values from the published descriptions', function () {
    $lines = (new RolledStatLines(new GameDataStore))->render([
        'life' => ['stats' => ['base_maximum_life'], 'rolls' => [[75, 75]]],
        'regen' => ['stats' => ['allies_in_presence_life_regeneration_rate_per_minute'], 'rolls' => [[4500, 4500]]],
        'range' => ['stats' => ['base_maximum_life'], 'rolls' => [[10, 20]]],
        'unknown' => ['stats' => ['no_such_stat'], 'rolls' => [[1, 1]]],
    ]);

    expect($lines)->toBe([
        'life' => ['+75 to maximum Life'],
        'regen' => ['Allies in your Presence Regenerate 75 Life per second'],
        'range' => ['+(10-20) to maximum Life'],
    ]);
});
