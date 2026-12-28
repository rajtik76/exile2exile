<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What is known about a commit together with a game-data release: CI was asked, it passed or
 * failed, or the data could not be downloaded and nothing was learned about the commit.
 */
enum ValidationVerdict: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Postponed = 'postponed';
}
