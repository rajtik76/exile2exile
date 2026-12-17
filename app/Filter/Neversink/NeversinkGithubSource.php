<?php

declare(strict_types=1);

namespace App\Filter\Neversink;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * NeverSink's PoE2 filter releases on GitHub (repo from poe.neversink.repo): the latest
 * release tag and its source archive. The GitHub token (services.github.token) goes only to
 * api.github.com, never to the codeload host the archive comes from.
 */
final class NeversinkGithubSource
{
    /**
     * The tag of the latest published (non-prerelease) release.
     *
     * @throws RuntimeException on a failed request or a payload without a tag
     */
    public function latestTag(): string
    {
        $repo = config()->string('poe.neversink.repo');
        $response = $this->apiClient()->get("https://api.github.com/repos/{$repo}/releases/latest");

        if ($response->failed()) {
            throw new RuntimeException("GitHub latest-release lookup failed ({$response->status()}) for {$repo}.");
        }

        $tag = $response->json('tag_name');

        if (! is_string($tag) || $tag === '') {
            throw new RuntimeException("GitHub latest-release lookup for {$repo} returned no tag.");
        }

        return $tag;
    }

    /**
     * Downloads the tag's source archive (.tar.gz) to the given path.
     *
     * @throws RuntimeException on a failed download
     */
    public function downloadArchive(string $tag, string $path): void
    {
        $repo = config()->string('poe.neversink.repo');
        $url = "https://codeload.github.com/{$repo}/tar.gz/refs/tags/".rawurlencode($tag);

        $response = $this->rawClient()->get($url);

        if ($response->failed()) {
            throw new RuntimeException("Failed to download {$url} ({$response->status()}).");
        }

        if (file_put_contents($path, $response->body()) === false) {
            throw new RuntimeException("Could not write the archive to {$path}.");
        }
    }

    private function apiClient(): PendingRequest
    {
        $token = config()->string('services.github.token');

        $request = Http::withHeaders([
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'ExileToExile-neversink-sync',
        ])->connectTimeout(5)->timeout(30);

        return $token === '' ? $request : $request->withToken($token);
    }

    private function rawClient(): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => 'ExileToExile-neversink-sync',
        ])->connectTimeout(5)->timeout(120);
    }
}
