<?php

use App\Pob\Decoding\BuildDecoder;
use App\Pob\Reference\BuildReference;
use App\Pob\Validation\BuildValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\SentrySdk;

test('reported exceptions are forwarded to Sentry without personal data', function () {
    $events = [];
    SentrySdk::getCurrentHub()->bindClient(ClientBuilder::create([
        'dsn' => 'https://public@bugsink.example/1',
        'before_send' => function (Event $event) use (&$events): ?Event {
            $events[] = $event;

            return null;
        },
    ])->getClient());

    report(new RuntimeException('Build import failed'));

    expect($events)->toHaveCount(1)
        ->and($events[0]->getExceptions()[0]->getValue())->toBe('Build import failed')
        ->and(SentrySdk::getCurrentHub()->getClient()?->getOptions()->shouldSendDefaultPii())->toBeFalse();
});

/**
 * Catches what is sent to the error tracker, with the log channels production runs with.
 *
 * @return ArrayObject<int, string> the messages sent so far
 */
function trackedErrors(): ArrayObject
{
    $sent = new ArrayObject;
    SentrySdk::getCurrentHub()->bindClient(ClientBuilder::create([
        'dsn' => 'https://public@bugsink.example/1',
        'before_send' => function (Event $event) use ($sent): ?Event {
            $sent->append(($event->getExceptions()[0] ?? null)?->getValue() ?? $event->getMessage());

            return null;
        },
    ])->getClient());
    config(['logging.default' => 'stack', 'logging.channels.stack.channels' => ['null', 'sentry']]);
    Log::forgetChannel('stack');

    return $sent;
}

test('an error told to the log reaches the tracker, a warning does not', function () {
    $sent = trackedErrors();

    Log::warning('Somebody else is down');
    Log::error('No game data was prepared');

    expect($sent->getArrayCopy())->toBe(['No game data was prepared']);
});

test('a reported exception reaches the tracker once, though it is logged too', function () {
    $sent = trackedErrors();

    report(new RuntimeException('Build import failed'));

    expect($sent->getArrayCopy())->toBe(['Build import failed']);
});

test('the same fault over and over is reported a few times only', function () {
    $sent = trackedErrors();

    foreach (range(1, 30) as $ignored) {
        report(new RuntimeException('Every visit runs into this'));
    }

    report(new RuntimeException('Another one'));

    expect($sent)->toHaveCount(11)
        ->and($sent[10])->toBe('Another one');
});

test('a fault of the importer is reported, a bad code is not', function () {
    $sent = trackedErrors();
    $validate = fn (Throwable $thrown): array => new BuildValidator(
        Mockery::mock(BuildDecoder::class, ['import' => null])->shouldReceive('import')->andThrow($thrown)->getMock(),
        Mockery::mock(BuildReference::class),
    )->validate('code')->errors;

    expect($validate(new InvalidArgumentException('PoB code is not valid base64.')))->toHaveCount(1)
        ->and($sent)->toHaveCount(0)
        ->and($validate(new TypeError('A bug of ours')))->toHaveCount(1)
        ->and($sent->getArrayCopy())->toBe(['A bug of ours']);
});

test('pobb.in not answering is a message to the visitor, not an error', function () {
    $sent = trackedErrors();
    Http::fake(fn () => throw new ConnectionException('timed out'));

    $this->postJson(route('planner.import'), ['code' => 'https://pobb.in/abcdef'])
        ->assertInvalid(['code' => 'could not be fetched']);

    expect($sent)->toHaveCount(0);
});

test('GitHub down while the NeverSink filters sync is not an error', function () {
    $sent = trackedErrors();
    Http::fake(['*' => Http::response('', 503)]);

    $this->artisan('poe2:sync-neversink')->assertFailed();

    expect($sent)->toHaveCount(0);
});

test('a log that cannot be written does not break what it is about', function () {
    config([
        'logging.default' => 'stack',
        'logging.channels.stack.channels' => ['daily'],
        'logging.channels.daily.path' => '/dev/null/laravel.log',
    ]);
    Log::forgetChannel('stack');
    Log::forgetChannel('daily');

    Log::error('Nowhere to write');
})->throwsNoExceptions();
