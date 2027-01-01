<?php

use App\Models\SharedTree;

test('the passive tree planner renders with its editing controls', function () {
    $page = visit(route('tree'));

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        // Editable-mode chrome: the importer, the class over the tree and the
        // main point-budget gauge read-out (GGPK-derived 123-point cap).
        ->assertSee('Save & get link')
        ->assertSee('Witch')
        ->assertSee('/123')
        // The point budgets: the main count, the paint segments and
        // the weapon-set counters (24-point cap, shown for set I and II).
        ->assertSee('Weapon set II')
        ->assertSee('/24');
});

test('searching by node name reports matches and stays error-free', function () {
    $page = visit(route('tree'));

    // Wait for the async tree data, then search a name common in the tree.
    $page->assertSee('Choose your class')
        ->click('No ascendancy')
        ->fill('node-search', 'Life')
        ->assertSee('hits')
        ->assertNoJavaScriptErrors();
});

test('a click on a passive takes the path to it, and the saved tree keeps it', function () {
    $page = visit(route('tree'));

    // Enter brings the passive found to the middle of the tree.
    $page->assertSee('0/123')
        ->click('No ascendancy')
        ->fill('node-search', 'Pure Energy')
        ->assertSee('1 hit')
        ->keys('[name="node-search"]', 'Enter')
        ->click('canvas:visible')
        ->assertSee('5/123')
        ->click('Save & get link')
        ->assertSee('Your tree is saved')
        ->assertNoJavaScriptErrors();

    expect(SharedTree::sole()->build->allocation->allocated)
        ->toEqualCanonicalizing([44871, 30346, 29695, 43736, 2254]);
});

/*
 * Characterization snapshot for the tree canvas itself: it pins the rendered
 * scene (node sprites, connections, frames, centre art) so a change inside
 * @poe2-toolkit/tree-react that alters rendering shows up as a visual diff.
 * The canvas paints asynchronously after the sprite atlases decode, so the
 * test waits for the point gauge (data loaded) and a settle beat for the
 * atlas textures to upload before comparing.
 *
 * No snapshot of the search highlight: its rings pulse (animated alpha and
 * radius), so a screenshot of them can never be deterministic. The search
 * behaviour itself is asserted textually above.
 */

test('the default tree view matches its visual snapshot', function () {
    visit(route('tree'))
        ->assertNoJavaScriptErrors()
        ->assertSee('/123')
        ->click('No ascendancy')
        ->wait(3)
        ->assertScreenshotMatches();
});
