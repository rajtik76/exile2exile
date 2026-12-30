<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

function importedFixture(string $name = 'witch-lvl80-runes-of-aldur-league'): string
{
    return trim((string) file_get_contents(dirname(__DIR__, 2)."/resources/pob/poe2/{$name}.txt"));
}

function importAndSave(string $input): TestResponse
{
    $imported = test()->postJson(route('planner.import'), ['code' => $input])->assertOk();

    return test()->post(route('planner.store'), importedPayload($imported))->assertSessionHasNoErrors();
}

/** @return array<string, mixed> */
function importedPayload(TestResponse $imported): array
{
    return [
        'title' => $imported->json('title'),
        ...$imported->json('plan'),
        'importId' => $imported->json('importId'),
    ];
}

test('the code is stored once the imported build is saved, not sent back before', function () {
    $this->freezeSecond();
    $code = importedFixture();
    $imported = $this->postJson(route('planner.import'), ['code' => $code])->assertOk();

    expect($imported->getContent())->not->toContain($code)
        ->and(BuildPlan::count())->toBe(0);

    $importedAt = now();
    $this->travel(2)->days();
    $this->post(route('planner.store'), importedPayload($imported))->assertSessionHasNoErrors();

    expect(BuildPlan::sole()->imported_code)->toBe($code)
        ->and(BuildPlan::sole()->imported_at->equalTo($importedAt))->toBeTrue();
});

test('a pobb.in link is stored as the code it led to', function () {
    Http::fake(['pobb.in/*' => Http::response(importedFixture())]);

    importAndSave('https://pobb.in/abc123');

    expect(BuildPlan::sole()->imported_code)->toBe(importedFixture());
});

test('a code not saved within a week is gone, and the build saves without it', function () {
    $imported = $this->postJson(route('planner.import'), ['code' => importedFixture()])->assertOk();

    $this->travel(8)->days();
    $this->post(route('planner.store'), importedPayload($imported))->assertSessionHasNoErrors();

    expect(BuildPlan::sole()->imported_code)->toBeNull()
        ->and(BuildPlan::sole()->imported_at)->toBeNull();
});

test('an edit keeps the code, another import replaces it', function () {
    importAndSave(importedFixture());
    $plan = BuildPlan::sole();
    $edit = ['title' => 'Mine', 'description' => 'Changed', 'mode' => $plan->data['mode'], 'tabs' => $plan->data['tabs']];

    $this->put(route('planner.update', $plan), $edit)->assertSessionHasNoErrors();

    expect($plan->refresh()->title)->toBe('Mine')
        ->and($plan->imported_code)->toBe(importedFixture());

    $other = array_column(json_decode((string) file_get_contents(__DIR__.'/../Fixtures/pob-loadouts/cases.json'), true), 'code', 'name')['same titles'];
    $imported = $this->postJson(route('planner.import'), ['code' => $other])->assertOk();
    $this->put(route('planner.update', $plan), importedPayload($imported))->assertSessionHasNoErrors();

    expect($plan->refresh()->imported_code)->toBe(trim($other));
});

test('a build saved from an import no longer held loses the code of the one before', function () {
    importAndSave(importedFixture());
    $plan = BuildPlan::sole();
    $same = importedPayload($this->postJson(route('planner.import'), ['code' => importedFixture()])->assertOk());

    $this->travel(8)->days();
    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])->put(route('planner.update', $plan), $same)->assertSessionHasNoErrors();

    expect($plan->refresh()->imported_code)->toBe(importedFixture());

    $this->put(route('planner.update', $plan), ['importId' => str_repeat('0', 64)] + $same)->assertSessionHasNoErrors();

    expect($plan->refresh()->imported_code)->toBeNull()
        ->and($plan->imported_at)->toBeNull();
});

test('a Config of empty and spaced texts is saved as it was imported', function () {
    $payload = importedPayload($this->postJson(route('planner.import'), ['code' => importedFixture()])->assertOk());
    $config = ['inputs' => ['customName' => ''], 'placeholders' => ['enemy' => ' x '], 'modifiers' => [['title' => '', 'enabled' => true, 'text' => '']]];
    $payload['sections']['single']['config'] = $config;

    $this->postJson(route('planner.store'), $payload)->assertRedirect();

    expect(BuildPlan::sole()->data['sections']['single']['config'])->toEqual($config);
});

test('no page of the build and no export sends the code', function () {
    importAndSave(importedFixture());
    $plan = BuildPlan::sole();

    foreach (['planner.show', 'planner.edit', 'planner.markdown', 'planner.pob'] as $route) {
        $content = (string) $this->get(route($route, $plan))->assertOk()->getContent();

        expect($content)->not->toContain($plan->imported_code)
            ->and($content)->not->toContain('imported_code');
    }

    expect($plan->toArray())->not->toHaveKeys(['imported_code', 'imported_at']);
});

test('the code goes with the build when it is deleted', function () {
    importAndSave(importedFixture());
    $plan = BuildPlan::sole();

    $this->delete(route('planner.destroy', $plan), ['token' => $plan->edit_token])->assertRedirect();

    $this->assertDatabaseMissing('build_plans', ['imported_code' => importedFixture()]);
});
