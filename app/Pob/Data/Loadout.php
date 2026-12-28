<?php

declare(strict_types=1);

namespace App\Pob\Data;

/**
 * One of the loadouts a Path of Building export holds: a passive tree with the items and
 * skills that belong to it.
 */
final readonly class Loadout
{
    /**
     * @param  bool  $active  Whether it is the one open in Path of Building when the build was exported.
     */
    public function __construct(
        public string $name,
        public bool $active,
        public BuildSnapshot $build,
    ) {}
}
