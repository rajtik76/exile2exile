<?php

declare(strict_types=1);

use App\Pob\Reference\BuildReference;

it('reads the passives quests grant from the tree extract', function () {
    fakeGameData(files: ['public/tree/current/quest-rewards.json' => [
        ['skill' => 34570, 'name' => 'Head of the Winter Wolf', 'stats' => ['+10% to Cold Resistance']],
        ['skill' => 28411, 'name' => 'Strength Tattoo of Ngamahu', 'stats' => ['5% increased Strength'], 'choiceOf' => 7855],
    ]]);

    expect(app(BuildReference::class)->questRewardNodeIds())->toBe([34570 => true, 28411 => true]);
});

it('knows no quest passives while the extract has no list', function () {
    fakeGameData(files: []);

    expect(app(BuildReference::class)->questRewardNodeIds())->toBe([]);
});
