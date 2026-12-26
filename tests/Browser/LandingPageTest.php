<?php

test('the landing signpost renders the kit and its tools', function () {
    $page = visit(route('home'));

    $page->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs()
        // identity
        ->assertSee('Exile to Exile')
        // the tools
        ->assertSee('Tree planner')
        ->assertSee('Build planner')
        ->assertSee('Patch alerts')
        // the build planner's import and loot filter
        ->assertSee('Bring your build from Path of Building')
        ->assertSee('And get a loot filter made for it')
        ->assertSee('Source')
        // shared footer with the trademark disclaimer
        ->assertSee('Not affiliated with Grinding Gear Games');
});
