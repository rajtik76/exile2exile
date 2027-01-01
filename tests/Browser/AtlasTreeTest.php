<?php

test('a search over the Atlas trees leads to a node, and a click takes the path to it', function () {
    $page = visit(route('atlas'));

    // Enter brings the passive found to the middle of its tree.
    $page->assertSee('0/75')
        ->fill('node-search', 'Grass Mastery')
        ->keys('[name="node-search"]', 'Enter')
        ->click('canvas:visible')
        ->assertSee('10/75')
        ->assertSee('Selected option can be reallocated at any time')
        ->assertNoJavaScriptErrors();
})->skip(fn () => ! is_file(public_path('tree/current/atlas-tree/data.json')), 'The data has no Atlas tree yet.');
