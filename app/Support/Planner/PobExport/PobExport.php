<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

/**
 * A build exported for Path of Building: the code to paste into its import, and what of the
 * build is not in it, for the author to read.
 */
final readonly class PobExport
{
    /**
     * @param  list<string>  $leftOut
     */
    public function __construct(public string $code, public array $leftOut) {}
}
