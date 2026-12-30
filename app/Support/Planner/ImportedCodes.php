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
        $id = self::id($code);

        Cache::put($this->key($id), ['code' => $code, 'importedAt' => now()->toIso8601String()], now()->addDays(self::DAYS_KEPT));

        return $id;
    }

    /**
     * The code as a build's columns; none for a build not imported anew. One no longer held
     * takes away the code of the import before it, which the build is not of.
     *
     * @param  ?string  $stored  the code the build has
     * @return array{imported_code?: ?string, imported_at?: ?CarbonImmutable}
     */
    public function columns(?string $id, ?string $stored = null): array
    {
        if ($id === null) {
            return [];
        }

        $import = Cache::get($this->key($id));

        return match (true) {
            is_array($import) => ['imported_code' => $import['code'], 'imported_at' => CarbonImmutable::parse($import['importedAt'])],
            $stored !== null && self::id($stored) === $id => [],
            default => ['imported_code' => null, 'imported_at' => null],
        };
    }

    private static function id(string $code): string
    {
        return hash('sha256', $code);
    }

    private function key(string $id): string
    {
        return "planner.imported-code.{$id}";
    }
}
