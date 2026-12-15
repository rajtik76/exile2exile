<?php

declare(strict_types=1);

namespace App\Economy;

use RuntimeException;

/**
 * poe2scout did not answer usably: a timeout, a dropped connection, a server error or
 * rate limiting. An expected state of a third-party API, not a bug: the sync keeps the
 * prices it already has and logs it instead of reporting it.
 */
final class Poe2ScoutUnavailable extends RuntimeException {}
