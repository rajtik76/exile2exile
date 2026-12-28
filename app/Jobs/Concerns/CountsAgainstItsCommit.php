<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

/**
 * For a job of the extraction service whose last failure rejects a commit. A deploy hands the
 * queue over to another commit, and the tries a job has used up stay with it: so a job
 * dispatched under another commit starts over, instead of counting against this one.
 */
trait CountsAgainstItsCommit
{
    /** The commit that dispatched the job; '' in one queued before commits were recorded. */
    public string $commit = '';

    private function isInherited(): bool
    {
        return $this->commit !== config()->string('app.commit');
    }

    /** Dispatch the same job anew, with all of its tries. */
    abstract private function startOver(): void;
}
