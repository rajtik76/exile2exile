<?php

declare(strict_types=1);

use App\Pob\Reference\BuildReference;

it('reads the passives quests grant from the tree extract', function () {
    fakeGameData(files: ['public/tree/current/quest-rewards.json' => [34570, 46213]]);

    expect(app(BuildReference::class)->questRewardNodeIds())->toBe([34570 => true, 46213 => true]);
});

it('knows no quest passives while the extract has no list', function () {
    fakeGameData(files: []);

    expect(app(BuildReference::class)->questRewardNodeIds())->toBe([]);
});
