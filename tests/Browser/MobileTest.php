<?php

declare(strict_types=1);

use App\Models\SharedTree;

/** From the Witch's start, by skill id. */
const PATH_TO_PURE_ENERGY = [44871, 30346, 29695, 43736, 2254];

/** Whether the page is no wider than the screen, so it does not slide sideways. */
const FITS_THE_SCREEN = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';

test('a phone imports a build and opens an item of it', function () {
    $code = file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/witch-lvl80-runes-of-aldur-league.txt');

    $page = visit(route('planner.create'))->on()->mobile();

    $page->assertScript(FITS_THE_SCREEN)
        ->click('Import from Path of Building')
        ->fill('code', $code)
        ->click('Import build')
        ->assertSee('Save & get link')
        ->assertScript(FITS_THE_SCREEN)
        ->click('[data-slot="Amulet1"] button.poe2-paperdoll-item')
        ->assertSee('Clear slot')
        ->assertScript(FITS_THE_SCREEN)
        ->assertNoJavaScriptErrors();
});

test('a tap on a passive shows it, and its button takes the path to it', function () {
    $page = visit(route('tree'))->on()->mobile();

    // Enter brings the passive found to the middle of the tree.
    $page->assertPresent('canvas:visible')
        ->click('No ascendancy')
        ->click('[aria-label="Search the tree"]')
        ->fill('node-search', 'Pure Energy')
        ->keys('[name="node-search"]', 'Enter')
        ->click('canvas:visible')
        ->assertSee('30% increased maximum Energy Shield')
        ->click('Allocate')
        ->click('[aria-label="More for this tree"]')
        ->click('[role="menuitem"]:has-text("Save & get link")')
        ->assertSee('Your tree is saved')
        ->assertNoJavaScriptErrors();

    expect(SharedTree::sole()->build->allocation->allocated)->toEqualCanonicalizing(PATH_TO_PURE_ENERGY);
});
