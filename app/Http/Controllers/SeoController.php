<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Serves the SEO descriptors (robots.txt, llms.txt, sitemap.xml) from Blade views so
 * every link is built from the app's own named routes and APP_URL - nothing is
 * hardcoded, so a fork or a preview deploy advertises its own host automatically.
 */
class SeoController extends Controller
{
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
        // The XML declaration can't sit in the Blade view: `<?xml` opens PHP there.
        $urls = view('seo.sitemap', ['routes' => array_keys(config()->array('seo.pages'))])->render();

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".$urls)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function text(string $view): Response
    {
        return response()->view($view)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
