<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Deployments;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Has Coolify put a new container of the deployed commit in place of this one, so that it
 * starts with game data approved meanwhile. Coolify's restart reuses the image, and takes
 * the commit of the last successful deployment, a rolled back one included: so dispatch it
 * with a delay until {@see Deployments::settledAt()}, or it could bring the previous commit back.
 */
class RestartWebApp implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Over the delay and all the retries together. */
    public int $uniqueFor = 3600;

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
        $release = $deployments->waitingRelease();

        // The container started with the newest data already, or a newer commit is on its way.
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
