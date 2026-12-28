<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What CI says about a commit together with a game-data release: asked, passed or failed.
 */
enum ValidationVerdict: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
