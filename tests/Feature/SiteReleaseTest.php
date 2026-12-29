<?php

declare(strict_types=1);

use App\Support\SiteRelease;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const DEPLOYED = '68f0bd7a1b2c3d4e5f60718293a4b5c6d7e8f901';

beforeEach(function () {
    config()->set('app.commit', DEPLOYED);
    config()->set('services.github.repository', 'owner/site');
    config()->set('services.github.token', '');
});

function githubTag(string $name, string $commit): array
{
    return ['name' => $name, 'commit' => ['sha' => $commit]];
}

test('the footer gets the release of the deployed commit, asked for once', function () {
    Http::fake(['api.github.com/repos/owner/site/tags*' => Http::response([githubTag('v1.22.0', str_repeat('a', 40)), githubTag('nightly', DEPLOYED), githubTag('v1.23.0', DEPLOYED)])]);

    $this->artisan('site:look-up-release')->assertSuccessful();
    $this->artisan('site:look-up-release')->assertSuccessful();

    Http::assertSentCount(1);
    $this->get('/credits')->assertInertia(fn ($page) => $page->where('siteRelease', ['label' => 'v1.23.0', 'url' => 'https://github.com/owner/site/releases/tag/v1.23.0']));
});

test('a commit is shown until its tag is made', function () {
    Http::fakeSequence('api.github.com/*')->push([])->push([githubTag('v1.23.0', DEPLOYED)]);
    $commit = ['label' => '68f0bd7', 'url' => 'https://github.com/owner/site/commit/'.DEPLOYED];

    expect(app(SiteRelease::class)->current())->toBe($commit);
    $this->artisan('site:look-up-release')->assertSuccessful();
    expect(app(SiteRelease::class)->current())->toBe($commit);
    $this->artisan('site:look-up-release')->assertSuccessful();
    expect(app(SiteRelease::class)->current()['label'])->toBe('v1.23.0');
});

test('a tag past the first page is found', function () {
    Http::fakeSequence('api.github.com/*')
        ->push(array_fill(0, 100, githubTag('v0.1.0', str_repeat('a', 40))))
        ->push([githubTag('v1.23.0', DEPLOYED)]);

    $this->artisan('site:look-up-release')->assertSuccessful();

    expect(app(SiteRelease::class)->current()['label'])->toBe('v1.23.0');
});

test('GitHub not answering leaves the commit and is only a warning', function (Closure $answer) {
    Log::spy();
    Http::fake(['api.github.com/*' => $answer()]);

    $this->artisan('site:look-up-release')->assertFailed();

    Log::shouldHaveReceived('warning')->once();
    expect(app(SiteRelease::class)->current()['label'])->toBe('68f0bd7');
})->with([
    'refused' => [fn () => Http::response([], 503)],
    'unreachable' => [fn () => Http::failedConnection()],
]);

test('nothing is shown or asked where the commit or the repository is not known', function (string $key, string $value) {
    Http::fake();
    config()->set($key, $value);

    $this->artisan('site:look-up-release')->assertSuccessful();

    Http::assertNothingSent();
    expect(app(SiteRelease::class)->current())->toBeNull();
})->with([['app.commit', 'unknown'], ['services.github.repository', '']]);
