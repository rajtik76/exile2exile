<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="tree-asset-version" content="{{ $treeAssetVersion ?? '' }}">
        <meta name="app-name" content="{{ config('app.name') }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: #080e14;
            }
        </style>

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        {{-- The landing's title is set in Fontin: found only through the stylesheet, it
             arrives after the first paint and moves the title as it swaps in. --}}
        @if($page['component'] === 'welcome')
            @foreach(['Regular', 'Italic'] as $cut)
                <link rel="preload" as="font" type="font/ttf" href="{{ Vite::asset("resources/fonts/fontin/Fontin-{$cut}.ttf") }}" crossorigin>
            @endforeach
        @endif

        {{-- Per-page AI/SEO metadata, server-rendered so it survives a raw fetch
             (no SSR): pages that expose a machine-readable document (e.g. a shared
             build) set a `meta` prop with a digest and a link to its JSON.

             Kept OUTSIDE <x-inertia::head>: the description/link aren't managed by
             Inertia's client head manager, so it must not reconcile them away on
             hydration. Only the title lives inside, where Inertia owns it. --}}
        @php($meta = data_get($page ?? [], 'props.meta'))
        @isset($meta['description'])
            <meta name="description" content="{{ $meta['description'] }}">
        @endisset
        @isset($meta['alternateJson'])
            <link rel="alternate" type="application/json" href="{{ $meta['alternateJson'] }}" title="Machine-readable build data">
        @endisset
        @isset($meta['alternateMarkdown'])
            <link rel="alternate" type="text/markdown" href="{{ $meta['alternateMarkdown'] }}" title="The whole build as Markdown">
        @endisset
        @if(request()->routeIs('patch-webhook'))
            <link rel="alternate" type="application/rss+xml" href="{{ \App\Support\CanonicalUrl::for(route('patches.feed', absolute: false)) }}" title="Path of Exile 2 patches">
        @endif
        <link rel="canonical" href="{{ \App\Support\CanonicalUrl::current() }}">
        @if(request()->routeIs(config('seo.noindex')))
            <meta name="robots" content="noindex">
        @endif

        {{-- Link previews (Discord, Reddit, X...): crawlers read the raw HTML,
             so these stay server-rendered like the metadata above. --}}
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:title" content="{{ $meta['title'] ?? config('app.name') }}">
        @isset($meta['description'])
            <meta property="og:description" content="{{ $meta['description'] }}">
        @endisset
        <meta property="og:url" content="{{ \App\Support\CanonicalUrl::current() }}">
        <meta property="og:image" content="{{ \App\Support\CanonicalUrl::for('og-image.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="Exile to Exile - Path of Exile 2 build planner, with a passive tree and a character's gear">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:image" content="{{ \App\Support\CanonicalUrl::for('og-image.png') }}">

        {{-- Umami tracker, proxied through this origin (docker/nginx.conf).
             Query strings are dropped because edit links carry ?token=, and
             pages with a token in the path never load the tracker. --}}
        @php($umamiWebsiteId = config('analytics.umami_website_id'))
        @if($umamiWebsiteId && ! request()->routeIs('stats'))
            <script defer src="/p/s.js" data-website-id="{{ $umamiWebsiteId }}" data-domains="{{ parse_url(config('app.url'), PHP_URL_HOST) }}" data-exclude-search="true"></script>
        @endif

        {{-- The class catalog names the class portraits these pages show above the
             fold: fetch it with the HTML, not after the page's JS. Same URL and CORS
             mode as the app's fetch(), or the browser downloads it twice; only on
             pages that read it, or it warns about an unused preload. --}}
        @if(\Illuminate\Support\Str::is(['planner/edit', 'planner/show', 'tree', 'tree/*', 'test/class-portraits'], $page['component']))
            <link rel="preload" href="{{ \Illuminate\Support\Str::after(\App\Tree\ClassCatalog::PATH, 'public') }}{{ ($treeAssetVersion ?? '') !== '' ? '?v='.$treeAssetVersion : '' }}" as="fetch" crossorigin>
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ isset($meta['title']) ? $meta['title'].' - '.config('app.name') : config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        {{-- Server-rendered build summary for machine readers. Rendered OUTSIDE
             #app so React never wipes it, and `sr-only` (off-screen, not
             display:none/aria-hidden) so it stays in the raw HTML a markdown fetch
             reads while staying invisible to sighted users. This is the one layer
             that survives every fetch path: no head meta, no scripts, no JS. --}}
        @php($summary = data_get($page ?? [], 'props.summary'))
        @isset($summary)
            <div class="sr-only">
                <h1>{{ $summary['class'] }}@if ($summary['ascendancy']) - {{ $summary['ascendancy'] }}@endif - Path of Exile 2 passive tree build</h1>
                <p>Class: {{ $summary['class'] }}. Ascendancy: {{ $summary['ascendancy'] ?? 'none' }}. {{ $summary['pointsAllocated'] }} passive points allocated. Attributes from passives - Strength {{ $summary['attributes']['str'] }}, Dexterity {{ $summary['attributes']['dex'] }}, Intelligence {{ $summary['attributes']['int'] }}, unspecified {{ $summary['attributes']['unspecified'] }}@foreach ($summary['attributeOptions'] as $option => $count), {{ $option }} {{ $count }}@endforeach.</p>
                @if (! empty($summary['notables']))
                    <p>Notable passives: {{ implode(', ', $summary['notables']) }}.</p>
                @endif
                @if (! empty($summary['keystones']))
                    <p>Keystones: {{ implode(', ', $summary['keystones']) }}.</p>
                @endif
                @isset($meta['alternateJson'])
                    <p>Full machine-readable build data for this build is available as JSON at: <a href="{{ $meta['alternateJson'] }}">{{ $meta['alternateJson'] }}</a></p>
                @endisset
            </div>
        @endisset
        @isset($meta['alternateMarkdown'])
            <div class="sr-only">
                @empty($summary)
                    {{-- The other pages render an h1 of their own. --}}
                    @if ($page['component'] === 'tree/shared')
                        <h1>{{ $meta['title'] }}</h1>
                    @else
                        <p>{{ $meta['title'] }}</p>
                    @endif
                    <p>{{ $meta['description'] }}</p>
                @endempty
                <p>The whole build as Markdown, readable without JavaScript: <a href="{{ $meta['alternateMarkdown'] }}">{{ $meta['alternateMarkdown'] }}</a></p>
            </div>
        @endisset
        <x-inertia::app />
    </body>
</html>
