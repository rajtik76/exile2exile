<?php

declare(strict_types=1);

use App\Enums\ValidationVerdict;
use App\Jobs\RestartWebApp;
use App\Jobs\ReturnExtractionService;
use App\Jobs\TriggerContractRun;
use App\Services\ReleaseValidations;
use App\Support\GameDataProgress;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
 * CI and the deploy: the service asks for a check of its commit with a release, CI answers,
 * and an approved release reaches the site.
 */

beforeEach(function () {
    $this->freezeSecond();
    Cache::flush();
    Queue::fake();
    Process::fake();
    Http::preventStrayRequests();
    fakeGameDataRoot();
    fakeExtractor('aaaaaaaaaaaa');
    config()->set('app.commit', commitOf('a'));
    config()->set('poe.data.activate_token', 'secret-token');
    config()->set('services.github.token', 'gh-token');
    config()->set('services.github.repository', 'owner/repo');
});

function verdictOn(string $commit, string $release): ?ValidationVerdict
{
    return app(ReleaseValidations::class)->verdict($commit, $release);
}

function phase(): ?string
{
    return app(GameDataProgress::class)->current()['phase'] ?? null;
}

function triggerContractRun(string $release): void
{
    app()->call(new TriggerContractRun($release, 'cafe')->handle(...));
}

function restartWebApp(): RestartWebApp
{
    $job = new RestartWebApp()->withFakeQueueInteractions();
    app()->call($job->handle(...));

    return $job;
}

test('CI is asked for the commit of the service with the release, once its caches are warm', function () {
    Http::fake();
    fakeGameDataRelease('4.5.5.0-20261218103000', extractor: 'aaaaaaaaaaaa');

    triggerContractRun('4.5.5.0-20261218103000');

    Process::assertRan(fn ($process): bool => in_array('poe2:warm-game-data', $process->command, true)
        && str_ends_with(end($process->command), '/releases/4.5.5.0-20261218103000'));
    Http::assertSent(fn ($request): bool => $request->url() === 'https://api.github.com/repos/owner/repo/actions/workflows/data-contract.yml/dispatches'
        && $request->hasHeader('Authorization', 'Bearer gh-token')
        && $request['inputs'] === ['commit' => commitOf('a'), 'release' => '4.5.5.0-20261218103000', 'sha256' => 'cafe']);
    expect(verdictOn(commitOf('a'), '4.5.5.0-20261218103000'))->toBe(ValidationVerdict::Pending)
        ->and(phase())->toBe('checking');
});

test('CI is not asked when the caches cannot be built', function () {
    Process::fake(['*' => Process::result(exitCode: 1)]);
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');

    expect(fn () => triggerContractRun('4.5.5.0'))->toThrow(ProcessFailedException::class);

    Http::assertNothingSent();
});

test('CI is not asked for what another container queued or the site already runs', function (string $extractor, string $live) {
    fakeGameDataRelease('4.5.5.0', extractor: $extractor);
    fakeDeployment($live);

    triggerContractRun('4.5.5.0');

    Http::assertNothingSent();
    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBeNull();
})->with([
    'data of another extractor' => ['bbbbbbbbbbbb', '4.5.4.0'],
    'the pair the site runs' => ['aaaaaaaaaaaa', '4.5.5.0'],
]);

test('checking a new commit with the data the site has is no refresh of it', function () {
    Http::fake();
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');
    fakeDeployment('4.5.5.0', commitOf('b'));

    triggerContractRun('4.5.5.0');

    Http::assertSentCount(1);
    expect(phase())->toBeNull();
});

test('without a GitHub token nothing is asked and the refresh ends', function () {
    config()->set('services.github.token', '');
    app(GameDataProgress::class)->extracting();
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');

    triggerContractRun('4.5.5.0');

    Http::assertNothingSent();
    expect(phase())->toBeNull();
});

test('data of another extractor is not even warmed', function () {
    fakeGameDataRelease('4.5.5.0', extractor: 'bbbbbbbbbbbb');

    triggerContractRun('4.5.5.0');

    Process::assertNothingRan();
});

test('a check another commit queued starts over, with all of its tries', function (string $method) {
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');
    $job = new TriggerContractRun('4.5.5.0', 'cafe')->onQueue('extraction');
    config()->set('app.commit', commitOf('b'));

    app()->call($job->{$method}(...), ['exception' => null]);

    Process::assertNothingRan();
    Queue::assertPushedOn('extraction', TriggerContractRun::class, fn (TriggerContractRun $next): bool => $next->release === '4.5.5.0'
        && $next->checksum === 'cafe'
        && $next->commit === commitOf('b'));
    expect(verdictOn(commitOf('b'), '4.5.5.0'))->toBeNull();
})->with(['handle', 'failed']);

test('running out of tries rejects the release, unless GitHub was out of reach', function (Throwable $exception, ValidationVerdict $verdict) {
    app(ReleaseValidations::class)->ask(commitOf('a'), '4.5.5.0');

    new TriggerContractRun('4.5.5.0', 'cafe')->failed($exception);

    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBe($verdict)
        ->and(phase())->toBe('failed');
})->with([
    'the caches cannot be built' => [fn () => new RuntimeException('warm-up failed'), ValidationVerdict::Rejected],
    'GitHub does not answer' => [fn () => new ConnectionException('timed out'), ValidationVerdict::Pending],
    'GitHub answers with an error' => [fn () => new RequestException(new Response(new Psr7Response(502))), ValidationVerdict::Pending],
]);

test('asking again does not take back an approval', function () {
    $validations = app(ReleaseValidations::class);
    $validations->approve(commitOf('a'), '4.5.5.0');

    $validations->ask(commitOf('a'), '4.5.5.0');

    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBe(ValidationVerdict::Approved);
});

test('a failed check does not take back an approval either', function () {
    $validations = app(ReleaseValidations::class);
    $validations->approve(commitOf('a'), '4.5.5.0');

    $validations->reject(commitOf('a'), '4.5.5.0');

    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBe(ValidationVerdict::Approved);
});

test('a release approved for the running commit restarts the site', function () {
    fakeGameDataRelease('4.5.5.0');
    app(GameDataProgress::class)->checking('4.5.5.0');

    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => commitOf('a'), 'release' => '4.5.5.0'])
        ->assertOk()->assertJson(['status' => 'restarting']);

    Queue::assertPushed(RestartWebApp::class, 1);
    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBe(ValidationVerdict::Approved)
        ->and(phase())->toBe('deploying');
});

test('an approval that the workflow deploys, or that comes late, restarts nothing', function (Closure $given, string $commit, string $release) {
    fakeGameDataRelease('4.5.5.0-20261218103000');
    fakeGameDataRelease('4.5.5.0-20261218113000');
    $given();

    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => $commit, 'release' => $release])
        ->assertOk()->assertJson(['status' => 'approved']);

    Queue::assertNotPushed(RestartWebApp::class);
    expect(verdictOn($commit, $release))->toBe(ValidationVerdict::Approved);
})->with([
    'another commit' => [fn () => null, commitOf('b'), '4.5.5.0-20261218113000'],
    'the release the site has' => [fn () => fakeDeployment('4.5.5.0-20261218113000', container: (string) gethostname()), commitOf('a'), '4.5.5.0-20261218113000'],
    'an older extraction' => [fn () => app(ReleaseValidations::class)->approve(commitOf('a'), '4.5.5.0-20261218113000'), commitOf('a'), '4.5.5.0-20261218103000'],
]);

test('a new patch restarts the site, although the live one was extracted after it', function () {
    fakeGameDataRelease('4.5.6.0-20261218100000');
    fakeGameDataRelease('4.5.5.0-20261218103000');
    app(ReleaseValidations::class)->approve(commitOf('a'), '4.5.5.0-20261218103000');
    fakeDeployment('4.5.5.0-20261218103000', container: (string) gethostname());
    $this->travel(6)->hours();

    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => commitOf('a'), 'release' => '4.5.6.0-20261218100000'])
        ->assertJson(['status' => 'restarting']);
});

test('a restart waits until the deploy of the running container is over', function () {
    fakeGameDataRelease('4.5.5.0');
    fakeDeployment('4.5.4.0', container: (string) gethostname(), startedAt: now()->subMinutes(4));

    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => commitOf('a'), 'release' => '4.5.5.0'])
        ->assertJson(['status' => 'restarting']);

    Queue::assertPushed(fn (RestartWebApp $job): bool => $job->delay->equalTo(now()->addMinutes(6)));
});

test('a commit approved long ago that never went live does not block a patch', function () {
    fakeGameDataRelease('4.5.5.0');
    app(ReleaseValidations::class)->approve(commitOf('b'), '4.5.5.0');
    $this->travel(61)->minutes();

    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => commitOf('a'), 'release' => '4.5.5.0'])
        ->assertJson(['status' => 'restarting']);
});

test('a rejection is recorded and has the service decide what comes next', function () {
    app(GameDataProgress::class)->checking('4.5.5.0');

    $this->withToken('secret-token')
        ->postJson('/api/data/reject', ['commit' => commitOf('b'), 'release' => '4.5.5.0'])
        ->assertOk();

    expect(verdictOn(commitOf('b'), '4.5.5.0'))->toBe(ValidationVerdict::Rejected)
        ->and(phase())->toBe('failed');
    Queue::assertPushedOn('extraction', QueuedCommand::class);
});

test('a rejection of a release nobody waits for leaves the read-out alone', function () {
    app(GameDataProgress::class)->checking('4.5.5.0');

    $this->withToken('secret-token')->postJson('/api/data/reject', ['commit' => commitOf('b'), 'release' => '4.5.4.0'])->assertOk();

    expect(phase())->toBe('checking');
});

test('a verdict needs the token and a well-formed pair', function (string $endpoint, string $configured, string $token, array $pair, int $status) {
    config()->set('poe.data.activate_token', $configured);

    $this->withToken($token)
        ->postJson("/api/data/{$endpoint}", ['commit' => commitOf('a'), 'release' => '4.5.5.0', ...$pair])
        ->assertStatus($status);

    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBeNull();
})->with(['approve', 'reject'])->with([
    'not configured' => ['', '', [], 503],
    'wrong token' => ['secret-token', 'wrong', [], 401],
    'commit that is a path' => ['secret-token', 'secret-token', ['commit' => '../evil'], 422],
    'release that is a path' => ['secret-token', 'secret-token', ['release' => '../evil'], 422],
]);

test('a release that is not on the server cannot be approved', function () {
    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => commitOf('a'), 'release' => '4.5.5.0'])
        ->assertNotFound();

    expect(verdictOn(commitOf('a'), '4.5.5.0'))->toBeNull();
});

test('the restart goes to Coolify, unless the site has the release already', function () {
    config()->set('services.coolify', ['url' => 'http://coolify:8080', 'token' => 'deploy-token', 'application' => 'app-uuid']);
    Http::fake();
    fakeGameDataRelease('4.5.5.0');
    app(ReleaseValidations::class)->approve(commitOf('a'), '4.5.5.0');

    app()->call(new RestartWebApp()->handle(...));
    fakeDeployment('4.5.5.0', container: (string) gethostname());
    app()->call(new RestartWebApp()->handle(...));

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request->method() === 'POST'
        && $request->url() === 'http://coolify:8080/api/v1/applications/app-uuid/restart'
        && $request->hasHeader('Authorization', 'Bearer deploy-token'));
});

test('a restart waits while the deploy of another commit may be on its way', function () {
    config()->set('services.coolify', ['url' => 'http://coolify:8080', 'token' => 'deploy-token', 'application' => 'app-uuid']);
    Http::fake();
    fakeGameDataRelease('4.5.5.0');
    fakeDeployment('4.5.4.0', container: (string) gethostname());
    app(ReleaseValidations::class)->approve(commitOf('b'), '4.5.4.0');
    $this->travel(20)->minutes();
    app(GameDataProgress::class)->checking('4.5.5.0');

    $this->withToken('secret-token')
        ->postJson('/api/data/approve', ['commit' => commitOf('a'), 'release' => '4.5.5.0'])
        ->assertJson(['status' => 'restarting']);
    Queue::assertPushed(RestartWebApp::class, 1);

    restartWebApp()->assertReleased(600);
    $this->travel(35)->minutes();
    restartWebApp()->assertReleased(300);
    Http::assertNothingSent();
    expect(phase())->toBe('deploying');

    $this->travel(5)->minutes();
    restartWebApp()->assertNotReleased();
    Http::assertSentCount(1);
});

test('a restart queued by the previous container waits for the deploy of the one that runs it', function () {
    config()->set('services.coolify', ['url' => 'http://coolify:8080', 'token' => 'deploy-token', 'application' => 'app-uuid']);
    Http::fake();
    fakeGameDataRelease('4.5.5.0');
    fakeDeployment('4.5.4.0', container: (string) gethostname(), startedAt: now()->subMinutes(2));
    app(ReleaseValidations::class)->approve(commitOf('a'), '4.5.5.0');

    restartWebApp()->assertReleased(480);
    Http::assertNothingSent();

    $this->travel(8)->minutes();
    restartWebApp()->assertNotReleased();
    Http::assertSentCount(1);
});

test('a restart Coolify refuses is tried again', function () {
    config()->set('services.coolify', ['url' => 'http://coolify:8080', 'token' => 'deploy-token', 'application' => 'app-uuid']);
    Http::fake(['*' => Http::response(status: 500)]);
    fakeGameDataRelease('4.5.5.0');
    app(ReleaseValidations::class)->approve(commitOf('a'), '4.5.5.0');

    expect(fn () => app()->call(new RestartWebApp()->handle(...)))->toThrow(RequestException::class);
});

test('the service goes back through its workflow', function () {
    Http::fake();

    app()->call(new ReturnExtractionService(commitOf('b'), commitOf('a'))->handle(...));

    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/actions/workflows/return-extraction.yml/dispatches')
        && $request['inputs'] === ['from' => commitOf('b'), 'to' => commitOf('a')]);
});
