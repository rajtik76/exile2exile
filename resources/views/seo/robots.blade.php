# Exile to Exile - free Path of Exile 2 tools
# {{ config('app.url') }}

User-agent: *
Allow: /
# The dev-only render harness isn't worth indexing.
Disallow: /test/

Sitemap: {{ \App\Support\CanonicalUrl::for('sitemap.xml') }}
