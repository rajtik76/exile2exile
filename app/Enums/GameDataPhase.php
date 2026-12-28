<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where the refresh of the site's game data stands: waiting for its extraction,
 * extracting, waiting for CI's verdict, about to go live, live, or failed.
 */
enum GameDataPhase: string
{
    case Queued = 'queued';
    case Extracting = 'extracting';
    case Checking = 'checking';
    case Deploying = 'deploying';
    case Updated = 'updated';
    case Failed = 'failed';

    /** Minutes the phase may last; one that lasts longer has died without a word. */
    public function limitMinutes(): ?int
    {
        return match ($this) {
            // Past the time it is due.
            self::Queued => 15,
            // Over the extraction's own timeout (StageGameData), with room to pack and warm.
            self::Extracting => 40,
            // Over the data-contract job's timeout, with room for a runner to come free.
            self::Checking => 30,
            // Over a build of the image and the start of a container, past the time it is due.
            self::Deploying => 30,
            self::Updated, self::Failed => null,
        };
    }

    /** Minutes an outcome stays on show; null for a phase that still runs. */
    public function shownMinutes(): ?int
    {
        return match ($this) {
            self::Updated => 60,
            self::Failed => 24 * 60,
            default => null,
        };
    }

    public function isRunning(): bool
    {
        return $this->limitMinutes() !== null;
    }
}
