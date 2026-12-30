<?php

declare(strict_types=1);

namespace App\Support\Planner;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The Path of Building codes imported lately, held until the build made of one is saved.
 * The browser gets only the id: a code nobody saves is gone after {@see DAYS_KEPT} days.
 */
final class ImportedCodes
{
    private const int DAYS_KEPT = 7;

    /** Hold a code just imported and give the id to find it by. */
    public function remember(string $code): string
    {
        $id = hash('sha256', $code);

        Cache::put($this->key($id), ['code' => $code, 'importedAt' => now()->toIso8601String()], now()->addDays(self::DAYS_KEPT));

        return $id;
    }

    /**
     * The code as a build's columns, none where it is not held (any more).
     *
     * @return array{imported_code?: string, imported_at?: CarbonImmutable}
     */
    public function columns(?string $id): array
    {
        $import = $id === null ? null : Cache::get($this->key($id));

        return is_array($import)
            ? ['imported_code' => $import['code'], 'imported_at' => CarbonImmutable::parse($import['importedAt'])]
            : [];
    }

    private function key(string $id): string
    {
        return "planner.imported-code.{$id}";
    }
}
