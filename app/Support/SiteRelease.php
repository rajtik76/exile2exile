<?php

declare(strict_types=1);

namespace App\Support;

use App\Console\Commands\LookUpSiteRelease;
use App\Services\ReleaseValidations;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * The release of this site its commit is: the tag of the commit on GitHub, which is made
 * after the deploy and so is no part of the code. {@see LookUpSiteRelease}
 * finds it; a page only reads it.
 */
final readonly class SiteRelease
{
    private const string CACHE_KEY = 'site:release:';

    public function __construct(private Cache $cache) {}

    /** The deployed commit, null where it or the repository is not known. */
    public function commit(): ?string
    {
        $commit = config()->string('app.commit');

        return ReleaseValidations::isValidCommit($commit) && $this->repository() !== '' ? $commit : null;
    }

    public function repository(): string
    {
        return config()->string('services.github.repository', '');
    }

    public function tag(string $commit): ?string
    {
        $tag = $this->cache->get(self::CACHE_KEY.$commit);

        return is_string($tag) ? $tag : null;
    }

    public function record(string $commit, string $tag): void
    {
        $this->cache->forever(self::CACHE_KEY.$commit, $tag);
    }

    /**
     * What the footer shows: the release, or the short commit until it has one.
     *
     * @return array{label: string, url: string}|null
     */
    public function current(): ?array
    {
        $commit = $this->commit();

        if ($commit === null) {
            return null;
        }

        $tag = $this->tag($commit);
        $page = "https://github.com/{$this->repository()}";

        return $tag === null
            ? ['label' => substr($commit, 0, 7), 'url' => "{$page}/commit/{$commit}"]
            : ['label' => $tag, 'url' => "{$page}/releases/tag/".rawurlencode($tag)];
    }
}
