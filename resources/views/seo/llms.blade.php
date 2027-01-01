# Exile to Exile

> Free, fan-made Path of Exile 2 tools - one player to another. Plan a build across the campaign, lay out the passive skill tree, generate an economy-aware loot filter, and subscribe to a patch-release webhook. Game data comes straight from Grinding Gear Games' official GGPK / patch server, except for the modifiers of unique items, which the game files don't contain: those come from Path of Building's community data.

Exile to Exile is an unofficial community project. It is not affiliated with, endorsed by, or sponsored by Grinding Gear Games. "Path of Exile 2" and all game content are trademarks of Grinding Gear Games, used here for identification only.

## Tools

- [Build planner]({{ route('planner.create') }}): plan a Path of Exile 2 build across campaign phases - gear, skill gems, passive tree and notes - import a Path of Building 2 code, generate a matching loot filter, and share a read-only link.
- [Passive tree planner]({{ route('tree') }}): plan a Path of Exile 2 passive skill tree - click to allocate, switch class and ascendancy, search nodes, and import a Path of Building 2 code.
- [Atlas tree planner]({{ route('atlas') }}): plan the Path of Exile 2 Atlas passive tree (beta) - its seven trees (Atlas, Breach, Expedition, Delirium, Ritual, Abyss, Incursion), every node with its effects and options, and search over all of them. Nothing is saved yet.

## Reading a shared build

Every shared build has a Markdown version with its full content, readable without JavaScript. Add `.md` to its link, or request the link itself with `Accept: text/markdown`:

- Build guide: `{{ url('build-planner') }}/{slug}.md` - description, and per phase the gear with modifiers, skill gems with supports, passive tree and the author's notes.
- Passive tree: `{{ url('t') }}/{slug}.md` - class, ascendancy, points, attributes, notables, keystones and jewels.

## Developers

- [PoE2 patch webhook]({{ route('patch-webhook') }}): subscribe a URL and receive an HMAC-signed POST the moment a new Path of Exile 2 client version is detected on GGG's patch server (polled every five minutes). No account, no polling on your side.
- [PoE2 patch RSS feed]({{ route('patches.feed') }}): the latest detected Path of Exile 2 client versions with the time each was first seen.
- [Exile to Exile on GitHub](https://github.com/rajtik76/exile2exile): the full source of this site, MIT-licensed.
- [@@poe2-toolkit on GitHub](https://github.com/rajtik76/poe2-toolkit): the open-source packages that power the tree - GGPK extraction, a headless geometry engine, and a WebGL renderer.

## About

- [What's new]({{ route('news') }}): new features of the site, newest first.
- [Credits and licenses]({{ route('credits') }})
- [Privacy policy]({{ route('privacy') }})
- [Terms of service]({{ route('terms') }})
