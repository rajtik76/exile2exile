<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Filter\Neversink\NeversinkFilterRepository;
use App\Filter\Neversink\NeversinkGithubSource;
use App\Filter\Neversink\NeversinkReleases;
use App\Filter\Neversink\NeversinkReleaseValidator;
use App\Filter\Neversink\NeversinkStrictness;
use App\Filter\Neversink\NeversinkStyle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Bring the loot filters' NeverSink base up to NeverSink's latest GitHub release (schedule in
 * routes/console.php). A new release is unpacked into staging and goes live only once
 * {@see NeversinkReleaseValidator} finds nothing wrong; otherwise, and whenever GitHub is
 * unreachable, the filters keep the release they already have.
 */
#[Signature('poe2:sync-neversink')]
#[Description('Fetch the latest NeverSink filter release and make it live once it checks out')]
class SyncNeversinkFilters extends Command
{
    public function handle(NeversinkGithubSource $source, NeversinkReleases $releases, NeversinkReleaseValidator $validator): int
    {
        try {
            $tag = $source->latestTag();
        } catch (Throwable $e) {
            $this->error("Could not look up the latest NeverSink release: {$e->getMessage()}");
            Log::warning('The latest NeverSink release could not be looked up.', ['error' => $e->getMessage()]);

            return self::FAILURE;
        }

        if (! NeversinkReleases::isValidTag($tag)) {
            $this->error("Refusing the NeverSink release tag \"{$tag}\".");
            Log::error("The NeverSink release tag \"{$tag}\" is not one the site can use.");

            return self::FAILURE;
        }

        $live = $releases->currentTag() ?? $this->vendoredTag($validator) ?? 'none';

        if ($tag === $live) {
            $this->info("NeverSink {$tag} is already live.");

            return self::SUCCESS;
        }

        $isDownloaded = false;
        $archive = tempnam(sys_get_temp_dir(), 'neversink-').'.tar.gz';

        try {
            $source->downloadArchive($tag, $archive);
            $isDownloaded = true;
            $staging = $releases->stage($tag, $archive);
        } catch (Throwable $e) {
            $releases->discard($tag);
            $this->error("Could not fetch NeverSink {$tag}: {$e->getMessage()}");

            // GitHub being down is expected, an archive that cannot be unpacked is not.
            if ($isDownloaded) {
                report($e);
            } else {
                Log::warning("NeverSink {$tag} could not be downloaded.", ['error' => $e->getMessage()]);
            }

            return self::FAILURE;
        } finally {
            @unlink($archive);
            @unlink(substr($archive, 0, -strlen('.tar.gz')));
        }

        $problems = $validator->problems(
            $staging,
            $releases->currentPath() ?? NeversinkFilterRepository::vendoredPath(),
        );

        if ($problems !== []) {
            $releases->discard($tag);
            $this->error("NeverSink {$tag} failed its checks, {$live} stays live:");

            foreach ($problems as $problem) {
                $this->line("  {$problem}");
            }

            report(new RuntimeException("NeverSink {$tag} failed its checks: ".implode('; ', array_slice($problems, 0, 10))));

            return self::FAILURE;
        }

        $releases->promote($tag);
        $releases->prune();

        $this->info("NeverSink {$tag} is live (was {$live}).");

        return self::SUCCESS;
    }

    /**
     * The version of the vendored copy, read from its default filter's header. A header that
     * drops the tag's letter (0.10.4 for 0.10.4a) only costs one fetch of a release that then
     * goes live under its tag.
     */
    private function vendoredTag(NeversinkReleaseValidator $validator): ?string
    {
        $path = sprintf(
            '%s/%s/%s.filter',
            NeversinkFilterRepository::vendoredPath(),
            NeversinkStyle::default()->value,
            NeversinkStrictness::default()->value,
        );
        $head = is_file($path) ? (string) file_get_contents($path, length: 1024) : '';

        return $validator->stamp($head, 'VERSION');
    }
}
