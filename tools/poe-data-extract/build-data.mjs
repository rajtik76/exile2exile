// Builds the app's GGPK-derived mapping data and icons from the @poe2-toolkit
// extractors. Source of truth: GGPK only. Replaces the legacy transform.mjs +
// tree/build-icons.mjs + stat-descriptions.mjs.
//
// Tables come from the local `extract.mjs` output; every icon is decoded fresh
// from the patch CDN, which serves the whole item/gem/rune art set (item
// textures uncompressed R8G8B8A8, gem textures BC1). No committed-PNG fallback:
// if an icon can't be served or decoded, the run fails loud rather than silently
// shipping stale art.
//
// Usage: npm run build-data   (after `npm run extract`; runs resolvePatch.mjs first
// via the "prebuild-data" npm hook - `node build-data.mjs` directly reuses whatever
// config.json currently holds, which is only reliable right after an npm-run step)

import {
    mkdirSync,
    writeFileSync,
    readFileSync,
    existsSync,
    rmSync,
} from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Worker } from 'node:worker_threads';

import { createCdnSource } from '@poe2-toolkit/ggpk';
import { statIndexOf, statValueNames } from '@poe2-toolkit/ggpk/stat-descriptions';
import { uniqueList } from '@poe2-toolkit/item-extractor';
import { buildModDescriptions } from '@poe2-toolkit/mod-extractor';
import { checkModSources, enchantmentKind } from '@poe2-toolkit/mod-extractor/rolls';
import { extractPaperdoll } from '@poe2-toolkit/paperdoll-extractor';
import { extractSkillPanel } from '@poe2-toolkit/skillpanel-extractor';
import { extractTooltips } from '@poe2-toolkit/tooltip-extractor';

import { ART_FIELDS, pngPath, withPngArt } from './art-paths.mjs';
import { buildModCatalogue, buildImplicitMods, buildUniqueMods, modSources, withRadiusLines } from './mod-catalogue.mjs';
import { CACHE_DIR, GGPK_OUT, ICONS_OUT, TREE_PUBLIC } from './paths.mjs';
import { restampData } from './tree/stamp.mjs';

const TOOLS = fileURLToPath(new URL('./', import.meta.url));
const TABLES_DIR = join(TOOLS, 'tables/English');

// The patch is whatever `extract.mjs` decoded against; the CDN serves only that
// version, which is also where the icons come from.
const patch = JSON.parse(
    readFileSync(join(TOOLS, 'config.json'), 'utf8'),
).patch;

const source = await createCdnSource({
    patch,
    cacheDir: CACHE_DIR,
    tablesDir: TABLES_DIR,
});

// The four table extractors (items/gems/runes/mods) are CPU-bound - table
// parsing plus sharp DDS/PNG decode - so overlapping them with a plain
// Promise.all on the main thread wouldn't help; Node's JS execution is
// single-threaded and that work doesn't yield to the event loop. Each runs on
// its own worker thread instead, giving genuine multi-core use. Every worker
// builds its own `source` over the same on-disk cacheDir (safe: worst case on
// a cold entry is a duplicate CDN fetch, never corruption) since a CdnSource
// itself isn't structured-clone-safe across threads.
const WORKER_PATH = fileURLToPath(new URL('./extract-worker.mjs', import.meta.url));

function runExtractor(name) {
    return new Promise((resolvePromise, reject) => {
        const worker = new Worker(WORKER_PATH, {
            workerData: { name, patch, cacheDir: CACHE_DIR, tablesDir: TABLES_DIR },
        });
        worker.once('message', (result) => {
            resolvePromise(result);
        });
        worker.once('error', reject);
        worker.once('exit', (code) => {
            if (code !== 0) {
                reject(new Error(`extract-worker "${name}" exited with code ${code}`));
            }
        });
    });
}

const [tooltips, paperdoll, skillPanel, items, gems, runes, modExtract] = await Promise.all([
    extractTooltips(source),
    extractPaperdoll(source),
    extractSkillPanel(source),
    runExtractor('items'),
    runExtractor('gems'),
    runExtractor('runes'),
    runExtractor('mods'),
]);
const modData = withRadiusLines(modExtract.data, tooltips.data);

// The ways mods go on items their spawn weights keep them off: a source naming a mod the
// data lacks, or no affix, is a stale overlay entry and fails the run.
const sources = modSources(modData);
const sourceIssues = checkModSources(modData, sources);

if (sourceIssues.length > 0) {
    throw new Error(`mod sources that do not fit the data:\n  ${sourceIssues.map(({ mod, problem, source }) => `${mod}: ${problem} (${source})`).join('\n  ')}`);
}

// The explicit-affix catalogue (item prefix/suffix mods) the modifier picker searches.
const { mods, skipped: skippedMods } = buildModCatalogue(modData, sources);

if (skippedMods.length > 0) {
    console.log(
        `mods skipped (no rendered stat line): ${skippedMods.length} - ${skippedMods.join(', ')}`,
    );
}

// A base's implicits are its `Mods.Id`s (item-extractor's `Item.implicits`); their mods
// ship beside the items, for the lines the app shows and the item tooltip rolls.
const { mods: implicitMods, unresolved: unresolvedImplicits } = buildImplicitMods(
    items.data,
    modData,
);

// The mods a unique can carry; its definition (Path of Building's mod ids) picks among them.
const uniqueMods = buildUniqueMods(modData);

// The stat descriptions the item tooltip writes rolled mods and socketed augments
// through (tooltip-core's `[mods, runes]`): the mods only those an item can carry (the
// affixes, the implicits and the uniques' own), the augments every one rune-extractor has.
const itemModData = Object.fromEntries(
    [...mods.map((mod) => mod.id), ...Object.keys(implicitMods), ...Object.keys(uniqueMods)].map((id) => [id, modData[id]]),
);
const statDescriptions = [await buildModDescriptions(source, itemModData), runes.descriptions];

// What the values of a stat that picks something by its number stand for, by stat: the server
// offers them as a unique's options and reads an imported line's value by them.
const statIndex = statDescriptions.map((set) => statIndexOf(set));
const withoutMarkup = (name) => name.replace(/\[(?:[^\]|]*\|)?([^\]]*)\]/g, '$1');
const statNames = Object.fromEntries(
    [...new Set(Object.values(itemModData).flatMap((mod) => mod.rolls.map((roll) => roll.stat)))].flatMap((stat) => {
        const names = statValueNames(statIndex, stat);

        return names === null ? [] : [[stat, Object.fromEntries(Object.entries(names).map(([value, name]) => [value, withoutMarkup(name)]))]];
    }),
);

// --- mapping JSON (matches the legacy transform.mjs serialization 1:1) --------

mkdirSync(GGPK_OUT, { recursive: true });
const writeJson = (name, value) =>
    writeFileSync(
        join(GGPK_OUT, `${name}.json`),
        JSON.stringify(value, null, 2),
    );
// Art fields carry the PNG path the icon is written to (see art-paths.mjs).
writeJson('items', withPngArt(items.data, ART_FIELDS.items));
writeJson('gems', withPngArt(gems.data.gems, ART_FIELDS.gems));
writeJson('gem_requirements', gems.data.requirements);
writeJson('gem_scaling', gems.data.scaling);
writeJson('runes', withPngArt(runes.data, ART_FIELDS.runes));
writeJson('mods', mods);
writeJson('implicit_mods', implicitMods);
writeJson('unique_mods', uniqueMods);
// The Abyssal bones (mod-extractor's `Bone`): which desecrated mods go on which item.
writeJson('bones', modExtract.bones);
// Which of the mods above a corruption puts on an item, over its own.
const corruptions = Object.fromEntries(Object.entries(uniqueMods).filter(([id, mod]) => enchantmentKind(id, mod) === 'corruption'));
writeJson('corruptions', Object.keys(corruptions));
// Every unique by the name the game shows, with its internal name: what unique data from elsewhere maps to.
writeJson('uniques', uniqueList(items.data));
// What the game calls the values of the stats that pick something by its number, by stat.
writeJson('stat_names', statNames);

// The browser draws the tree's tooltips, so their data ships beside the tree's own
// JSON; the re-stamp at the end folds it into the cache-busting hash.
mkdirSync(TREE_PUBLIC, { recursive: true });
writeFileSync(join(TREE_PUBLIC, 'tooltips.json'), JSON.stringify(tooltips.data));
writeFileSync(join(TREE_PUBLIC, 'stat-descriptions.json'), JSON.stringify(statDescriptions));
// The rungs of every tier ladder (mod-extractor's `ladders`): what the advanced (Alt)
// item view counts a mod's tier over, without the whole mod data in the browser.
writeFileSync(join(TREE_PUBLIC, 'mod-ladders.json'), JSON.stringify(modExtract.ladders));
// The Abyssal bones, for the browser: item-core checks a desecrated mod by them, the
// advanced view counts its tier with the tag they give.
writeFileSync(join(TREE_PUBLIC, 'bones.json'), JSON.stringify(modExtract.bones));
// The same for the browser, whole: the editor offers those that go on the item (mod-extractor's `canCorrupt`).
writeFileSync(join(TREE_PUBLIC, 'corruptions.json'), JSON.stringify(corruptions));
// The kinds of quality a Catalyst gives (item-extractor) with the name of the Catalyst, which the editor lists them by; read by the server too.
const qualityTypes = Object.fromEntries(
    Object.entries(items.qualityTypes).map(([key, type]) => [key, { ...type, catalystName: items.data[type.catalyst]?.name ?? type.name }]),
);
writeFileSync(join(TREE_PUBLIC, 'quality-types.json'), JSON.stringify(qualityTypes));
// The equipment panel the browser draws the paper doll on (paperdoll-extractor), its art by GGPK reference.
writeFileSync(join(TREE_PUBLIC, 'paperdoll.json'), JSON.stringify(paperdoll.data));
// The skills window (skillpanel-extractor), and how many Kalguuran supports a character may socket by level (gem-core).
writeFileSync(join(TREE_PUBLIC, 'skillpanel.json'), JSON.stringify(skillPanel.data));
writeFileSync(join(TREE_PUBLIC, 'kalguuran-support-limits.json'), JSON.stringify(gems.data.kalguuranSupportLimits));
// How many support sockets a skill an item or an ascendancy grants has, by the skill's level (gem-core).
writeFileSync(join(TREE_PUBLIC, 'granted-skill-sockets.json'), JSON.stringify(gems.data.grantedSkillSockets));

// --- icons --------------------------------------------------------------------
// Every referenced icon must decode from the CDN; no committed fallback. Fail loud
// on any gap so a new texture format surfaces as a decoder task rather than silently
// shipping stale or missing art. The rune extractor's icons cover both the per-rune
// inventory art and the fixed item-socket UI textures (the empty ring + rune star /
// soul-core orb, keyed `ui/*.png`), so the item display draws real GGPK socket art,
// not an approximation.
// Gems were exempt until @poe2-toolkit/gem-extractor 2.0, whose `missing` counter
// mixed base icons with hover art that could not decode: `SkillGems.UI_Image`
// moved to UIImages sprite names in 4.5.5 and the extractor only read DDS paths.
// Both forms resolve now, so any gem miss is a real gap, and the Contract suite
// would reject it downstream anyway.
//
// One exception: an item art path the patch's bundle index does not contain at all.
// GGG sometimes ships a unique's data before its art (1.0.0.1: three uniques). There
// is nothing to decode, so the run logs it and the app shows the item without art
// (ItemCatalog::icon resolves only files present on disk). A path the index does
// hold but the decoder can't read still fails the run.
const unshippedItemArt = [];

for (const ddsPath of new Set(
    Object.values(items.data)
        .map((item) => item.icon)
        .filter(Boolean),
)) {
    if (items.icons.icons[pngPath(ddsPath)] === undefined && (await source.file(ddsPath)) === null) {
        unshippedItemArt.push(ddsPath);
    }
}

if (unshippedItemArt.length > 0) {
    console.warn(`items: ${unshippedItemArt.length} icon(s) not in this patch, shipped without art:\n  ${unshippedItemArt.join('\n  ')}`);
}

// The same for a lineage support's socket art: two of its backings (1.0.0.5.3) name a
// sprite the game does not have, so the browser draws the support's art without one.
const unshippedSocketArt = [];

for (const sprite of new Set(
    Object.values(gems.data.gems)
        .flatMap((gem) => (gem.socketArt ? [gem.socketArt.backing, gem.socketArt.item] : [])),
)) {
    if (gems.icons.icons[pngPath(sprite)] === undefined && (await source.resolveSprite(sprite)) === null) {
        unshippedSocketArt.push(sprite);
    }
}

if (unshippedSocketArt.length > 0) {
    console.warn(`gems: ${unshippedSocketArt.length} socket sprite(s) not in this patch, shipped without art:\n  ${unshippedSocketArt.join('\n  ')}`);
}

for (const [label, report] of [
    ['items', { missing: items.icons.report.missing - unshippedItemArt.length }],
    ['gems', { missing: gems.icons.report.missing - unshippedSocketArt.length }],
    ['runes', runes.icons.report],
    ['tree tooltips', tooltips.icons.report],
    ['paperdoll', paperdoll.icons.report],
    ['skill panel', skillPanel.icons.report],
    ['mod skills', modExtract.icons.report],
]) {
    if (report.missing > 0) {
        throw new Error(
            `${label}: ${report.missing} icon(s) could not be decoded from the CDN - extend the DDS decoder in @poe2-toolkit/ggpk instead of falling back to committed art`,
        );
    }
}

// DATA_JSON_ONLY (the pre-test extraction for CI and local runs) skips writing the
// heavy PNG art - the server and tests only read the JSON mappings above, never the
// icon files on disk.
if (process.env.DATA_JSON_ONLY) {
    console.log('icons: skipped (DATA_JSON_ONLY)');
} else {
    // Write every GGPK-decoded PNG in place.
    let written = 0;
    for (const [path, png] of [
        ...Object.entries(items.icons.icons),
        ...Object.entries(gems.icons.icons),
        ...Object.entries(runes.icons.icons),
        ...Object.entries(tooltips.icons.icons),
        ...Object.entries(paperdoll.icons.icons),
        ...Object.entries(skillPanel.icons.icons),
        ...Object.entries(modExtract.icons.icons),
    ]) {
        const out = join(ICONS_OUT, path);
        mkdirSync(dirname(out), { recursive: true });
        writeFileSync(out, png);
        written += 1;
    }

    // Gems now reference the GGPK base path, so the upscaled third-party 4k set is
    // unreferenced. Remove it - the project is GGPK-only and ships no fan art.
    for (const dir of [
        'Art/2DArt/SkillIcons/4k',
        'Art/2DArt/SkillIcons/Support/4k',
    ]) {
        const full = join(ICONS_OUT, dir);

        if (existsSync(full)) {
            rmSync(full, { recursive: true, force: true });
        }
    }

    console.log(`icons written: ${written}`);
}

console.log(
    `items: ${Object.keys(items.data).length} (${items.icons.report.packed} icons from GGPK)`,
);
console.log(
    `gems:  ${Object.keys(gems.data.gems).length} (${gems.icons.report.packed} icons from GGPK)`,
);
console.log(`gem requirements: ${Object.keys(gems.data.requirements).length}`);
console.log(`gem scaling: ${Object.keys(gems.data.scaling).length}`);
console.log(`runes: ${Object.keys(runes.data).length}`);
console.log(
    `tree tooltips: ${Object.keys(tooltips.data.keywords).length} keyword popups, ${Object.keys(tooltips.data.anointments).length} anointments (${tooltips.icons.report.packed} icons from GGPK)`,
);
console.log(
    `mods: ${mods.length} item affixes, ${Object.keys(implicitMods).length} implicit mods, ${Object.keys(uniqueMods).length} unique mods (${unresolvedImplicits.length} unresolved${unresolvedImplicits.length > 0 ? `: ${unresolvedImplicits.join(', ')}` : ''}), descriptions for ${Object.keys(statDescriptions[0].stats).length} mod and ${Object.keys(statDescriptions[1].stats).length} augment stats`,
);

// tooltips.json, stat-descriptions.json, mod-ladders.json, bones.json and the GGPK JSON feed the cache-busting hash, and build-data can run
// without publish.mjs after it, so re-stamp once everything above succeeded. The patch
// stays the published tree's: only publish.mjs moves it, together with the tree.
restampData(patch);
