<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>Path of Exile 2 patches - {{ config('app.name') }}</title>
    <link>{{ $page }}</link>
    <description>Every new Path of Exile 2 client version, as soon as this site sees it on the official patch server.</description>
    <language>en</language>
    <atom:link href="{{ $self }}" rel="self" type="application/rss+xml" />
@foreach ($releases as $release)
    <item>
        <title>Path of Exile 2 patch {{ $release->version }}</title>
        <link>{{ $page }}</link>
        <guid isPermaLink="false">poe2-patch-{{ $release->version }}</guid>
        <pubDate>{{ $release->created_at?->toRssString() }}</pubDate>
        <description>Client version {{ $release->version }} is live on the official patch server.</description>
    </item>
@endforeach
</channel>
</rss>
