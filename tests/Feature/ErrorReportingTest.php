<?php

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
