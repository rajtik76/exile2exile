<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Static pages
    |--------------------------------------------------------------------------
    |
    | Title and description per route name, rendered into the HTML head on the
    | server so link previews (Discord, Reddit, ...) that read raw HTML get them.
    | Titles match the pages' own <Head> titles. These pages also make up the
    | sitemap. Pages with their own `meta` prop (shared trees, plans) override it.
    |
    */

    'pages' => [
        'home' => [
            'title' => 'Free Path of Exile 2 tools',
            'description' => 'Free Path of Exile 2 tools: plan your build and passive tree, import from Path of Building and get a matching loot filter. No ads, no account.',
        ],
        'tree' => [
            'title' => 'PoE2 Passive Skill Tree',
            'description' => 'Plan a Path of Exile 2 passive skill tree: allocate nodes, pick a class and ascendancy, search the tree, import a Path of Building code and share a link. Free, no account.',
        ],
        'atlas' => [
            'title' => 'PoE2 Atlas Tree Planner',
            'description' => 'Plan your Path of Exile 2 Atlas passive tree: Atlas, Breach, Expedition, Delirium, Ritual, Abyss and Incursion with every node, option and point count. Free, no account.',
        ],
        'planner.create' => [
            'title' => 'PoE2 Build Planner',
            'description' => 'Plan a Path of Exile 2 build: gear, skill gems and passive tree. Import from Path of Building, get a matching loot filter and share it. Free, no account.',
        ],
        'patch-webhook' => [
            'title' => 'PoE2 patch alerts',
            'description' => 'Know when a new Path of Exile 2 patch is out: an RSS feed for your reader and a free signed webhook for developers. No account, no emails.',
        ],
        'news' => [
            'title' => 'What\'s new',
            'description' => 'New features of Exile to Exile, the free Path of Exile 2 build planner and passive tree planner, newest first.',
        ],
        'contact' => [
            'title' => 'Bug reports and contact',
            'description' => 'Write to the author of Exile to Exile: report a bug, ask a question or suggest a feature. No account needed.',
        ],
        'credits' => [
            'title' => 'Credits & Licenses',
            'description' => 'Where the data and tools behind Exile to Exile come from: Grinding Gear Games game files, NeverSink\'s loot filter, poe2scout prices and Path of Building.',
        ],
        'privacy' => [
            'title' => 'Privacy Policy',
            'description' => 'Privacy policy of Exile to Exile, a free, fan-made set of Path of Exile 2 tools.',
        ],
        'terms' => [
            'title' => 'Terms of Service',
            'description' => 'Terms of service of Exile to Exile, a free, fan-made set of Path of Exile 2 tools.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pages kept out of search results
    |--------------------------------------------------------------------------
    |
    | Route name patterns: editors and unlock forms (private working copies),
    | the stats page and the dev-only render harness.
    |
    */

    'noindex' => ['*.edit', '*.unlock', 'planner.convert', 'stats', 'test.*'],

];
