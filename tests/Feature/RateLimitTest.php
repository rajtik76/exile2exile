<?php

use Illuminate\Support\Facades\Route;

test('looking up gems does not use up the saves', function () {
    foreach (range(1, 11) as $ignored) {
        $this->getJson(route('planner.references', ['q' => 'fire']))->assertOk();
    }

    $this->postJson(route('planner.store'))->assertUnprocessable();
});

test('every rate limit names its counter', function () {
    $unnamed = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => collect($route->gatherMiddleware())
            ->contains(fn ($middleware): bool => is_string($middleware) && preg_match('/^throttle:\d+,\d+$/', $middleware) === 1))
        ->map(fn ($route): string => $route->uri());

    expect($unnamed->values()->all())->toBe([]);
});
