<?php

declare(strict_types=1);

use App\Filter\Neversink\NeversinkFilterRepository;
use App\Filter\Neversink\NeversinkReleases;
use App\Filter\Neversink\NeversinkStrictness;
use App\Filter\Neversink\NeversinkStyle;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

const NEVERSINK_TAG = '1.0.1a';
const NEVERSINK_ARCHIVE_URL = 'codeload.github.com/*/tar.gz/refs/tags/1.0.1a';

/**
 * NeverSink's GitHub source archive of the vendored release, laid out as GitHub serves it.
 * `$edit` may rewrite a filter (receives "<style>/<strictness>" and the body) or drop it (null).
 */
function neversinkArchive(?Closure $edit = null): string
{
    $dir = sys_get_temp_dir().'/neversink-test-'.bin2hex(random_bytes(4));
    $tar = new PharData("{$dir}.tar");
    $top = 'NeverSink-Filter-for-PoE2-'.NEVERSINK_TAG;

    foreach (NeversinkStyle::cases() as $style) {
        foreach (NeversinkStrictness::cases() as $strictness) {
            $body = File::get(NeversinkFilterRepository::vendoredPath()."/{$style->value}/{$strictness->value}.filter");
            $body = $edit === null ? $body : $edit("{$style->value}/{$strictness->value}", $body);

            if ($body === null) {
                continue;
            }

            $level = strtoupper($strictness->value);
            $path = $style === NeversinkStyle::Default
                ? "{$top}/NeverSink's filter 2 - {$level}.filter"
                : "{$top}/(STYLE) ".strtoupper($style->value)."/NeverSink's filter 2 - {$level} ({$style->value}) .filter";

            $tar->addFromString($path, $body);
        }
    }

    $tar->addFromString("{$top}/LICENSE", 'MIT License');
    $tar->addFromString("{$top}/README.md", 'not a filter');
    $tar->compress(Phar::GZ);

    $bytes = File::get("{$dir}.tar.gz");
    @unlink("{$dir}.tar");
    @unlink("{$dir}.tar.gz");

    return $bytes;
}

function fakeNeversinkGithub(string $tag, ?string $archive = null): void
{
    Http::preventStrayRequests();

    Http::fake([
        'api.github.com/repos/*/releases/latest' => Http::response(['tag_name' => $tag]),
        NEVERSINK_ARCHIVE_URL => Http::response($archive ?? neversinkArchive()),
    ]);
}

/** A live release older than the vendored one, with a default filter the test can tell apart. */
function seedLiveNeversink(string $root): void
{
    File::copyDirectory(NeversinkFilterRepository::vendoredPath(), "{$root}/releases/1.0.0a");
    File::put("{$root}/releases/1.0.0a/VERSION", '1.0.0a');
    File::put("{$root}/releases/1.0.0a/default/1-regular.filter", "# VERSION:  1.0.0a\nShow\n");
    symlink('releases/1.0.0a', "{$root}/current");
}

beforeEach(function () {
    $this->neversinkRoot = sys_get_temp_dir().'/neversink-store-'.bin2hex(random_bytes(4));
    config()->set('poe.neversink.storage_path', $this->neversinkRoot);
});

afterEach(function () {
    File::deleteDirectory($this->neversinkRoot);
});

test('a new NeverSink release goes live and the filters read it', function () {
    seedLiveNeversink($this->neversinkRoot);
    fakeNeversinkGithub(NEVERSINK_TAG);

    $this->artisan('poe2:sync-neversink')
        ->expectsOutputToContain('NeverSink 1.0.1a is live (was 1.0.0a)')
        ->assertSuccessful();

    $releases = app(NeversinkReleases::class);
    $body = NeversinkFilterRepository::default()->body(NeversinkStyle::default(), NeversinkStrictness::default());

    expect($releases->currentTag())->toBe(NEVERSINK_TAG)
        ->and($body)->toBe(File::get(NeversinkFilterRepository::vendoredPath().'/default/1-regular.filter'))
        ->and(is_dir($releases->stagingPath(NEVERSINK_TAG)))->toBeFalse()
        ->and(File::get("{$this->neversinkRoot}/current/LICENSE"))->toBe('MIT License');
});

test('the first release goes live when none has been synced yet', function () {
    Http::preventStrayRequests();
    Http::fake([
        'api.github.com/repos/*/releases/latest' => Http::response(['tag_name' => '1.0.2a']),
        'codeload.github.com/*/tar.gz/refs/tags/1.0.2a' => Http::response(neversinkArchive(
            fn (string $name, string $body): string => str_replace('# VERSION:  1.0.1a', '# VERSION:  1.0.2a', $body),
        )),
    ]);

    $this->artisan('poe2:sync-neversink')
        ->expectsOutputToContain('NeverSink 1.0.2a is live (was 1.0.1a)')
        ->assertSuccessful();

    expect(app(NeversinkReleases::class)->currentTag())->toBe('1.0.2a');
});

test('the filters fall back to the vendored copy until a release has been synced', function () {
    $body = NeversinkFilterRepository::default()->body(NeversinkStyle::default(), NeversinkStrictness::default());

    expect($body)->toBe(File::get(NeversinkFilterRepository::vendoredPath().'/default/1-regular.filter'));
});

test('a release whose files drop the tag letter still goes live', function () {
    seedLiveNeversink($this->neversinkRoot);
    fakeNeversinkGithub(NEVERSINK_TAG, neversinkArchive(
        fn (string $name, string $body): string => str_replace('# VERSION:  1.0.1a', '# VERSION:  1.0.1', $body),
    ));

    $this->artisan('poe2:sync-neversink')->assertSuccessful();

    expect(app(NeversinkReleases::class)->currentTag())->toBe(NEVERSINK_TAG);
});

test('nothing is downloaded when the latest release is already live', function () {
    fakeNeversinkGithub(NEVERSINK_TAG);

    $this->artisan('poe2:sync-neversink')
        ->expectsOutputToContain('NeverSink 1.0.1a is already live')
        ->assertSuccessful();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'codeload.github.com'));
});

test('a release that fails its checks keeps the live one', function (Closure $edit, string $problem) {
    seedLiveNeversink($this->neversinkRoot);
    fakeNeversinkGithub(NEVERSINK_TAG, neversinkArchive($edit));

    $this->artisan('poe2:sync-neversink')
        ->expectsOutputToContain($problem)
        ->assertFailed();

    $releases = app(NeversinkReleases::class);

    expect($releases->currentTag())->toBe('1.0.0a')
        ->and(is_dir($releases->stagingPath(NEVERSINK_TAG)))->toBeFalse()
        ->and(is_dir($releases->releasePath(NEVERSINK_TAG)))->toBeFalse();
})->with([
    'a missing filter' => [
        fn (string $name, string $body): ?string => $name === 'aura/3-strict' ? null : $body,
        'aura/3-strict.filter: missing',
    ],
    'a file stamped with another version' => [
        fn (string $name, string $body): string => $name === 'vaal/2-semi-strict'
            ? str_replace('# VERSION:  1.0.1a', '# VERSION:  1.0.0a', $body)
            : $body,
        'files carry different versions: 1.0.1a (62), 1.0.0a (1)',
    ],
    'a file of another strictness' => [
        fn (string $name, string $body): string => $name === 'cobalt/3-strict'
            ? str_replace('# TYPE:     3-STRICT', '# TYPE:     4-VERY-STRICT', $body)
            : $body,
        'cobalt/3-strict.filter: header TYPE is not 3-STRICT',
    ],
    'a renamed tier marker' => [
        fn (string $name, string $body): string => str_replace('$type->uniques $tier->t1', '$type->uniques $tier->top', $body),
        'unique tier 1 has no styled block',
    ],
    'most blocks gone' => [
        fn (string $name, string $body): string => $name === 'zen/0-soft'
            ? implode("\n\n", array_slice(preg_split('/\n(?=Show|Hide)/', $body), 0, 120))
            : $body,
        'zen/0-soft.filter: only',
    ],
]);

test('an unreachable GitHub fails the run without touching the live release', function () {
    seedLiveNeversink($this->neversinkRoot);
    Http::preventStrayRequests();
    Http::fake(['api.github.com/repos/*/releases/latest' => Http::response(status: 503)]);

    $this->artisan('poe2:sync-neversink')
        ->expectsOutputToContain('Could not look up the latest NeverSink release')
        ->assertFailed();

    expect(app(NeversinkReleases::class)->currentTag())->toBe('1.0.0a');
});

test('an unsafe release tag is refused before it reaches a path', function () {
    fakeNeversinkGithub('../../etc');

    $this->artisan('poe2:sync-neversink')
        ->expectsOutputToContain('Refusing the NeverSink release tag')
        ->assertFailed();

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'codeload.github.com'));
});
