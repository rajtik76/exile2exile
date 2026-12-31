<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Support\Planner\PlanSchema;
use Illuminate\Support\Str;

/**
 * What an author does with a build from start to end, saved through the real page.
 */
function savedWitch(string $title = 'Saved witch'): BuildPlan
{
    $data = PlanSchema::blank();
    $data['description'] = 'Burns things.';
    $data['build'] = ['className' => 'Witch', 'ascendId' => 'Witch1'];
    $data['sections']['act-1']['gems'] = [
        ...$data['sections']['act-1']['gems'],
        'groups' => [['id' => 'leap', 'gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemLeapSlam']]]],
    ];

    return BuildPlan::create([
        'slug' => Str::random(12),
        'edit_token' => Str::random(64),
        'title' => $title,
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => $data,
    ]);
}

const PLANNED_HELMET = <<<'TEXT'
Item Class: Helmets
Rarity: Magic
Hale Gold Circlet of the Thunder
--------
Energy Shield: 30
--------
Item Level: 50
--------
+15 to maximum Life
+20% to Lightning Resistance
--------
Corrupted
TEXT;

test('a build made from a class with an item from the game is saved and shown to a reader', function () {
    $page = visit(route('planner.create'));

    $page->click('button[aria-pressed]:has-text("Witch")')
        ->click('button:has-text("Infernalist")')
        ->fill('[aria-label="Build name"]', 'Journey witch')
        ->click('Add a description')
        ->fill('textarea[placeholder^="What is this build about"]', 'Burns things.')
        ->click('Done')
        ->click('button[aria-label="Helm1"]')
        ->click('Paste from game')
        ->fill('textarea[placeholder^="Copy an item in the game"]', PLANNED_HELMET)
        ->click('Use this item')
        ->assertSee('Lightning Resistance')
        ->click('Done')
        ->click('Save & get link')
        ->assertSee('Your build is saved')
        ->click('Got it')
        ->assertSee('Save changes')
        ->assertNoJavaScriptErrors();

    $plan = BuildPlan::sole();

    expect($plan->title)->toBe('Journey witch')
        ->and($plan->data['build']['className'])->toBe('Witch')
        ->and($plan->data['sections']['act-1']['items']['slots']['helmet']['base']['id'])->toBe('Metadata/Items/Armours/Helmets/FourHelmetInt6');

    visit(route('planner.show', ['plan' => $plan->slug]))
        ->assertSee('Journey witch')
        ->assertPresent('[data-slot="Helm1"] button[aria-label="Gold Circlet"]')
        ->assertNoJavaScriptErrors();
});

test('a saved build opens with its token and keeps the changes made to it', function () {
    $plan = savedWitch();

    visit(route('planner.edit', ['plan' => $plan->slug]))
        ->assertSee('Unlock to edit')
        ->fill('token', $plan->edit_token)
        ->click('Unlock')
        ->assertValue('[aria-label="Build name"]', 'Saved witch')
        ->fill('[aria-label="Build name"]', 'Renamed witch')
        // A save drops the draft, which is written a moment after the last change.
        ->assertScript('Object.values(localStorage).some((value) => value.includes("Renamed witch"))')
        ->click('Save changes')
        ->assertScript('Object.values(localStorage).some((value) => value.includes("Renamed witch"))', false)
        ->assertNoJavaScriptErrors();

    expect($plan->refresh()->title)->toBe('Renamed witch');
});

test('a build is deleted only with its token', function () {
    $plan = savedWitch();

    $page = visit(route('planner.edit', ['plan' => $plan->slug, 'token' => $plan->edit_token]));

    $page->click('Delete build')
        ->assertSee('Delete this build?')
        ->assertButtonDisabled('Delete for good')
        ->fill('[role="alertdialog"] input', $plan->edit_token);

    // The browser's own confirm would be dismissed.
    $page->script('window.confirm = () => true');

    $page->click('Delete for good')
        ->assertSee('Choose your class')
        ->assertNoJavaScriptErrors();

    expect(BuildPlan::count())->toBe(0);
});

test('an unsaved build is still there after a refresh', function () {
    visit(route('planner.create'))
        ->click('button[aria-pressed]:has-text("Witch")')
        ->click('button:has-text("Infernalist")')
        ->fill('[aria-label="Build name"]', 'Unsaved witch')
        // The draft is written a moment after the last change.
        ->assertScript('Object.values(localStorage).some((value) => value.includes("Unsaved witch"))')
        ->refresh()
        ->assertValue('[aria-label="Build name"]', 'Unsaved witch')
        ->assertDontSee('Choose your class')
        ->assertNoJavaScriptErrors();
});

test('an exported build comes back from its Path of Building code', function () {
    $plan = savedWitch();
    $code = '[aria-label="Path of Building code"]';

    $page = visit(route('planner.edit', ['plan' => $plan->slug, 'token' => $plan->edit_token]))
        ->fill('label:has-text("Character level") input', '42')
        ->click('PoB code')
        ->assertSee('Export to Path of Building')
        ->assertButtonEnabled('Copy code');

    $exported = $page->value($code);

    visit(route('planner.create'))
        ->click('Import from Path of Building')
        ->fill('code', $exported)
        ->click('Import build')
        ->assertSee('Infernalist')
        ->assertPresent('.poe2-skillpanel button[aria-label="Leap Slam"]')
        ->assertValue('label:has-text("Character level") input', '42')
        ->assertNoJavaScriptErrors();
});
