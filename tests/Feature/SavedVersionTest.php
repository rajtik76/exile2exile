<?php

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Support\Planner\PlanSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

/*
 * The editors tell a draft made from an older copy by the saved version they are served.
 */

dataset('saved builds', [
    'a build plan' => [
        fn (): BuildPlan => BuildPlan::create([
            'slug' => 'versionedPlan',
            'edit_token' => str_repeat('a', 64),
            'title' => 'My build',
            'schema_version' => PlanSchema::CURRENT_VERSION,
            'data' => PlanSchema::blank(),
        ]),
        'planner.edit',
        'data',
        [...PlanSchema::blank(), 'description' => 'Migrated'],
    ],
    'a passive tree' => [
        fn (): SharedTree => SharedTree::create([
            'slug' => 'versionedTree',
            'edit_token' => str_repeat('a', 64),
            'build' => ['className' => 'Witch', 'allocated' => [4, 16]],
        ]),
        'shared.edit',
        'build',
        ['className' => 'Witch', 'allocated' => [4, 16, 30]],
    ],
]);

test('the editor gets a new saved version when a migration changes the content, not when it is viewed', function (Model $saved, string $route, string $column, array $migrated) {
    $versionServed = function () use ($saved, $route): string {
        $version = '';

        $this->withSession([$saved->unlockSessionKey() => $saved->edit_token])
            ->get(route($route, $saved->slug))
            ->assertOk()
            ->assertInertia(function (AssertableInertia $page) use (&$version): void {
                $version = $page->toArray()['props']['savedVersion'];
            });

        return $version;
    };

    $before = $versionServed();

    $saved->forceFill(['last_viewed_at' => now()->addDay()])->saveQuietly();
    expect($versionServed())->toBe($before);

    DB::table($saved->getTable())->where('id', $saved->id)->update([$column => json_encode($migrated)]);
    expect($versionServed())->not->toBe($before);
})->with('saved builds');

test('renaming a plan gives it a new saved version', function () {
    $plan = BuildPlan::create([
        'slug' => 'renamedPlan',
        'edit_token' => str_repeat('a', 64),
        'title' => 'My build',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::blank(),
    ]);
    $before = $plan->savedVersion();

    $plan->update(['title' => 'Another name']);

    expect($plan->fresh()?->savedVersion())->toBe($plan->savedVersion())->not->toBe($before);
});
