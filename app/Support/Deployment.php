<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * One container of the web app: the commit it runs and the game-data release it serves.
 */
final readonly class Deployment
{
    /**
     * @param  ?string  $commit  null for a web app from before deployments were recorded
     * @param  ?CarbonImmutable  $seenAt  its last sign of life, null until it first served
     * @param  array<string, string>  $schemas  the cache schemas its code reads ({@see GameDataCacheSchemas})
     */
    public function __construct(
        public ?string $commit,
        public string $release,
        public CarbonImmutable $startedAt,
        public ?CarbonImmutable $seenAt = null,
        public array $schemas = [],
    ) {}
}
