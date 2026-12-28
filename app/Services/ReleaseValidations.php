<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ValidationVerdict;
use App\Support\GameDataCacheSchemas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Which commit passed CI with which game-data release. The web app only ever starts with a
 * release approved for its own commit.
 *
 * Kept next to the releases, as validations/<commit>/<release>.json, because both services
 * need it before the database is migrated. An extraction that never finished has no release
 * to name, so it is recorded under its bare patch version.
 */
class ReleaseValidations
{
    /** How long a release stays on disk for a deployment that is still being prepared. */
    private const int PREPARED_DAYS = 2;

    /** How long a verdict outlives the last deployment of its commit. */
    private const int KEEP_DAYS = 30;

    public function __construct(private readonly GameDataReleases $releases) {}

    /** Also the path-safety gate: a commit becomes a directory name. */
    public static function isValidCommit(string $commit): bool
    {
        return preg_match('/^[0-9a-f]{40}$/', $commit) === 1;
    }

    /** CI was asked. An approved pair stays approved meanwhile, as a container may still start with it. */
    public function ask(string $commit, string $release): void
    {
        $this->recordUnlessApproved($commit, $release, ValidationVerdict::Pending);
    }

    public function approve(string $commit, string $release): void
    {
        $this->record($commit, $release, ValidationVerdict::Approved);
    }

    /** Not over an approval: the pair passed once, and the containers of the commit start with it. */
    public function reject(string $commit, string $release): void
    {
        $this->recordUnlessApproved($commit, $release, ValidationVerdict::Rejected);
    }

    /** The data could not be downloaded, which says nothing about the commit. */
    public function postpone(string $commit, string $release): void
    {
        $this->recordUnlessApproved($commit, $release, ValidationVerdict::Postponed);
    }

    public function verdict(string $commit, string $release): ?ValidationVerdict
    {
        return $this->of($commit)[$release]['verdict'] ?? null;
    }

    /** The verdict on a patch: approved when any of its releases is, otherwise the latest one. */
    public function verdictOnPatch(string $commit, string $version): ?ValidationVerdict
    {
        $records = array_filter(
            $this->of($commit),
            fn (string $release): bool => GameDataReleases::versionOf($release) === $version,
            ARRAY_FILTER_USE_KEY,
        );

        if (in_array(ValidationVerdict::Approved, array_column($records, 'verdict'), true)) {
            return ValidationVerdict::Approved;
        }

        usort($records, fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return $records === [] ? null : end($records)['verdict'];
    }

    /**
     * The release a container of the commit starts with, among those still on disk: of the
     * patch approved last, its newest extraction. Extraction times do not tell which patch is
     * newer, as the live one may be extracted again after a new one that failed.
     */
    public function approvedRelease(string $commit): ?string
    {
        $approved = array_filter($this->approved($commit), $this->releases->has(...), ARRAY_FILTER_USE_KEY);
        $patchApprovedAt = [];

        foreach ($approved as $release => $record) {
            $patch = GameDataReleases::versionOf($release);
            $patchApprovedAt[$patch] = max($patchApprovedAt[$patch] ?? $record['at'], $record['at']);
        }

        $rank = fn (string $release): array => [
            $patchApprovedAt[GameDataReleases::versionOf($release)],
            GameDataReleases::extractedAt($release),
        ];

        $releases = array_keys($approved);
        usort($releases, fn (string $a, string $b): int => $rank($a) <=> $rank($b));

        return $releases === [] ? null : end($releases);
    }

    /** When the commit was last approved with any release. */
    public function approvedAt(string $commit): ?CarbonImmutable
    {
        $times = array_column($this->approved($commit), 'at');

        return $times === [] ? null : max($times);
    }

    public function hasApproved(): bool
    {
        return array_any($this->commits(), fn (string $commit): bool => $this->approved($commit) !== []);
    }

    /** When any other commit was last approved, so that its deploy may be on its way. */
    public function otherApprovedAt(string $commit): ?CarbonImmutable
    {
        $times = array_filter(array_map($this->approvedAt(...), array_diff($this->commits(), [$commit])));

        return $times === [] ? null : max($times);
    }

    /**
     * The releases a deployment may be waiting for.
     *
     * @return list<string>
     */
    public function preparedReleases(): array
    {
        $releases = [];

        foreach ($this->commits() as $commit) {
            foreach ($this->of($commit) as $release => $record) {
                if ($record['verdict'] !== ValidationVerdict::Rejected && $record['at']->addDays(self::PREPARED_DAYS)->isFuture()) {
                    $releases[] = $release;
                }
            }
        }

        return array_values(array_unique($releases));
    }

    /**
     * The cache schemas of every commit on record, whose caches may be warm already.
     *
     * @return list<array<string, string>>
     */
    public function schemas(): array
    {
        $schemas = [];

        foreach ($this->commits() as $commit) {
            array_push($schemas, ...array_column($this->of($commit), 'schemas'));
        }

        return array_values(array_unique($schemas, SORT_REGULAR));
    }

    /**
     * Drop the verdicts nothing asks for any more.
     *
     * @param  list<string>  $deployed  commits that serve, or that a rollback may bring back
     */
    public function prune(array $deployed): void
    {
        foreach (array_diff($this->commits(), $deployed) as $commit) {
            $times = array_column($this->of($commit), 'at');

            if ($times === [] || max($times)->addDays(self::KEEP_DAYS)->isPast()) {
                File::deleteDirectory($this->path($commit));
            }
        }
    }

    private function recordUnlessApproved(string $commit, string $release, ValidationVerdict $verdict): void
    {
        if ($this->verdict($commit, $release) !== ValidationVerdict::Approved) {
            $this->record($commit, $release, $verdict);
        }
    }

    private function record(string $commit, string $release, ValidationVerdict $verdict): void
    {
        if (! self::isValidCommit($commit) || ! GameDataReleases::isValidRelease($release)) {
            throw new InvalidArgumentException("cannot record a verdict on release {$release} with commit {$commit}");
        }

        File::ensureDirectoryExists($this->path($commit));
        File::replace($this->path($commit)."/{$release}.json", (string) json_encode([
            'verdict' => $verdict->value,
            'at' => now()->toIso8601String(),
            // The code that records may be another commit's, so the schemas it was asked with stay.
            'schemas' => $this->of($commit)[$release]['schemas'] ?? GameDataCacheSchemas::current(),
        ]));
    }

    /**
     * @return array<string, array{verdict: ValidationVerdict, at: CarbonImmutable, schemas: array<string, string>}>
     */
    private function approved(string $commit): array
    {
        return array_filter($this->of($commit), fn (array $record): bool => $record['verdict'] === ValidationVerdict::Approved);
    }

    /**
     * @return array<string, array{verdict: ValidationVerdict, at: CarbonImmutable, schemas: array<string, string>}> by release
     */
    private function of(string $commit): array
    {
        $records = [];

        foreach (self::isValidCommit($commit) ? glob($this->path($commit).'/*.json') ?: [] : [] as $file) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            $verdict = is_array($decoded) ? ValidationVerdict::tryFrom((string) ($decoded['verdict'] ?? '')) : null;

            if ($verdict !== null) {
                $records[basename($file, '.json')] = [
                    'verdict' => $verdict,
                    'at' => CarbonImmutable::parse($decoded['at']),
                    'schemas' => $decoded['schemas'] ?? [],
                ];
            }
        }

        return $records;
    }

    /**
     * @return list<string>
     */
    private function commits(): array
    {
        $names = array_map(basename(...), glob($this->releases->root().'/validations/*', GLOB_ONLYDIR) ?: []);

        return array_values(array_filter($names, self::isValidCommit(...)));
    }

    private function path(string $commit): string
    {
        return $this->releases->root()."/validations/{$commit}";
    }
}
