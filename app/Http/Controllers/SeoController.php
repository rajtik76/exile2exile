<?php

namespace App\Http\Controllers;

use App\Models\PatchRelease;
use App\Support\CanonicalUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * Serves the site's descriptors for machines (robots.txt, llms.txt, sitemap.xml and the
 * RSS feed of game patches) from Blade views so
 * every link is built from the app's own named routes and APP_URL - nothing is
 * hardcoded, so a fork or a preview deploy advertises its own host automatically.
 */
class SeoController extends Controller
{
    private const int FEED_LENGTH = 20;

    public function robots(): Response
    {
        return $this->text('seo.robots');
    }

    public function llms(): Response
    {
        return $this->text('seo.llms');
    }

    public function sitemap(): Response
    {
        return $this->xml(view('seo.sitemap', ['routes' => array_keys(config()->array('seo.pages'))]), 'application/xml');
    }

    public function patches(): Response
    {
        return $this->xml(view('seo.patches', [
            'releases' => PatchRelease::query()->latest('id')->limit(self::FEED_LENGTH)->get(),
            'page' => CanonicalUrl::for(route('patch-webhook', absolute: false)),
            'self' => CanonicalUrl::for(route('patches.feed', absolute: false)),
        ]), 'application/rss+xml');
    }

    private function xml(View $view, string $type): Response
    {
        // The XML declaration can't sit in the Blade view: `<?xml` opens PHP there.
        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".$view->render())
            ->header('Content-Type', "{$type}; charset=UTF-8");
    }

    private function text(string $view): Response
    {
        return response()->view($view)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
