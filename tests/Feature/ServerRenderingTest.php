<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Inertia\Ssr\SsrErrorType;
use Inertia\Ssr\SsrRenderFailed;

beforeEach(function () {
    config()->set('inertia.ssr.enabled', true);
    config()->set('inertia.ssr.ensure_bundle_exists', false);
    // A running dev server renders pages itself, under its own address.
    Vite::useHotFile(storage_path('framework/testing/no-dev-server'));
});

test('a page carries the content the render server returns', function () {
    Http::fake(['127.0.0.1:13714/render' => Http::response([
        'head' => [],
        'body' => '<div id="app"><h1>Rendered on the server</h1></div>',
    ])]);

    $this->get('/')->assertOk()->assertSee('<h1>Rendered on the server</h1>', false);

    Http::assertSent(fn (Request $request): bool => $request['component'] === 'welcome');
});

test('a page still loads when the render server is down', function () {
    Http::fake(['127.0.0.1:13714/render' => Http::failedConnection()]);
    Log::shouldReceive('error')->once()->withArgs(fn (string $message): bool => str_contains($message, 'welcome'));

    $this->get('/')->assertOk()->assertSee('<div id="app"></div>', false);
    $this->get('/')->assertOk();
});

test('a failed render is logged without the url, which can carry an edit token', function () {
    Log::shouldReceive('error')->once()->withArgs(
        fn (string $message, array $context = []): bool => ! str_contains($message.json_encode($context), 'secret-token'),
    );

    SsrRenderFailed::dispatch(
        ['component' => 'planner/edit', 'url' => '/build-planner/x/edit?token=secret-token', 'props' => ['editToken' => 'secret-token']],
        'Render crashed',
        SsrErrorType::Unknown,
    );
});
