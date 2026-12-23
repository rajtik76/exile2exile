<?php

namespace App\Jobs;

use App\Support\GameDataProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Process;

use function Illuminate\Support\php_binary;

/**
 * Builds the derived game-data indices into the cache (see the poe2:warm-game-data
 * command): of the live data after a release goes live, or of a release directory
 * before it does, so no web request has to.
 *
 * Runs the command in its own process rather than inline: the data version every cache
 * key carries is read at config-load time, and a long-running queue worker still holds
 * the one from before the swap.
 */
class WarmGameDataCache implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public ?string $root = null) {}

    public function handle(): void
    {
        $command = [php_binary(), 'artisan', 'poe2:warm-game-data'];

        if ($this->root !== null) {
            $command[] = "--root={$this->root}";
        }

        Process::path(base_path())
            ->timeout(600)
            ->run($command)
            ->throw();
    }

    /** Out of tries: a release not warmed never gets to CI. The live data is unharmed. */
    public function failed(): void
    {
        if ($this->root !== null) {
            app(GameDataProgress::class)->failed();
        }
    }
}
