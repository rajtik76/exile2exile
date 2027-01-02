<?php

use App\Support\PageDrawFailed;
use Illuminate\Support\Facades\Exceptions;

/** @return array<string, mixed> */
function clientError(array $overrides = []): array
{
    return [
        'part' => 'passive tree',
        'message' => 'TypeError: no node',
        'stack' => 'at buildScene',
        'componentStack' => 'at PassiveTreeView',
        'component' => 'planner/show',
        'path' => '/build-planner/abc',
        'patch' => '1.0.1.2',
        ...$overrides,
    ];
}

beforeEach(fn () => Exceptions::fake());

test('an error of drawing a page is reported with its build, part and patch', function () {
    $this->postJson(route('client-errors.store'), clientError())->assertNoContent();

    Exceptions::assertReported(fn (PageDrawFailed $failure): bool => $failure->getMessage() === 'Drawing failed (passive tree): TypeError: no node'
        && $failure->context() === [
            'path' => '/build-planner/abc',
            'component' => 'planner/show',
            'patch' => '1.0.1.2',
            'stack' => 'at buildScene',
            'componentStack' => 'at PassiveTreeView',
        ]);
});

test('the same error of a page is reported once, that of another page again', function () {
    $this->postJson(route('client-errors.store'), clientError())->assertNoContent();
    $this->postJson(route('client-errors.store'), clientError())->assertNoContent();

    Exceptions::assertReportedCount(1);

    $this->postJson(route('client-errors.store'), clientError(['path' => '/t/abc']))->assertNoContent();

    Exceptions::assertReportedCount(2);
});

test('an error of a crawler is not reported', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; ExaSearchBot/1.0; +https://crawler.exa.ai/)')
        ->postJson(route('client-errors.store'), clientError())
        ->assertNoContent();

    Exceptions::assertNothingReported();
});

test('only what a page sends is taken', function (array $overrides, string $field) {
    $this->postJson(route('client-errors.store'), clientError($overrides))
        ->assertJsonValidationErrorFor($field);

    Exceptions::assertNothingReported();
})->with([
    'no part' => [['part' => null], 'part'],
    'no message' => [['message' => null], 'message'],
    'a message too long' => [['message' => str_repeat('a', 1001)], 'message'],
    'a path with a query' => [['path' => '/tree?from=abc'], 'path'],
    'another site' => [['path' => 'https://example.com/'], 'path'],
    'no patch number' => [['patch' => 'latest'], 'patch'],
]);

test('reports and the other limited requests do not use up each other', function () {
    foreach (range(1, 20) as $number) {
        $this->postJson(route('client-errors.store'), clientError(['message' => "Error {$number}"]))->assertNoContent();
    }

    $this->postJson(route('client-errors.store'), clientError())->assertTooManyRequests();
    $this->postJson(route('planner.store'))->assertUnprocessable();
});
