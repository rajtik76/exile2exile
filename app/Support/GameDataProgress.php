<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\GameDataPhase;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The refresh of the site's game data as the footer shows it. Every step of the release
 * pipeline records itself here (the watcher, StageGameData, TriggerContractRun, the
 * endpoints CI calls and the container that starts with new data); the Inertia middleware
 * reads it on every request. One refresh at a
 * time: a newer one takes the place of the last.
 *
 * Public, so it says what happens and when, never why something failed.
 */
class GameDataProgress
{
    private const string CACHE_KEY = 'poe2:data:progress';

    public function __construct(private readonly Cache $cache) {}

    /**
     * An extraction is on its way.
     *
     * @param  ?DateTimeInterface  $retryAt  when the watcher tries again if this one fails
     */
    public function queued(DateTimeInterface $dueAt, ?DateTimeInterface $retryAt = null): void
    {
        $this->put(GameDataPhase::Queued, $dueAt, $retryAt);
    }

    public function extracting(): void
    {
        $this->put(GameDataPhase::Extracting, retryAt: $this->retryAt());
    }

    /** CI was asked to validate the release. */
    public function checking(string $release): void
    {
        $this->put(GameDataPhase::Checking, retryAt: $this->retryAt(), release: $release);
    }

    /**
     * CI passed the release, and the site is about to start with it.
     *
     * @param  ?DateTimeInterface  $dueAt  when the site restarts, where that has to wait
     */
    public function deploying(string $release, ?DateTimeInterface $dueAt = null): void
    {
        $this->put(GameDataPhase::Deploying, $dueAt, $this->retryAt(), $release);
    }

    public function updated(): void
    {
        $this->put(GameDataPhase::Updated);
    }

    /** @param  ?DateTimeInterface  $nextAt  the next try, where it is not the watcher's */
    public function failed(?DateTimeInterface $nextAt = null): void
    {
        $retryAt = $this->retryAt();

        $this->put(GameDataPhase::Failed, $nextAt ?? $retryAt, $retryAt);
    }

    public function clear(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /** Whether the release is the one CI is checking now. */
    public function isChecking(string $release): bool
    {
        $state = $this->state();

        return $state !== null && $state['phase'] === GameDataPhase::Checking && $state['release'] === $release;
    }

    public function isRunning(): bool
    {
        return GameDataPhase::tryFrom($this->current()['phase'] ?? '')?->isRunning() ?? false;
    }

    /**
     * What to show, or null when nothing happens: a phase that overran counts as failed,
     * an outcome is shown for a while only. `nextAt` is when the extraction, the
     * restart or the next try is due, null when that is not known.
     *
     * @return array{phase: string, since: string, nextAt: ?string}|null
     */
    public function current(): ?array
    {
        $state = $this->state();

        if ($state === null) {
            return null;
        }

        ['phase' => $phase, 'since' => $since, 'nextAt' => $nextAt] = $state;
        $limit = $phase->limitMinutes();

        if ($limit !== null) {
            $overrunAt = ($nextAt ?? $since)->addMinutes($limit);

            if ($overrunAt->isPast()) {
                [$phase, $since, $nextAt] = [GameDataPhase::Failed, $overrunAt, $state['retryAt']];
            }
        }

        $shown = $phase->shownMinutes();

        if ($shown !== null && $since->addMinutes($shown)->isPast()) {
            return null;
        }

        return [
            'phase' => $phase->value,
            'since' => $since->toIso8601String(),
            'nextAt' => $phase === GameDataPhase::Failed && $nextAt?->isPast() ? null : $nextAt?->toIso8601String(),
        ];
    }

    private function put(GameDataPhase $phase, ?DateTimeInterface $nextAt = null, ?DateTimeInterface $retryAt = null, ?string $release = null): void
    {
        $this->cache->put(self::CACHE_KEY, [
            'phase' => $phase->value,
            'since' => now()->toIso8601String(),
            'nextAt' => $nextAt?->format(DateTimeInterface::ATOM),
            'retryAt' => $retryAt?->format(DateTimeInterface::ATOM),
            'release' => $release,
        ], now()->addDays(2));
    }

    private function retryAt(): ?CarbonImmutable
    {
        return $this->state()['retryAt'] ?? null;
    }

    /**
     * @return array{phase: GameDataPhase, since: CarbonImmutable, nextAt: ?CarbonImmutable, retryAt: ?CarbonImmutable, release: ?string}|null
     */
    private function state(): ?array
    {
        $state = $this->cache->get(self::CACHE_KEY);
        $phase = is_array($state) ? GameDataPhase::tryFrom((string) ($state['phase'] ?? '')) : null;

        if ($phase === null) {
            return null;
        }

        $time = static fn (string $key): ?CarbonImmutable => is_string($state[$key] ?? null) ? CarbonImmutable::parse($state[$key]) : null;

        return [
            'phase' => $phase,
            'since' => $time('since') ?? CarbonImmutable::now(),
            'nextAt' => $time('nextAt'),
            'retryAt' => $time('retryAt'),
            'release' => is_string($state['release'] ?? null) ? $state['release'] : null,
        ];
    }
}
