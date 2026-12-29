<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\GithubTags;
use App\Support\SiteRelease;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Find which release the deployed commit is, for the footer (schedule in routes/console.php).
 * Asks GitHub until the commit has its tag, then never again.
 */
#[Signature('site:look-up-release')]
#[Description('Find the release tag of the deployed commit on GitHub')]
class LookUpSiteRelease extends Command
{
    public function handle(SiteRelease $release, GithubTags $tags): int
    {
        $commit = $release->commit();

        if ($commit === null || $release->tag($commit) !== null) {
            return self::SUCCESS;
        }

        try {
            $tag = $tags->ofCommit($release->repository(), $commit);
        } catch (Throwable $e) {
            $this->error("Could not look up the release of the site: {$e->getMessage()}");
            Log::warning('The release of the site could not be looked up.', ['error' => $e->getMessage()]);

            return self::FAILURE;
        }

        if ($tag === null) {
            $this->info("Commit {$commit} has no release yet.");

            return self::SUCCESS;
        }

        $release->record($commit, $tag);
        $this->info("The site runs {$tag}.");

        return self::SUCCESS;
    }
}
