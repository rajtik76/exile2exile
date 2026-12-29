<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Pob\GameData\GameDataStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Process;

use function Illuminate\Support\php_binary;

/**
 * Builds the derived game-data indices a request found missing and could not build itself
 * (see {@see GameDataStore::rememberedEntry}).
 */
class WarmGameDataCache implements ShouldQueue
{
    use Queueable;

    private const int WARM_TIMEOUT_SECONDS = 80;

    public int $tries = 3;

    /** @var list<int> seconds before each further try: what slowed one down may have passed by then */
    public array $backoff = [30, 120];

    /** Under the queue's retry_after, so that no other worker takes it up meanwhile. */
    public int $timeout = self::WARM_TIMEOUT_SECONDS + 5;

    /**
     * @param  ?string  $archive  the patch of an archived era's release, null for the live data
     */
    public function __construct(public ?string $archive = null) {}

    /** In a process of its own: decoding the data takes more memory than a worker has. */
    public function handle(): void
    {
        Process::path(base_path())
            ->timeout(self::WARM_TIMEOUT_SECONDS)
            ->run([php_binary(), 'artisan', 'poe2:warm-game-data', ...($this->archive === null ? [] : ["--archive={$this->archive}"])])
            ->throw();
    }
}
