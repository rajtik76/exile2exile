<img src="public/favicon.svg" width="72" align="left" alt="E2E logo">

# Exile to Exile

*A free, open-source companion for Path of Exile 2 builds.*

<br clear="left">


[![Tests](https://github.com/rajtik76/exile2exile/actions/workflows/tests.yml/badge.svg)](https://github.com/rajtik76/exile2exile/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

**Live:** https://poe2.rajtik.com (also https://poe.rajtik.com)

A set of Path of Exile 2 tools in one place: plan a whole build from Act I to
the endgame, import one from Path of Building, share it with a link, get a loot
filter made for it, and hear about new patches as they ship. No ads, no
accounts, nothing to buy. It's a fan project, free and open source.

## Features

### Build planner

The whole build in one guide: gear, skills, passive tree and notes.

- **Phases** - one set of gear, gems and tree for each part of the game, from
  Act I to Early Endgame, plus up to ten phases of your own. Or switch phases
  off and plan a single setup.
- **Gear** - every equipment slot including flasks, charms and weapon sets. Pick
  a base or a unique, then its modifiers and rolls, runes, jewels, quality,
  catalysts, corruptions, instilled passives, and which modifiers are fractured,
  crafted, desecrated or Bloodforged. A Martial Artist's unique gloves can be shown
  as the Fists of Stone they turn into, and the runes tattooed on the body picked.
  Transcendent limbs have slots of their own.
- **Items from the game** - copy an item in the game with Ctrl+C and paste it
  into a slot. It goes in only if every line was read and the game allows such
  an item; otherwise the planner says what does not fit.
- **Skills** - skill gems with their supports, level, quality and corruption,
  next to the skills granted by items and the ascendancy, each with what grants it
  and the weapon sets it is used with. The support gem
  capacity follows the attributes counted from the gear and the tree. Where they
  cannot be counted for certain, an imported build shows its own until its gear or
  tree is changed.
- **Priorities** - mark which gear to get first and which notables to take first.
- **Notes** - Markdown with gem, rune and unique references that show the game's
  tooltip.

### Passive tree

- The full interactive tree with every class and ascendancy, weapon set points,
  jewel radii and point budgets.
- Quest rewards on the ring around the class: take them, and pick an option where a
  quest offers more.
- Jewels in the tree's sockets: pick a base or a unique jewel and its modifiers,
  as the game allows them, and see its radius on the tree. A build plan lists
  them under the tree, each with its place on it.
- Search by node name or stat, regular expressions included.
- Works on its own page, no build plan needed, or as a part of every phase of a
  build.

### Atlas tree (beta)

- The Atlas' own passive tree: all seven of its trees (Atlas, Breach, Expedition,
  Delirium, Ritual, Abyss, Incursion), each with its own points.
- The game's tooltip on every node; where a node offers options, pick one in it.
- Search over all seven trees at once.
- Nothing is saved yet: the points are gone once the page is closed.

### Path of Building import

Paste a Path of Building 2 export code or a [pobb.in](https://pobb.in) link. The
build planner takes over the gear, gems, tree and quest rewards and lists what it
had no place for. What it cannot show or edit yet, such as Path of Building's Config,
it keeps for the export. The code itself is stored with the
saved build, for me to look into problems, and is never sent to the browser. Every loadout of the export becomes a phase, paired as Path of
Building pairs them: by the same name or the same `{1}` mark. The tree page takes just the
tree and its jewels. A line the game's data does not know stays as text, marked in the
item's tooltip.

### Path of Building export

A build or a tree goes the other way too: "PoB code" gives a code to paste into Path
of Building 2. Authors have it in both editors, readers on every shared build and
tree of the current game version. Every phase becomes a loadout of its name; notes,
the gearing order and the order of notables go to the Notes. What Path of Building
gets otherwise than the plan has it is listed beside the code.

### Loot filter

Every saved build has its own in-game filter to download. It starts from
[NeverSink's filter](https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2)
and adds highlights on top:

- the bases and modifiers your build looks for,
- runes, omens, essences, other stackables and uniques worth at least a quarter
  of a Divine Orb at the league's market prices. Orbs and anything cheaper keep
  NeverSink's own look and sound.

You choose one of NeverSink's colour themes and any of its seven strictness
levels, see a preview, and can hide whole categories of drops. One level
downloads as a `.filter` file, several as a ZIP of them. `/filter/economy`
serves the same filter with the price highlights only.

### Sharing

- Builds and trees are saved without an account. Anyone with the link can read
  them; editing or deleting takes the secret edit token you get when saving.
- Unsaved work is kept as a draft in your browser. If another version was saved in
  the meantime, the editor asks which one to open. A draft from an older version of the
  site is converted by the server when you open it, without being stored there.
- Every shared page has a Markdown version for AI assistants and scripts: add
  `.md` to the link, or request it with `Accept: text/markdown`. Trees also have
  a `.json` summary.
- Builds from an older game version stay readable on the data of that version and
  can be converted to the current one (see [Game eras](#game-eras)).

### What's new

`/news` shows the bigger new features, newest first. The newest one is also
announced on the landing page, for 30 days or until the visitor closes the notice.
The entries are written by hand in `resources/js/lib/news.ts`, with their pictures
and videos in `resources/images/news`. An entry comes out together with its feature;
bug fixes, small changes and game data updates get none.

### Contact

`/contact` takes bug reports and other messages. They are queued encrypted and sent by
email to `MAIL_CONTACT_TO`; nothing else is stored.

### When something breaks

An item, a gem or a whole section that cannot be drawn never takes the page down:
a short message stands in its place and the rest of the build stays. The browser
sends the error to `POST /api/client-errors`, which passes it on to the error
tracker with the page, the part and the game patch. Reports from crawlers are
dropped.

### Patch alerts

An RSS feed at `/patches.rss` lists the detected PoE2 patches.

For developers there is a webhook: subscribe a URL and get a signed POST when a
new PoE2 patch ships. The patch server is checked every five minutes. The app's
`/patch-webhook` page documents the API.

## Tech stack

- **Backend:** Laravel 13, PHP 8.4
- **Database/cache/queue:** PostgreSQL, Redis
- **Frontend:** Inertia v3, React 19, TypeScript, Tailwind v4, shadcn/ui, Vite, server-side rendering
- **Tests:** Pest 5 (Unit/Feature/Contract), Vitest, E2E via Pest's Browser plugin (Playwright)
- Built on Laravel's React starter kit.
- **AI-assisted:** written with the help of AI coding tools. I review every change and take responsibility for all of it.

A map of the codebase lives in [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

## Game data

All PoE2 game data - passive tree, gems, items, mods and icons - is extracted
straight from the official GGPK / patch server by
[poe2-toolkit](https://github.com/rajtik76/poe2-toolkit) - my own open-source (MIT)
`@poe2-toolkit/*` npm packages for framework-agnostic GGPK extraction - driven from the pipeline in
[`tools/poe-data-extract`](tools/poe-data-extract). No third-party data dumps or
scrapes. Market prices come from [poe2scout](https://poe2scout.com). The loot
filter builds on [NeverSink's filter](https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2):
`poe2:sync-neversink` checks for a new release every hour and switches to it only
once every style and strictness checks out. The copy in
[`resources/neversink`](resources/neversink) is the fallback.

One documented exception: unique item mods aren't in GGG's own data files - the
game composes a unique's rolls at runtime rather than shipping them in the
patch. The `poe2:sync-pob-uniques` command refreshes them daily from
[Path of Building](https://github.com/PathOfBuildingCommunity/PathOfBuilding-PoE2)'s
community-maintained data (MIT, see [`resources/pob-uniques`](resources/pob-uniques))
into `storage/game-data/pob-uniques`, outside the GGPK releases so a
new one never touches it - unique mods update on their own cadence, not the
patch cycle. The few jewels that draw from a whole pool of modifiers, the
modifiers a Martial Artist's gloves turn into, and the Vaal modifiers of corrupted
uniques do come from the GGPK. Full credits on the app's Credits & Licenses page.

### From patch to production

Game data is not committed to this repository. The web app is deployed last, once its
data is ready: a commit goes live only together with a data release that passed CI with
it, byte for byte. There is one way to production, for a push and for a new game patch
alike.

```mermaid
sequenceDiagram
    participant Git as GitHub
    participant Ext as Extraction service
    participant CI as data-contract.yml
    participant Web as Web app

    alt push to main
        Git->>Git: tests.yml green -> branch extraction moves to the commit
        Git->>Ext: Coolify deploys the commit
    else new game patch
        Web->>Web: poll GGG's patch server (every 5 min), Discord + webhooks
        Web->>Ext: queue the extraction
    end
    opt no release of this extractor for the patch yet
        Ext->>Ext: extract into a new release, pack tarball + sha256
    end
    Ext->>Ext: warm the caches with the commit's code
    Ext->>CI: validate (commit, release, sha256)
    CI->>Web: download the release tarball
    CI->>CI: verify checksum, run the commit's Contract suite on it
    alt green
        CI->>Web: POST /api/data/approve (commit, release)
        CI->>Git: branch production moves to the commit
        Git->>Web: Coolify deploys the commit
        Note over Web: the site runs the commit already (new patch):<br/>it has Coolify restart it, without a build
    else red
        CI->>Web: POST /api/data/reject - nothing is deployed
    end
```

How it holds together:

- A web container attaches the newest release approved for its commit when it first starts
  (`poe2:attach-game-data`) and serves it for its whole life. Without one it does not
  start, and the previous container keeps serving. So does a failed backup, migration or
  cache warm-up.
- The frontend files of a replaced build stay on the volume for 30 days
  (`previous-builds/`, [`docker/keep-build-assets.sh`](docker/keep-build-assets.sh)), so a
  page opened before a deploy keeps working.
- Every extraction is a release of its own (`<version>-<time>`), so re-extracting the live
  patch goes live the same way a new patch does.
- The Contract suite ([`tests/Contract`](tests/Contract)) guards the app <-> data contract
  against the real extract: tree structure, icons on disk, PoB import, seeded plans. CI
  never touches the GGPK, it validates the exact artifact the server staged.
- The `production` branch only moves forward, so a validation that finishes late does not
  bring an older commit back. A restart waits while another commit approved within the last
  hour may still be on its way, and is dropped when that one goes live.
- A release approved while a container was starting goes live by a restart about ten minutes
  after that start, once Coolify counts its deploy as finished.
- A commit is rejected with a release only when its Contract suite is red, or when it cannot
  extract the data or build their caches. A run that breaks before the suite, say on a
  registry that is down, or a GitHub that does not answer leaves the pair unanswered, and it
  is asked about again. So does a download from GGG that keeps failing. A pair that passed once stays approved.
- A new commit is validated with the newest patch. When that fails, it is tried with the
  patch the site is on, so a patch nothing can handle yet does not hold every deploy up.
- The extraction of a new patch starts ten minutes after its release at the earliest, as
  GGG's servers may not have all of its files before that.
- The verdicts (`validations/<commit>/<release>.json`) and the running containers
  (`deployments/<container>.json`, with a sign of life every minute) are recorded next to
  the releases. Pruning keeps the releases and caches of whatever is being prepared or
  serves, and the last release of each of the last five commits that served the site
  (`poe.data.keep_deployments`).
- Data carries the fingerprint of the extractor that built it (`extractor` in
  `version.json`: the scripts in `tools/poe-data-extract` plus its locked packages). A
  commit with another extractor, e.g. after a `@poe2-toolkit/*` bump, gets the patch
  extracted anew before it is deployed.
- A patch whose validation got lost is asked for again, at most once per six hours.
- `php artisan poe2:restage-data [version] [--force]` does the same by hand: without
  `--force` it only asks CI again when this extractor already staged the version, with
  `--force` it always re-runs the GGPK extraction.

**Rollback** is the one in Coolify: the previous commit starts with its own release. The
next patch restarts that commit, so it does not bring the broken one back, and the
extraction service returns to it by itself. The branches stay ahead; the next push moves
them on. The database is a separate decision, see
[Migrations and database backups](#migrations-and-database-backups).

### Extraction service

Extractions run in a container of their own, so that they neither slow the site down nor
die with its deploys. It is the same image as the web app, started with
`CONTAINER_ROLE=extraction`: one queue worker for the `extraction` and `raw-backups`
queues, with no web server, no scheduler and no migrations.

- Before it takes a job, `poe2:prepare-game-data` decides what its commit still needs: data
  to be validated with, or nothing. The worker restarts after every job and at least hourly,
  and decides again. An extractor whose fingerprint cannot be read stages nothing.
- When its commit fails, or the site runs another one an hour after the approval, the
  service goes back to the commit of the site (`return-extraction.yml`), so that a patch
  released meanwhile is extracted with the code that will serve it.
- One extraction runs at a time. During a deploy two containers of the service run side by
  side, so the worker holds a lock on the shared volume, and the new one waits until the
  old one has finished and exited ([`docker/extraction-worker.sh`](docker/extraction-worker.sh)).
- An extraction that hangs is given up after 25 minutes and tried again. The restarted
  worker first kills whatever is left of it, as that would hold the lock.

In Coolify it is a second application on the same repository, with:

- the branch `extraction`, while the web app is deployed from `production`. Both branches
  have to exist, and only the workflows move them;
- the web app's environment variables plus `CONTAINER_ROLE=extraction`. Without that one it
  would start as a second web app. `APP_NAME`, `REDIS_PREFIX` and `CACHE_PREFIX` have to
  match, as the two share the queue and the cache;
- the web app's own volume mounted at `/app/storage/game-data`. Never delete the service
  together with its volumes: Coolify does not know that the web app uses the same one;
- a stop grace period of 1900 seconds, so that a deploy waits for a running extraction
  instead of killing it;
- a health check of the command type, `/app/docker/healthcheck.sh` every 5 seconds, as the
  one in the [`Dockerfile`](Dockerfile) keeps each deploy waiting a minute longer;
- no domain.

### Raw GGG files

GGG removes old patches from its servers, and what the toolkit learns to extract
later can only come from the original files. So the server keeps them, under
`storage/game-data` on the persistent volume:

- `cache/<patch>` is the extractor's download cache. A deploy leaves it alone, so
  re-extracting the same patch downloads nothing it already has.
- `raw/<patch>` is the backup, about 1.5 GB: every file the extraction read, all
  game tables (the ones nothing reads yet too) and a `manifest.json` with their
  checksums. The `BackUpRawPatch` job writes it after a successful
  extraction, once the service has nothing to stage, and a red Contract run does
  not take it away. The files are hard links of the cache, so the two take the space
  of one.
- Before each extraction the cache is checked against the backup. A missing or
  damaged file comes from there, and only what is damaged in both is downloaded.
- `schema.json` is the table layout a patch was decoded with: the one the toolkit
  ships, or the latest one where that does not fit the patch.
- The three latest patches stay (`poe.data.keep_raw_patches`), plus the last one
  of every game era. The oldest goes only once a newer backup is complete.
- The cache of an older patch goes with the next extraction, unless its backup is
  still to be made. At most three such patches wait.
- `php artisan poe2:back-up-raw-patch [version]` queues the backup by hand, while
  the patch's cache is still there.
- Art that nothing extracts yet is not in the backup. When a new screen needs some,
  it has to be extracted while GGG still serves the patch.

To extract an old patch from its backup, give it a cache and an output of its own,
so that the live ones stay as they are:

```bash
PATCH=<patch> GGPK_RAW_DIR=storage/game-data/raw \
  GGPK_CACHE_DIR=/tmp/ggpk-cache DATA_OUT=/tmp/ggpk-out npm run refresh:data
```

### Game eras

A saved tree or build guide only makes sense on the data it was made on. When
PoE2 moves to a new era (0.5 to 1.0), node ids, items and mods change, and an
old build drawn over the new tree would show the wrong thing. So every saved
tree and plan stores the raw GGG patch of the live data it was last saved on,
read on the server (never taken from the client), and its game era is derived
from that patch.

- The era comes from a hand-maintained map in [`config/poe.php`](config/poe.php):
  raw patch prefix => era, optionally with the name GGG gave it, e.g.
  `'4.5' => ['era' => '0.5', 'name' => 'Return of the Ancients']`. It is never
  derived from the number alone: GGG's raw build numbering does not map onto
  the player-facing version predictably, so an era change is a human call.
  Prefixes need at least `major.minor`; the longest match on whole segments
  wins. Since builds store the patch, not the era, correcting the map re-files
  every build at once.
- A patch that matches no prefix is put on hold before anything is downloaded.
  Nothing is extracted or sent to CI, the site stays on its current data, and
  one Discord notice asks for the prefix to be mapped. The Contract suite fails on
  such a release, and no container starts with it.
- The first container with a release of a new era freezes the outgoing one under
  `storage/game-data/archive/<patch>` (hard links, plus the PoB unique mods).
  Each era keeps a single archive, the last release that was live in it;
  pruning never reaches the archive.
- Every patch that goes live also leaves a copy of its passive tree under
  `storage/game-data/trees/<patch>`, so an old tree is drawn on the one it was
  made on, or on the newest one of its era when that copy is missing.
- A tree or plan from another era is read-only, but still shown in full: a tree on
  its own snapshot, a plan on its era's archive. A stand-in page is left for
  builds whose era has no such data. Editing and the loot filter are off, and
  the tree's JSON carries only its class, its version and `archived: true`.
- An old build can be converted: `/build-planner/{slug}/convert` and
  `/tree?from={slug}` map it onto the live data and open it as a new, unsaved
  build. The original stays as it was.
- A build whose patch no longer maps to any era shows an error page asking the
  visitor to get in touch, and is logged.
- The editors send the patch they loaded with, which the server only compares, so
  a tab opened before a move to a new era cannot save an old allocation.

To start a new era: adapt the extractor if the data format changed, add the
new prefix to `poe.eras` and push. The commit is validated and deployed with the new
patch like with any other.

The moving parts: the `poe2:watch-patch` command (detection + notifications), the
`poe2:prepare-game-data` command (what the commit of the extraction service needs), the
`StageGameData`, `BackUpRawPatch`, `TriggerContractRun`, `ReturnExtractionService` and
`RestartWebApp` jobs, the `GameDataReleases` service (release store, pruning, era
archives), the `ReleaseValidations` and `Deployments` services (which commit passed with
which release, and which container serves what), the `RawPatchBackups` service (raw GGG
files), the `GameEra` support class (the `poe.eras` map), the token-gated
`POST /api/data/approve` and `reject` endpoints, and the `poe2:attach-game-data` /
`poe2:pack-release` / `poe2:restage-data` commands. Deployment needs these settings:

- in the environment of both services `GITHUB_DISPATCH_TOKEN`, `GITHUB_REPOSITORY` and
  `POE_DATA_ACTIVATE_TOKEN`, and in the web app's also `COOLIFY_DEPLOY_TOKEN` and
  `COOLIFY_APPLICATION_UUID` (see [`.env.example`](.env.example)). The Coolify token never
  leaves the server: limit it to the web app and to deploying;
- on GitHub the `DATA_BASE_URL` variable and the `DATA_ACTIVATE_TOKEN` secret;
- in Coolify the commit in `SOURCE_COMMIT`, which it sets by itself, and rolling updates
  with a health check on the web app.

The footer shows which release the site runs. A release is a git tag made after the push, so
`site:look-up-release` asks GitHub for the tag of `SOURCE_COMMIT` every five minutes until it
finds one; until then the footer shows the commit.

## Migrations and database backups

The container migrates the database while it starts
([`docker/entrypoint.sh`](docker/entrypoint.sh)), before it can become healthy. When
that fails, the new version never goes live and the previous one keeps serving.

- Right before the migrations, and only when some wait, the whole database is backed
  up to `storage/game-data/database/<time>-<commit>-<container>.dump` on the persistent
  volume. No backup, no migration.
- The last 10 backups stay, for 30 days at most (`poe.database_backups`). A daily job
  deletes the rest.
- The previous version still serves while the new one migrates, and has to work after
  a rollback. So a migration never breaks it: a column is removed or renamed only in a
  later release, once no code uses it.
- A migration that rewrites saved data misses what the previous version saves until the
  switch. So the rewrite is an Artisan command that is safe to run twice: the migration
  calls it, and it is run once more by hand when the new version serves.
- What the previous version could not read is no migration at all. After a deploy with a
  new version of the plan's schema run `php artisan planner:upgrade-plans` (`--dry-run`
  only counts them). Until then every older plan is upgraded each time it is read.
- The new version has to answer within the time the health check in Coolify allows,
  about three minutes. Before a migration that may take longer, raise its start period.
- The PostgreSQL client in the [`Dockerfile`](Dockerfile) has to be of the server's major
  version. Upgrade both together.

A migration that fails halfway is rolled back by PostgreSQL. A backup is for one that
finished and damaged the data. Going back to it is always a manual decision:

1. Roll the app back to the previous version first. The new one would migrate again at
   its next start.
2. In its container, list the backups and restore one:

   ```bash
   docker exec -u www-data <container> php artisan poe2:restore-database
   docker exec -it -u www-data <container> php artisan poe2:restore-database <backup>
   ```

Everything saved since the backup is lost, so the restore first backs up what it
replaces, as `<time>-<commit>-<container>-before-restore`. The site answers 503
meanwhile, so nobody saves a build that would be lost; if the restore gets killed, bring
the site back with `php artisan up`. The restore either finishes whole or changes
nothing. If a game patch came out after the backup, the watcher takes it for a new one
and announces it again.

## Local development

Requires PHP 8.4, Composer and Node 22.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run refresh:data   # extract game data from the GGPK patch CDN (~10 min, ~GBs cached)
php artisan poe2:sync-pob-uniques   # unique item mods (from Path of Building)
php artisan poe2:sync-economy       # optional: market prices for the loot filter
composer run dev       # Vite + PHP server + queue worker, together
```

Then open the URL the dev command prints. The data extraction is needed once
per patch; it writes the passive tree, icons and item/gem data the app serves
(see "Game data" above).

## Running tests

The suites differ in what they need on your machine:

```bash
composer test:exclude-snapshots   # Unit + Feature: no game data needed, runs anywhere
composer test:contract            # Contract: needs the real extracted game data (npm run refresh:data)
composer test:browser             # Browser: needs Playwright, the game data and a built frontend
composer test                     # everything at once
```

Unit and Feature tests mock all external data, so they are the ones to run on a
fresh clone and the ones CI runs for pull requests. Contract tests validate the
app against the real GGPK extract. Browser tests drive a real browser through
Playwright: they render pages that read the game data, and they load the compiled
frontend, so run `npm run build` after changing anything under `resources/js` or
they measure the previous bundle. Quality checks (eslint, prettier, tsc, pint,
rector, phpstan) plus the JS, Unit, Feature and Browser test suites run together
via `composer ci:check`. The pre-push hook runs it when you push to `main`, other
branches go out unchecked; pre-commit has no gate of its own. The Contract suite
is left out (`composer test:contract` runs it by hand, CI runs it against the
release artifact).

## Development notes

I'm a Laravel / PHP developer, so this is built on Laravel's React starter kit. I
chose React to learn it - I'm comfortable with Vue and wanted the practice. The
PHP backend I wrote and reviewed by hand; the React frontend was built largely
with AI assistance. Bug reports and issues are welcome - I maintain this and can
support it. If you want to contribute code, see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

The code is released under the MIT License (see [`LICENSE`](LICENSE)). The bundled
NeverSink filters are MIT (`resources/neversink/LICENSE`).

Path of Exile 2 game data, text and art are &copy; Grinding Gear Games, used here
under GGG's fan-content policy for a free, non-commercial community tool with no
official affiliation. Full source breakdown:
[`resources/poe2/ATTRIBUTION.md`](resources/poe2/ATTRIBUTION.md).
