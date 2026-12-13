<?php

/**
 * Every class/ascendancy, written out by hand (not derived from the catalog) so
 * the test pins the portrait mapping rather than mirroring it.
 *
 * @return list<array{0: string, 1: ?string}> [class, ascendancy]
 */
function portraitExpectations(): array
{
    return [
        ['warrior', null],
        ['warrior', 'Titan'],
        ['warrior', 'Warbringer'],
        ['warrior', 'Smith of Kitava'],

        ['witch', null],
        ['witch', 'Infernalist'],
        ['witch', 'Blood Mage'],
        ['witch', 'Lich'],
        ['witch', 'Abyssal Lich'],

        ['ranger', null],
        ['ranger', 'Deadeye'],
        ['ranger', 'Pathfinder'],

        ['sorceress', null],
        ['sorceress', 'Stormweaver'],
        ['sorceress', 'Chronomancer'],
        ['sorceress', 'Disciple of Varashta'],

        ['huntress', null],
        ['huntress', 'Amazon'],
        ['huntress', 'Spirit Walker'],
        ['huntress', 'Ritualist'],

        ['mercenary', null],
        ['mercenary', 'Tactician'],
        ['mercenary', 'Witchhunter'],
        ['mercenary', 'Gemling Legionnaire'],

        ['monk', null],
        ['monk', 'Martial Artist'],
        ['monk', 'Invoker'],
        ['monk', 'Acolyte of Chayula'],

        ['druid', null],
        ['druid', 'Oracle'],
        ['druid', 'Shaman'],
    ];
}

test('every class and ascendancy portrait maps to its own image', function () {
    $page = visit(route('test.class-portraits'));

    // The harness exposes __portrait once the class catalog has loaded and the grid shows.
    $page->assertSee('Titan')->assertNoJavaScriptErrors()->assertNoConsoleLogs();

    // Each portrait is its own GGPK image: centre/portrait-<class> for the base
    // class, centre/ascendancy-<slug> for an ascendancy.
    foreach (portraitExpectations() as [$class, $ascendancy]) {
        $arg = $ascendancy === null ? 'null' : "'{$ascendancy}'";
        $file = $ascendancy === null
            ? "portrait-{$class}"
            : 'ascendancy-'.trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascendancy)), '-');

        expect($page->script("window.__portrait('{$class}', {$arg})"))->toContain("centre/{$file}");
    }
});

test('the class portrait sheet matches its visual snapshot', function () {
    // The page preloads ~30 individual 1500² portrait webps and only renders the
    // grid (with its captions) once they're decoded, so waiting for a caption
    // guarantees everything is painted before the screenshot - avoids the
    // parallel-run flakiness a fixed wait still left.
    visit(route('test.class-portraits'))
        ->assertNoJavaScriptErrors()
        ->assertSee('Titan')
        ->assertScreenshotMatches();
});
