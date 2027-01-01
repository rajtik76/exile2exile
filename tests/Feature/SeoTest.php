<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;

test('robots.txt is served as plain text and carries the configured app url', function () {
    config()->set('app.url', 'https://exile.test');

    $response = $this->get('/robots.txt');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/plain');
    $response->assertSee('https://exile.test', false);
    $response->assertSee('User-agent: *', false);
});

test('every page carries a large link-preview image', function () {
    $response = $this->get('/');

    $response->assertOk();
    $response->assertSee('<meta property="og:image" content="'.asset('og-image.png').'">', false);
    $response->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
    expect(public_path('og-image.png'))->toBeFile();
});

test('llms.txt lists the tools via route-derived urls and drops build-compare', function () {
    $response = $this->get('/llms.txt');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/plain');
    // Internal links come from named routes, so they always carry the app's own host.
    $response->assertSee(route('planner.create'), false);
    $response->assertSee(route('tree'), false);
    $response->assertSee(route('patch-webhook'), false);
    // Both GitHub repos are listed: the app itself and the toolkit packages.
    $response->assertSee('https://github.com/rajtik76/exile2exile', false);
    // The @ in the toolkit link survives Blade escaping.
    $response->assertSee('@poe2-toolkit on GitHub', false);
    // The removed build-compare tool must not reappear.
    $response->assertDontSee('Build compare', false);
});

test('a static page carries its own title, description and a canonical url on the app host', function () {
    config()->set('app.url', 'https://exile.test');

    $response = $this->get('http://other-domain.test/tree');

    $response->assertOk();
    $response->assertSee('>PoE2 Passive Skill Tree - Exile to Exile</title>', false);
    $response->assertSee('<meta name="description" content="'.e(config('seo.pages.tree.description')).'">', false);
    $response->assertSee('<link rel="canonical" href="https://exile.test/tree">', false);
    $response->assertSee('<meta property="og:url" content="https://exile.test/tree">', false);
    $response->assertDontSee('noindex', false);
});

test('the Atlas tree page carries its own title and description', function () {
    config()->set('app.url', 'https://exile.test');

    $this->get('/atlas-tree')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('atlas'))
        ->assertSee('>PoE2 Atlas Tree Planner - Exile to Exile</title>', false)
        ->assertSee('<meta name="description" content="'.e(config('seo.pages.atlas.description')).'">', false)
        ->assertSee('<link rel="canonical" href="https://exile.test/atlas-tree">', false)
        ->assertDontSee('noindex', false);
    $this->get('/sitemap.xml')->assertSee('<loc>https://exile.test/atlas-tree</loc>', false);
    $this->get('/llms.txt')->assertSee(route('atlas'), false);
});

test("the what's new page is served with its own title", function () {
    $this->get(route('news'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('news'))
        ->assertSee('>'.e("What's new").' - Exile to Exile</title>', false);
});

test('editor pages are kept out of search results', function () {
    Route::get('seo-demo', fn () => Inertia::render('welcome'))->middleware('web')->name('demo.edit');

    $this->get('/seo-demo')->assertSee('<meta name="robots" content="noindex">', false);
});

test('the sitemap lists every static page on the app host', function () {
    config()->set('app.url', 'https://exile.test');

    $response = $this->get('/sitemap.xml');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/xml');
    expect(substr_count($response->getContent(), '<loc>'))->toBe(count(config('seo.pages')));
    $response->assertSee('<loc>https://exile.test/</loc>', false);
    $response->assertSee('<loc>https://exile.test/build-planner</loc>', false);
    $this->get('/robots.txt')->assertSee('Sitemap: https://exile.test/sitemap.xml', false);
});
