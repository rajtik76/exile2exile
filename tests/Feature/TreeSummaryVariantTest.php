<?php

declare(strict_types=1);

use App\Tree\TreeSnapshot;
use App\Tree\TreeSummaryBuilder;

/**
 * A 1.0 variant node shows the effect the build picked; allocated without a pick it
 * counts as its first effect, as in PoB.
 */
beforeEach(function () {
    fakeGameData([
        'public/tree/current/data.json' => [
            'nodes' => [
                '635' => [
                    'name' => 'Lessons in War',
                    'isNotable' => true,
                    'isMultipleChoiceVariant' => true,
                    'variantEffects' => [['effect' => 19007], ['effect' => 20051]],
                ],
            ],
            'skillOverrides' => [
                '19007' => ['name' => 'Redblade'],
                '20051' => ['name' => 'Brinerot'],
            ],
            'classes' => [['name' => 'Duelist', 'ascendancies' => []]],
        ],
    ]);
});

test('a variant notable is named after its pick, else its first effect', function (array $variantChoices, string $notable) {
    $summary = app(TreeSummaryBuilder::class)->build(TreeSnapshot::fromArray([
        'className' => 'Duelist',
        'allocated' => [635],
        'variantChoices' => $variantChoices,
    ]));

    expect(collect($summary->notables)->pluck('name')->all())->toBe([$notable]);
})->with([
    'picked' => [[635 => 20051], 'Brinerot'],
    'no pick yet' => [[], 'Redblade'],
]);
