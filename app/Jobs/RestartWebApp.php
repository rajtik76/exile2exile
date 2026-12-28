<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Deployments;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Has Coolify put a new container of the deployed commit in place of this one, so that it
 * starts with game data approved meanwhile. Coolify's restart reuses the image, and takes
 * the commit of the last successful deployment, a rolled back one included: so the job waits
 * until {@see Deployments::restartableAt()}, or it could bring the previous commit back. It
 * asks when it runs, as that may be in the container of a newer deploy than the one that
 * dispatched it.
 */
class RestartWebApp implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Over every wait for a deploy, which counts as a try too. */
    public int $tries = 30;

    public int $maxExceptions = 5;

    /** Over the waits and all the retries together. */
    public int $uniqueFor = 3 * 3600;

    /** The longest wait before looking again: a deploy meanwhile may have changed what to wait for. */
    private const int RECHECK_MINUTES = 10;

    /**
     * Seconds to wait between retries.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(Deployments $deployments): void
    {
        $restartableAt = $deployments->restartableAt();

        if ($restartableAt->isFuture()) {
            $this->release(min($restartableAt, CarbonImmutable::now()->addMinutes(self::RECHECK_MINUTES)));

            return;
        }

        $release = $deployments->waitingRelease();

        // The container started with the newest data already.
        if ($release === null) {
            return;
        }

        $url = config()->string('services.coolify.url');
        $token = config()->string('services.coolify.token');
        $application = config()->string('services.coolify.application');

        if ($token === '' || $application === '') {
            Log::warning("Release {$release} waits for a restart of the web app: Coolify is not configured.");

            return;
        }

        Http::withToken($token)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(30)
            ->post("{$url}/api/v1/applications/{$application}/restart")
            ->throw();
    }
}
