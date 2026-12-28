<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\GithubWorkflows;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Has the extraction service go back to the commit the site runs, after its own commit
 * failed or was rolled back: a patch released meanwhile has to be extracted with the code
 * that will serve it. The return-extraction workflow moves the branch the service is
 * deployed from.
 */
class ReturnExtractionService implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @param  string  $from  the commit of the service
     * @param  string  $to  the commit of the web app
     */
    public function __construct(public string $from, public string $to)
    {
        $this->onQueue(StageGameData::QUEUE);
    }

    /**
     * Seconds to wait between retries.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(GithubWorkflows $github): void
    {
        if (! $github->isConfigured()) {
            Log::info('The extraction service stays on its commit: no GitHub dispatch token configured.');

            return;
        }

        $github->dispatch(config()->string('services.github.return_workflow'), ['from' => $this->from, 'to' => $this->to]);
    }
}
