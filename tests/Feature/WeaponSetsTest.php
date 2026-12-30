<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Support\Planner\PlanSchema;
use App\Tree\TreeAllocation;
use App\Tree\WeaponSets;
use Inertia\Testing\AssertableInertia;

/**
 * A third weapon set comes from a node granting "Gain an additional Weapon Set"; a
 * 1.0 variant node grants it only through the effect it counts as (its pick, else
 * its first). Mirrors tree-core's `weaponSetCount`, so the planner can offer the
 * third set's gear before the lazily loaded tree arrives.
 */
beforeEach(function () {
    fakeGameData([
        'public/tree/current/data.json' => [
            'nodes' => [
                '50042' => ['name' => 'Manifold Master', 'stats' => ["Gain an additional Weapon Set\n6 Passive Skill Points become Weapon Set Skill Points"]],
                '700' => [
                    'name' => 'Choice',
                    'stats' => [],
                    'isMultipleChoiceVariant' => true,
                    'variantEffects' => [
                        ['effect' => 701, 'stats' => ['+5 to Strength']],
                        ['effect' => 702, 'stats' => ['Gain an additional Weapon Set']],
                    ],
                ],
                '800' => ['name' => 'Plain', 'stats' => ['+5 to Strength']],
            ],
            'skillOverrides' => [
                '701' => ['name' => 'First'],
                '702' => ['name' => 'Second'],
            ],
            'classes' => [],
        ],
    ]);
});

test('a third weapon set follows the granting node, a variant node through its pick', function (array $allocated, array $variantChoices, bool $third) {
    $allocation = new TreeAllocation(allocated: $allocated, variantChoices: $variantChoices);

    expect(app(WeaponSets::class)->hasThirdSet($allocation))->toBe($third);
})->with([
    'the granting node' => [[800, 50042], [], true],
    'no granting node' => [[800], [], false],
    'a variant node on its default first effect' => [[700], [], false],
    'a variant node picked to the granting effect' => [[700], [700 => 702], true],
]);

test('the editor and the reader learn which phases grant a third weapon set', function () {
    $data = PlanSchema::blank();
    $data['sections']['act-1']['tree']['allocation'] = ['allocated' => [800, 50042]];

    $plan = BuildPlan::create([
        'slug' => 'plan3set',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Duelist',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => $data,
    ]);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->get(route('planner.edit', ['plan' => $plan->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/edit')
            ->where('thirdWeaponSets', ['act-1'])
        );

    $this->get(route('planner.show', ['plan' => $plan->slug]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('thirdWeaponSets', ['act-1']));
});
