<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The one public address of a path: APP_URL's host, whichever domain the request
 * came in on, so every domain the app answers on points search engines at the same
 * page. Query strings are never part of it.
 */
final class CanonicalUrl
{
    public static function for(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    public static function current(): string
    {
        return self::for(request()->path());
    }
}
