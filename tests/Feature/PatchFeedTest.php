<?php

use App\Models\PatchRelease;

/**
 * @return list<string>
 */
function feedTitles(string $xml): array
{
    $titles = [];

    foreach (simplexml_load_string($xml)->channel->item as $item) {
        $titles[] = (string) $item->title;
    }

    return $titles;
}

test('the feed lists the detected patches newest first, with the time each was seen', function () {
    config()->set('app.url', 'https://exile.test');

    $this->travelTo('2026-12-11 18:00:00', fn () => PatchRelease::create(['version' => '1.0.0.2']));
    $this->travelTo('2026-12-20 09:30:00', fn () => PatchRelease::create(['version' => '1.0.1.2.2']));

    $response = $this->get(route('patches.feed'))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/rss+xml');
    expect(feedTitles($response->getContent()))->toBe([
        'Path of Exile 2 patch 1.0.1.2.2',
        'Path of Exile 2 patch 1.0.0.2',
    ]);

    $channel = simplexml_load_string($response->getContent())->channel;

    expect((string) $channel->link)->toBe('https://exile.test/patch-webhook')
        ->and((string) $channel->item[0]->pubDate)->toBe('Sun, 20 Dec 2026 09:30:00 +0000')
        ->and((string) $channel->item[0]->guid)->toBe('poe2-patch-1.0.1.2.2');
});

test('the feed stays valid before the first patch is detected', function () {
    $response = $this->get(route('patches.feed'))->assertOk();

    expect(feedTitles($response->getContent()))->toBe([]);
});

test('the feed holds only the twenty newest patches', function () {
    foreach (range(1, 21) as $build) {
        PatchRelease::create(['version' => "1.0.{$build}"]);
    }

    $titles = feedTitles($this->get(route('patches.feed'))->getContent());

    expect($titles)->toHaveCount(20)
        ->and($titles[0])->toBe('Path of Exile 2 patch 1.0.21')
        ->and($titles)->not->toContain('Path of Exile 2 patch 1.0.1');
});

test('a reader gets no cookies and a 304 while nothing changed', function () {
    PatchRelease::create(['version' => '1.0.0.2']);

    $first = $this->get(route('patches.feed'));

    expect($first->headers->getCookies())->toBe([]);

    $this->get(route('patches.feed'), ['If-None-Match' => $first->headers->get('ETag')])
        ->assertStatus(304);
});

test('the patches page announces the feed to readers and other pages do not', function () {
    config()->set('app.url', 'https://exile.test');

    $link = '<link rel="alternate" type="application/rss+xml" href="https://exile.test/patches.rss"';

    $this->get(route('patch-webhook'))->assertSee($link, false);
    $this->get(route('credits'))->assertDontSee($link, false);
});
