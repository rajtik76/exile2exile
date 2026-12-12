<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($routes as $route)
    <url><loc>{{ \App\Support\CanonicalUrl::for(route($route, absolute: false)) }}</loc></url>
@endforeach
</urlset>
