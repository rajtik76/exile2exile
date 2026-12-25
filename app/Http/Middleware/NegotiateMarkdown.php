<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers a page's own URL with its Markdown when the client asks for that before HTML
 * (`Accept: text/markdown`), as AI agents do. The page's controller has a `showMarkdown`
 * action taking the route's parameters, the one its `.md` URL runs.
 */
final class NegotiateMarkdown
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $response = $route instanceof Route && self::wantsMarkdown($request)
            ? app()->call($route->getControllerClass().'@showMarkdown', $route->parameters())
            : $next($request);

        // One URL, two answers: a cache must keep them apart.
        return $response->setVary('Accept', false);
    }

    /**
     * Only a client that names the type gets it: a wildcard is a browser's.
     */
    private static function wantsMarkdown(Request $request): bool
    {
        $types = $request->getAcceptableContentTypes();
        $markdown = array_search('text/markdown', $types, true);
        $html = array_search('text/html', $types, true);

        return $markdown !== false && ($html === false || $markdown < $html);
    }
}
