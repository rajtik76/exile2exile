<?php

declare(strict_types=1);

use App\Models\BuildPlan;

function witchImportCode(): string
{
    return file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/witch-lvl80-runes-of-aldur-league.txt');
}

test('importing a PoB build returns the mapped plan without saving anything', function () {
    $response = $this->postJson(route('planner.import'), ['code' => witchImportCode()]);

    $response->assertOk()
        ->assertJsonPath('title', 'Lich · Level 80')
        ->assertJsonPath('plan.mode', 'single')
        // Lich is the witch fixture's ascendancy; stored as the live tree id.
        ->assertJsonPath('plan.build', ['className' => 'Witch', 'ascendId' => 'Witch3']);

    // An import is throwaway: it never leaves a row behind (only saving does).
    expect(BuildPlan::count())->toBe(0);
});

test('the imported plan carries the tree, gems and equipment', function () {
    $single = $this->postJson(route('planner.import'), ['code' => witchImportCode()])
        ->json('plan.sections.single');

    expect($single['tree']['allocation']['allocated'])->toHaveCount(111)
        ->and($single['gems']['groups'])->not->toBeEmpty()
        ->and($single['items']['slots'])->toHaveKey('belt');
});

test('an unresolvable code is rejected without creating a plan', function () {
    $this->from(route('planner.create'))
        ->post(route('planner.import'), ['code' => 'not-a-real-pob-code'])
        ->assertInvalid('code');

    expect(BuildPlan::count())->toBe(0);
});

test('a missing code is a validation error', function () {
    $this->from(route('planner.create'))
        ->post(route('planner.import'), [])
        ->assertInvalid('code');

    expect(BuildPlan::count())->toBe(0);
});

test('an export with more loadouts comes in as phases that can be saved', function () {
    $cases = array_column(json_decode((string) file_get_contents(__DIR__.'/../Fixtures/pob-loadouts/cases.json'), true), 'code', 'name');

    $imported = $this->postJson(route('planner.import'), ['code' => $cases['same titles']])
        ->assertOk()
        ->assertJsonPath('plan.mode', 'phases')
        ->assertJsonPath('leftOut', []);

    expect(array_column($imported->json('plan.tabs'), 'label'))->toBe(['Act 1', 'Act 2', 'Mapping']);

    $this->post(route('planner.store'), ['title' => $imported->json('title'), ...$imported->json('plan')])
        ->assertSessionHasNoErrors();

    expect(array_column(BuildPlan::sole()->data['tabs'], 'label'))->toBe(['Act 1', 'Act 2', 'Mapping']);
});

/**
 * A phase of an imported plan as "label: passives, gem groups, the slots checked it has".
 *
 * @param  array<string, mixed>  $plan
 * @return list<string>
 */
function phasesOf(array $plan): array
{
    return array_map(function (array $tab) use ($plan): string {
        $section = $plan['sections'][$plan['mode'] === 'single' ? 'single' : $tab['id']];
        $worn = array_intersect(['helmet', 'body'], array_keys($section['items']['slots']));

        return sprintf(
            '%s: %d, %d, %s',
            $tab['label'],
            count($section['tree']['allocation']['allocated']),
            count($section['gems']['groups']),
            implode('+', $worn),
        );
    }, $plan['tabs']);
}

test('builds with loadouts made in Path of Building import and save', function (string $name, array $phases, array $leftOut) {
    $codes = array_column(json_decode((string) file_get_contents(__DIR__.'/../Fixtures/pob-loadouts/app-exports.json'), true), 'code', 'name');

    $imported = $this->postJson(route('planner.import'), ['code' => $codes[$name]])->assertOk();

    expect(phasesOf($imported->json('plan')))->toBe($phases)
        ->and($imported->json('leftOut'))->toBe($leftOut);

    $this->post(route('planner.store'), ['title' => $imported->json('title'), ...$imported->json('plan')])
        ->assertSessionHasNoErrors();

    expect(BuildPlan::count())->toBe(1);
})->with([
    ['same titles', ['Act 1: 79, 8, helmet+body', 'Act 2: 51, 7, body', 'Act 3: 59, 8, helmet'], []],
    ['one item and skill set for three trees', ['Endgame: 124, 9, helmet+body', 'Leveling: 39, 9, helmet+body', 'Mapping: 83, 9, helmet+body'], []],
    ['identifiers, two trees sharing a skill set', ['Act 1: 79, 7, helmet+body', 'Act 2: 51, 7, body', 'Act 3: 59, 8, helmet'], []],
    ['another class and a tree without sets', ['Act I: 79, 8, helmet+body'], [
        'Tree "Strom bez sady": no item set and skill set belong to it',
        'Loadout "Ranger start": another class or ascendancy',
    ]],
    ['more loadouts than phases', [
        ...array_map(static fn (int $n): string => "Tab 0{$n}: 79, 8, helmet+body", range(1, 9)),
        'Tab 12 - velmi dlouhy nazev zalozky ktery ma vic nez sedesat: 79, 8, helmet+body',
    ], [
        'Loadout "Tab 10": a build has at most 10 phases of its own',
        'Loadout "Tab 11": a build has at most 10 phases of its own',
    ]],
]);
