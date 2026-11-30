<?php

declare(strict_types=1);

test('the Swap toggle shows the swap weapon set in the same doll cells', function () {
    // This build's import carries Nebuloch as the main weapon and Amor Mandragora (a
    // two-handed talisman) as the swap weapon, with no swap off-hand - so the swap
    // off-hand cell shows the talisman's ghost instead of an empty, labelled slot.
    $code = file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/warrior-lvl100-twice-corrupted-sanctified.txt');

    $page = visit(route('planner.create'));

    $page->click('Import from Path of Building')
        ->fill('code', $code)
        ->click('Import build')
        ->assertNoJavaScriptErrors()
        // The doll shows the primary set by default.
        ->assertPresent('img[alt="Nebuloch"]')
        ->assertNotPresent('img[alt="Amor Mandragora"]')
        ->click('II')
        // Switching to the swap set shows its weapon in the same cell; the
        // two-hander blocks the off-hand, so its empty-slot label never shows.
        ->assertPresent('img[alt="Amor Mandragora"]')
        ->assertNotPresent('img[alt="Nebuloch"]')
        ->assertDontSee('Off-hand (Swap)')
        ->click('I')
        // Switching back restores the primary set.
        ->assertPresent('img[alt="Nebuloch"]')
        ->assertNotPresent('img[alt="Amor Mandragora"]')
        ->assertNoJavaScriptErrors();
});
