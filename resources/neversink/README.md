# NeverSink filter (vendored)

This directory holds NeverSink's Indepth Loot Filter for Path of Exile 2, vendored
verbatim and used under the MIT License (see `LICENSE`, Copyright (c) 2026 NeverSink).

Source: https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2
Vendored version: 1.0.1a (STYLE variants except CUSTOMSOUNDS; the root filters are `default`).

## How it's used

The loot-filter generator treats an unmodified NeverSink filter as its base: with no
changes, the downloaded filter behaves exactly like NeverSink's. The app then edits only
_what to highlight_ on top of that base - driven by live poe2scout economy prices and the
player's build (equipment, passive tree, gems) - by prepending override blocks, so the
game's first-match-wins rule lets those decisions win while NeverSink's body is untouched.

The filter's design, colour themes (STYLE variants) and strictness levels are NeverSink's,
kept 1:1. The economy determination and build-aware highlighting are the app's own.

Do not hand-edit these files: they are dropped in verbatim so attribution stays exact and
updates are a clean re-vendor.

## Updates

Production does not wait for a re-vendor: `php artisan poe2:sync-neversink` (hourly) fetches
NeverSink's latest GitHub release into `storage/game-data/neversink`, checks every style and
strictness, and only then makes it live. This copy is the fallback until a release has been
synced, and the base for local development and tests.
