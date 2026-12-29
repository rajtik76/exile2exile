<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The version tags of a public GitHub repository.
 */
class GithubTags
{
    private const int PER_PAGE = 100;

    private const int MAX_PAGES = 10;

    /**
     * The version tag (v1.22.0) of a commit, null while it has none.
     *
     * @throws RuntimeException when GitHub refuses the request
     */
    public function ofCommit(string $repository, string $commit): ?string
    {
        $token = config()->string('services.github.token', '');
        $request = Http::withHeaders([
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'ExileToExile-site-release',
        ])->connectTimeout(5)->timeout(15);
        $request = $token === '' ? $request : $request->withToken($token);

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $response = $request->get("https://api.github.com/repos/{$repository}/tags", ['per_page' => self::PER_PAGE, 'page' => $page]);

            if ($response->failed()) {
                throw new RuntimeException("GitHub tag lookup failed ({$response->status()}) for {$repository}.");
            }

            $tags = (array) $response->json();

            foreach ($tags as $tag) {
                $name = data_get($tag, 'name');

                if (data_get($tag, 'commit.sha') === $commit && is_string($name) && preg_match('/^v\d+\.\d+\.\d+$/', $name) === 1) {
                    return $name;
                }
            }

            if (count($tags) < self::PER_PAGE) {
                break;
            }
        }

        return null;
    }
}
