<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Tells whether game data was built by the extractor this deploy ships. Extracted data
 * is stamped with the fingerprint of the extractor that built it (`extractor` in
 * version.json), computed by the same script that is asked here.
 */
class ExtractorFingerprint
{
    /** The shipped extractor's fingerprint, or null when it cannot be told. */
    public function current(): ?string
    {
        try {
            $fingerprint = trim(Process::path(base_path())
                ->timeout(30)
                ->run(['node', 'tools/poe-data-extract/fingerprint.mjs'])
                ->throw()
                ->output());
        } catch (Throwable $e) {
            // The patch watcher asks on its way to announcing a patch: never stop it.
            Log::warning('The extractor fingerprint could not be read.', ['error' => $e->getMessage()]);

            return null;
        }

        if (preg_match('/^[0-9a-f]{12}$/', $fingerprint) !== 1) {
            Log::warning('The extractor fingerprint is malformed.', ['output' => $fingerprint]);

            return null;
        }

        return $fingerprint;
    }

    /**
     * Whether data stamped with `$stamped` needs re-extracting. Data without a stamp
     * predates it, so it does; an unknown current extractor never condemns any data.
     */
    public function isOutdated(?string $stamped): bool
    {
        $current = $this->current();

        return $current !== null && $current !== $stamped;
    }
}
