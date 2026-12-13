<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Support\Planner\PlanSchema;
use App\Tree\RingSlots;
use App\Tree\TreeAllocation;
use Inertia\Testing\AssertableInertia;

/**
 * A third ring slot comes from a node granting "+1 Ring Slot" (the Ritualist's
 * Unfurled Finger), so the planner can offer the slot before the lazily loaded tree
 * arrives.
 */
beforeEach(function () {
    fakeGameData([
        'public/tree/current/data.json' => [
            'nodes' => [
                '34785' => ['name' => 'Unfurled Finger', 'stats' => ['+1 Ring Slot']],
                '800' => ['name' => 'Plain', 'stats' => ['+5 to Strength']],
            ],
            'skillOverrides' => [],
            'classes' => [],
        ],
    ]);
});

test('a third ring slot follows the granting node', function (array $allocated, bool $third) {
    expect(app(RingSlots::class)->hasThirdRing(new TreeAllocation(allocated: $allocated)))->toBe($third);
})->with([
    'the granting node' => [[800, 34785], true],
    'no granting node' => [[800], false],
]);

test('the editor learns which phases grant a third ring slot', function () {
    $data = PlanSchema::blank();
    $data['sections']['act-1']['tree']['allocation'] = ['allocated' => [800, 34785]];

    $plan = BuildPlan::create([
        'slug' => 'plan3ring',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Ritualist',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => $data,
    ]);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->get(route('planner.edit', ['plan' => $plan->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/edit')
            ->where('thirdRings', ['act-1'])
            ->where('thirdWeaponSets', [])
        );
});
