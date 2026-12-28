<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\RestartWebApp;
use App\Support\Deployment;
use App\Support\GameDataCacheSchemas;
use App\Support\GameDataProgress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * The containers of the web app, each with the commit it runs and the game-data release it
 * attached when it first started, which it keeps for good.
 *
 * Every container records itself as deployments/<container>.json next to the releases and
 * gives a sign of life every minute. That tells the extraction service what the site
 * serves, and pruning what is still needed, during a deploy and after a rollback alike.
 */
class Deployments
{
    /** How long after a commit's approval its deploy may still be on its way. */
    public const int ROLLOUT_MINUTES = 60;

    /** A container that has been silent for longer is gone. */
    private const int ALIVE_MINUTES = 3;

    /** How long after its first start a container's deploy is over for sure. */
    private const int SETTLED_MINUTES = 10;

    /** How long a container may take from its first start to its first sign of life. */
    private const int STARTING_HOURS = 24;

    public function __construct(
        private readonly GameDataReleases $releases,
        private readonly ReleaseValidations $validations,
        private readonly GameDataProgress $progress,
    ) {}

    /** The commit this container runs. */
    public function commit(): string
    {
        $commit = config()->string('app.commit');

        if (! ReleaseValidations::isValidCommit($commit)) {
            throw new RuntimeException("SOURCE_COMMIT has to name the deployed commit, it is \"{$commit}\".");
        }

        return $commit;
    }

    /**
     * Give this container its release: the newest one approved for its commit. A container
     * that starts again keeps the one it has.
     *
     * @return ?Deployment null on a server without any data yet
     *
     * @throws RuntimeException when no data was approved for the commit
     */
    public function attach(): ?Deployment
    {
        $commit = $this->commit();
        $own = $this->own();

        if ($own !== null && $own->commit === $commit && $this->releases->has($own->release)) {
            return $own;
        }

        $release = $this->validations->approvedRelease($commit) ?? $this->firstRelease($commit);

        if ($release === null) {
            return null;
        }

        $this->releases->prepareToServe($release, $this->serving()?->release);

        $deployment = new Deployment($commit, $release, CarbonImmutable::now(), schemas: GameDataCacheSchemas::current());
        $this->write($deployment);

        return $deployment;
    }

    /** Record that the commit of this container gets no further with a release, or with a patch never extracted. */
    public function giveUp(string $release): void
    {
        $commit = config()->string('app.commit');

        if (ReleaseValidations::isValidCommit($commit)) {
            $this->validations->reject($commit, $release);
        }
    }

    /** Record that a patch could not be downloaded, so that the commit of this container is tried with it again. */
    public function postpone(string $version): void
    {
        $commit = config()->string('app.commit');

        if (ReleaseValidations::isValidCommit($commit)) {
            $this->validations->postpone($commit, $version);
        }
    }

    /** This container, once it has attached a release. */
    public function own(): ?Deployment
    {
        return $this->read($this->ownPath());
    }

    /**
     * A release this container has to be restarted for: approved for its commit since it
     * attached its own.
     */
    public function waitingRelease(): ?string
    {
        $release = $this->validations->approvedRelease(config()->string('app.commit'));

        return $release === $this->own()?->release ? null : $release;
    }

    /**
     * From when on a restart cannot undo a deploy: once this container's own is over, and so
     * is that of another commit approved since this container started.
     */
    public function restartableAt(): CarbonImmutable
    {
        $settledAt = $this->settledAt();
        $startedAt = $this->own()?->startedAt;
        $otherApprovedAt = $this->validations->otherApprovedAt(config()->string('app.commit'));

        return $otherApprovedAt === null || ($startedAt !== null && $otherApprovedAt <= $startedAt)
            ? $settledAt
            : max($settledAt, $otherApprovedAt->addMinutes(self::ROLLOUT_MINUTES));
    }

    /** From when on Coolify counts this container's deploy as the last successful one. */
    public function settledAt(): CarbonImmutable
    {
        return $this->own()?->startedAt->addMinutes(self::SETTLED_MINUTES) ?? CarbonImmutable::now();
    }

    /**
     * Record that CI is about to be asked about the commit of this container with a release, so
     * that nothing asks a second time meanwhile.
     */
    public function awaitVerdict(string $release): void
    {
        $commit = config()->string('app.commit');

        if (ReleaseValidations::isValidCommit($commit)) {
            $this->validations->ask($commit, $release);
        }
    }

    /** The sign of life of this container. */
    public function beat(): void
    {
        $own = $this->own();

        if ($own === null) {
            return;
        }

        if ($own->seenAt === null) {
            if ($this->serving()?->release !== $own->release) {
                $this->progress->updated();
            }

            // An approval that came while it was starting was answered by the previous container.
            RestartWebApp::dispatch()->delay($this->settledAt());
        }

        $this->write(new Deployment($own->commit, $own->release, $own->startedAt, CarbonImmutable::now(), $own->schemas));
    }

    /**
     * What the site serves: the container started last among the living ones, or the one
     * seen last while none is running. A new container that never gets healthy is removed
     * and falls silent, so the previous one counts again.
     */
    public function serving(): ?Deployment
    {
        $seen = array_filter($this->all(), fn (Deployment $deployment): bool => $deployment->seenAt !== null);

        if ($seen === []) {
            $release = $this->releases->linkedRelease();

            return $release === null ? null : new Deployment(null, $release, CarbonImmutable::createFromTimestamp(0));
        }

        $alive = array_filter($seen, $this->isAlive(...));

        return $alive === []
            ? array_reduce($seen, fn (?Deployment $last, Deployment $next): Deployment => $last === null || $next->seenAt > $last->seenAt ? $next : $last)
            : array_values($alive)[0];
    }

    /** The patch the site serves, or null when it has no data yet. */
    public function servingVersion(): ?string
    {
        $serving = $this->serving();

        return $serving === null ? null : GameDataReleases::versionOf($serving->release);
    }

    /**
     * The deployments whose release and caches have to stay: starting, serving, going away
     * or the last one of a commit recent enough for a rollback (`poe.data.keep_deployments`).
     * One that never got healthy is nothing to go back to, so it takes no place of those.
     *
     * @return array<string, Deployment> by record path
     */
    public function kept(): array
    {
        $kept = [];
        $commits = [];
        $serving = $this->serving();

        foreach ($this->all() as $path => $deployment) {
            $isLastOfCommit = $deployment->seenAt !== null && ! isset($commits[$deployment->commit]);

            if ($isLastOfCommit) {
                $commits[$deployment->commit] = true;
            }

            if (($isLastOfCommit && count($commits) <= max(1, config()->integer('poe.data.keep_deployments')))
                || $this->isAlive($deployment)
                || $this->isStarting($deployment)
                || $deployment == $serving) {
                $kept[$path] = $deployment;
            }
        }

        return $kept;
    }

    /** Drop the records of the containers no longer kept. */
    public function prune(): void
    {
        File::delete(array_keys(array_diff_key($this->all(), $this->kept())));
    }

    /**
     * Before anything was ever validated here, the release the previous version of the app
     * served is taken over as it is.
     */
    private function firstRelease(string $commit): ?string
    {
        if ($this->validations->hasApproved()) {
            throw new RuntimeException("No game data on this server was validated with commit {$commit}.");
        }

        $release = $this->releases->linkedRelease();

        if ($release !== null) {
            $this->validations->approve($commit, $release);
        }

        return $release;
    }

    private function isAlive(Deployment $deployment): bool
    {
        return $deployment->seenAt?->addMinutes(self::ALIVE_MINUTES)->isFuture() === true;
    }

    private function isStarting(Deployment $deployment): bool
    {
        return $deployment->seenAt === null && $deployment->startedAt->addHours(self::STARTING_HOURS)->isFuture();
    }

    /**
     * @return array<string, Deployment> by record path, the one started last first
     */
    private function all(): array
    {
        $deployments = [];

        foreach (glob($this->root().'/*.json') ?: [] as $path) {
            $deployments[$path] = $this->read($path);
        }

        $deployments = array_filter($deployments);
        uasort($deployments, fn (Deployment $a, Deployment $b): int => $b->startedAt <=> $a->startedAt);

        return $deployments;
    }

    private function read(string $path): ?Deployment
    {
        $decoded = json_decode((string) @file_get_contents($path), true);

        if (! is_array($decoded) || ! GameDataReleases::isValidRelease((string) ($decoded['release'] ?? ''))) {
            return null;
        }

        return new Deployment(
            commit: $decoded['commit'],
            release: $decoded['release'],
            startedAt: CarbonImmutable::parse($decoded['startedAt']),
            seenAt: $decoded['seenAt'] === null ? null : CarbonImmutable::parse($decoded['seenAt']),
            schemas: $decoded['schemas'] ?? [],
        );
    }

    private function write(Deployment $deployment): void
    {
        File::ensureDirectoryExists($this->root());
        File::replace($this->ownPath(), (string) json_encode([
            'commit' => $deployment->commit,
            'release' => $deployment->release,
            'startedAt' => $deployment->startedAt->toIso8601String(),
            'seenAt' => $deployment->seenAt?->toIso8601String(),
            'schemas' => $deployment->schemas,
        ]));
    }

    /** Docker names a container's host by the container's id: a restart keeps it, a deploy does not. */
    private function ownPath(): string
    {
        return $this->root().'/'.gethostname().'.json';
    }

    private function root(): string
    {
        return $this->releases->root().'/deployments';
    }
}
