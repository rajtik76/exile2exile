<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Lists and fetches the `.lua` files under PoB's `Data/Uniques` directory from GitHub - the
 * repo, path and ref are all config-driven (poe.pob_uniques), so a rename or fork needs no
 * code change. Public repo: works unauthenticated, but the api.github.com calls honour
 * services.github.token when set (raises the otherwise-shared 60 req/hour rate limit). The
 * token is never sent to the raw-content download - that host (raw.githubusercontent.com)
 * needs no auth for a public repo, and the token is shared with unrelated write-scoped
 * calls elsewhere (TriggerContractRun's repository_dispatch), so it must not leak to a
 * different host than the GitHub API it was issued for.
 */
final class PobUniquesGithubSource
{
    /** @var list<int> */
    private const array RETRY_DELAYS_MS = [500, 2000];

    /**
     * The sync makes two API calls and cannot go on without the first, so they wait out an
     * outage; of the many files, the sync asks again for those that failed.
     *
     * @var list<int>
     */
    private const array API_RETRY_DELAYS_MS = [500, 2000, 10_000, 20_000, 30_000];

    /**
     * The commit SHA the configured ref currently resolves to - the persisted snapshot
     * records this (not the mutable ref name) so a bad sync can be traced to the exact
     * upstream commit that produced it.
     *
     * @throws RuntimeException on a non-2xx response or an unexpected payload shape.
     */
    public function resolveRef(): string
    {
        $repo = config()->string('poe.pob_uniques.repo');
        $ref = config()->string('poe.pob_uniques.ref');

        $response = $this->apiClient()->get("https://api.github.com/repos/{$repo}/commits/{$ref}");

        if ($response->failed()) {
            throw new RuntimeException("GitHub commit lookup failed ({$response->status()}) for {$repo}@{$ref}.");
        }

        $sha = $response->json('sha');

        if (! is_string($sha) || $sha === '') {
            throw new RuntimeException("GitHub commit lookup for {$repo}@{$ref} returned no sha.");
        }

        return $sha;
    }

    /**
     * The `.lua` files in the configured directory, newest GitHub API listing.
     *
     * @return list<array{name: string, downloadUrl: string}>
     *
     * @throws RuntimeException on a non-2xx response or an unexpected payload shape.
     */
    public function listFiles(): array
    {
        $repo = config()->string('poe.pob_uniques.repo');
        $path = config()->string('poe.pob_uniques.path');
        $ref = config()->string('poe.pob_uniques.ref');

        $response = $this->apiClient()
            ->get("https://api.github.com/repos/{$repo}/contents/{$path}", ['ref' => $ref]);

        if ($response->failed()) {
            throw new RuntimeException("GitHub contents listing failed ({$response->status()}) for {$repo}/{$path}@{$ref}.");
        }

        $entries = $response->json();

        if (! is_array($entries)) {
            throw new RuntimeException("GitHub contents listing for {$repo}/{$path}@{$ref} returned an unexpected payload.");
        }

        $files = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $name = $entry['name'] ?? null;
            $downloadUrl = $entry['download_url'] ?? null;
            $type = $entry['type'] ?? null;

            if ($type === 'file' && is_string($name) && str_ends_with($name, '.lua') && is_string($downloadUrl)) {
                $files[] = ['name' => $name, 'downloadUrl' => $downloadUrl];
            }
        }

        return $files;
    }

    /**
     * Downloads raw file content directly from its `download_url` - never through
     * {@see apiClient()}, so the GitHub API token never reaches that host.
     *
     * @throws RuntimeException on a non-2xx response, its status the code.
     */
    public function fetch(string $downloadUrl): string
    {
        $response = $this->rawClient()->get($downloadUrl);

        if ($response->failed()) {
            throw new RuntimeException("Failed to download {$downloadUrl} ({$response->status()}).", $response->status());
        }

        return $response->body();
    }

    /** Whether a failed {@see fetch()} may work later: GitHub was down or busy, not the file missing. */
    public static function isOutage(Throwable $e): bool
    {
        return $e instanceof ConnectionException || $e->getCode() === 429 || $e->getCode() >= 500;
    }

    /** Used only for api.github.com calls - the only host allowed to see the token. */
    private function apiClient(): PendingRequest
    {
        $token = config()->string('services.github.token');

        $request = $this->client(self::API_RETRY_DELAYS_MS)->withHeaders([
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ]);

        return $token === '' ? $request : $request->withToken($token);
    }

    /** Used for raw-content downloads. Deliberately carries no auth token. */
    private function rawClient(): PendingRequest
    {
        return $this->client();
    }

    /**
     * Tries again when GitHub is briefly down or busy; the last answer is the caller's to
     * read, whatever it is.
     *
     * @param  list<int>  $retryDelays
     */
    private function client(array $retryDelays = self::RETRY_DELAYS_MS): PendingRequest
    {
        return Http::withHeaders(['User-Agent' => 'ExileToExile-pob-uniques-sync'])
            ->connectTimeout(5)
            ->timeout(30)
            ->retry(
                $retryDelays,
                when: static fn (Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->serverError() || $e->response->tooManyRequests())),
                throw: false,
            );
    }
}
