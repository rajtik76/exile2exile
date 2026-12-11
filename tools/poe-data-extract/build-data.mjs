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

import {
    createCdnSource,
    buildStatIndex,
    encodePng,
    mapConcurrent,
} from '@poe2-toolkit/ggpk';

import {
    buildModCatalogue,
    buildBaseImplicits,
    buildEssenceClasses,
} from './mod-catalogue.mjs';
import { GGPK_OUT, ICONS_OUT } from './paths.mjs';

const TOOLS = fileURLToPath(new URL('./', import.meta.url));
const TABLES_DIR = join(TOOLS, 'tables/English');
const CACHE_DIR = join(TOOLS, '.cache');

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

// The item tooltip's ornate header banner (rarity-tinted corner art + a repeating
// middle strip), keyed by a stable logical output path - not the per-rarity GGPK
// path itself, so the frontend never has to know the raw GGG naming. Same "no
// committed fallback" policy as the icons below: a miss fails the build.
const TOOLTIP_HEADER_TEXTURES = {
    'ui/tooltip-header-white-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderwhiteleft.dds',
    'ui/tooltip-header-white-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderwhitemiddle.dds',
    'ui/tooltip-header-white-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderwhiteright.dds',
    'ui/tooltip-header-magic-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheadermagicleft.dds',
    'ui/tooltip-header-magic-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheadermagicmiddle.dds',
    'ui/tooltip-header-magic-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheadermagicright.dds',
    'ui/tooltip-header-rare-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderrareleft.dds',
    'ui/tooltip-header-rare-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderraremiddle.dds',
    'ui/tooltip-header-rare-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderrareright.dds',
    'ui/tooltip-header-unique-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderuniqueleft.dds',
    'ui/tooltip-header-unique-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderuniquemiddle.dds',
    'ui/tooltip-header-unique-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheaderuniqueright.dds',
    // Runes and Soul Cores share one GGPK ItemClass ("SoulCore"/Augment) and
    // the game renders both with the currency banner (ItemsHeaderCurrency*) -
    // there is no separate rune/soul-core header art in the GGPK.
    'ui/tooltip-header-currency-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheadercurrencyleft.dds',
    'ui/tooltip-header-currency-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheadercurrencymiddle.dds',
    'ui/tooltip-header-currency-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/itemsheadercurrencyright.dds',
    // The passive tree's own tooltip banners - distinct GGPK art from the item
    // rarity/currency banners above (verified against poe2db's own CSS, then
    // pixel-checked against real in-game screenshots: a plain/notable/keystone
    // node's banner share one silhouette - normal in a dim silver tone, notable
    // in a brighter gold tone, keystone in a visibly more ornate filigree -
    // an ascendancy notable reuses the plain notable banner, it has no distinct
    // art of its own despite a `.ascendancyPassivePopup` CSS rule that suggests
    // otherwise).
    'ui/tooltip-header-normal-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/normalpassiveheaderleft.dds',
    'ui/tooltip-header-normal-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/normalpassiveheadermiddle.dds',
    'ui/tooltip-header-normal-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/normalpassiveheaderright.dds',
    'ui/tooltip-header-notable-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/notablepassiveheaderleft.dds',
    'ui/tooltip-header-notable-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/notablepassiveheadermiddle.dds',
    'ui/tooltip-header-notable-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/notablepassiveheaderright.dds',
    'ui/tooltip-header-keystone-left.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/keystonepassiveheaderleft.dds',
    'ui/tooltip-header-keystone-middle.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/keystonepassiveheadermiddle.dds',
    'ui/tooltip-header-keystone-right.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/keystonepassiveheaderright.dds',
    // The client's own fallback hover art for gems without a specific
    // SmartHover/GemHoverImage texture (crystals on a dark, misty background) -
    // sits right next to the per-skill GemHoverImage*.dds files in GGPK, but no
    // SkillGems.UI_Image row ever points to it (it's an engine-side fallback, not
    // a data-referenced asset), so the gem extractor never picks it up on its own.
    'ui/gem-hover-placeholder.png':
        'art/textures/interface/2d/2dart/uiimages/ingame/smarthover/gemhoverimage/gemhoverimageempty.dds',
};

async function buildTooltipHeaderIcons() {
    const icons = {};
    let missing = 0;

    const entries = Object.entries(TOOLTIP_HEADER_TEXTURES);
    const decoded = await mapConcurrent(entries, 16, async ([outPath, ddsPath]) => {
        const img = await source.dds(ddsPath);
        return { outPath, img };
    });

    for (const { outPath, img } of decoded) {
        if (!img) {
            missing += 1;
            continue;
        }

        icons[outPath] = encodePng(img.width, img.height, img.rgba);
    }

    // The gem tooltip header is a single sprite-indexed image (not a raw dds path,
    // not a left/middle/right triplet like the rarity/currency banners) - verified
    // against poe2db's own CSS (`.item-popup--poe2.GemPopup .itemHeader { background:
    // url(.../smarthover/gemhovertitle.webp) top left no-repeat; background-size:
    // contain; }`), which resolves to this exact GGPK sprite. The `ItemsHeaderGem*`
    // triplet some legacy CSS rules reference is PoE1 art, unused by poe2's own
    // `.item-popup--poe2` rules - do not resurrect it here.
    const gemTitle = await source.uiSprite(
        'Art/2DArt/UIImages/InGame/SmartHover/GemHoverTitle',
    );

    if (gemTitle) {
        icons['ui/tooltip-header-gem-title.png'] = encodePng(
            gemTitle.width,
            gemTitle.height,
            gemTitle.rgba,
        );
    } else {
        missing += 1;
    }

    return { icons, report: { packed: Object.keys(icons).length, missing } };
}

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

const [tooltipHeader, items, gems, runes, modExtract] = await Promise.all([
    buildTooltipHeaderIcons(),
    runExtractor('items'),
    runExtractor('gems'),
    runExtractor('runes'),
    runExtractor('mods'),
]);
const modData = modExtract.data;

// Essence-granted mods carry no positive spawn weight (an essence targets item
// classes directly), so their class gate is joined from the EssenceMods table.
const essenceClasses = buildEssenceClasses(
    JSON.parse(readFileSync(join(TABLES_DIR, 'EssenceMods.json'), 'utf8')),
    JSON.parse(
        readFileSync(
            join(TABLES_DIR, 'EssenceTargetItemCategories.json'),
            'utf8',
        ),
    ),
    JSON.parse(readFileSync(join(TABLES_DIR, 'ItemClasses.json'), 'utf8')),
    JSON.parse(readFileSync(join(TABLES_DIR, 'Mods.json'), 'utf8')),
);

// The explicit-affix catalogue (item prefix/suffix mods) the modifier picker searches.
const { mods, skipped: skippedMods } = buildModCatalogue(
    modData,
    essenceClasses,
);

if (skippedMods.length > 0) {
    console.log(
        `mods skipped (no rendered stat line): ${skippedMods.length} - ${skippedMods.join(', ')}`,
    );
}

// Base implicits are resolved from BaseItemTypes.Implicit_Mods (row indices into Mods),
// rendered here through GGG's own stat descriptions, then folded onto each normal base
// below. The full-column BaseItemTypes / Mods / Stats tables come from `extract.mjs` (the
// toolkit source decodes only a subset of BaseItemTypes columns, without Implicit_Mods);
// stat_descriptions.csd is UTF-16 text read straight from the GGPK.
const STAT_DESCRIPTIONS_PATH = 'data/statdescriptions/stat_descriptions.csd';
const baseRows = JSON.parse(
    readFileSync(join(TABLES_DIR, 'BaseItemTypes.json'), 'utf8'),
);
const modRows = JSON.parse(readFileSync(join(TABLES_DIR, 'Mods.json'), 'utf8'));
const statRows = JSON.parse(
    readFileSync(join(TABLES_DIR, 'Stats.json'), 'utf8'),
);
const statCsd = await source.file(STAT_DESCRIPTIONS_PATH);

if (!statCsd) {
    throw new Error(
        `stat descriptions not found in GGPK: ${STAT_DESCRIPTIONS_PATH}`,
    );
}

const statIndex = buildStatIndex(Buffer.from(statCsd).toString('utf16le'));
const { implicits, unresolved: unresolvedImplicits } = buildBaseImplicits(
    statIndex,
    baseRows,
    modRows,
    statRows,
);

// Fold implicits onto their base so the item mapping carries them (like flavourText):
// only normal bases have a known base type, and thus implicits.
for (const [name, item] of Object.entries(items.data)) {
    if (item.rarity !== 'unique' && implicits[name] !== undefined) {
        item.implicits = implicits[name];
    }
}

// --- mapping JSON (matches the legacy transform.mjs serialization 1:1) --------

mkdirSync(GGPK_OUT, { recursive: true });
const writeJson = (name, value) =>
    writeFileSync(
        join(GGPK_OUT, `${name}.json`),
        JSON.stringify(value, null, 2),
    );
writeJson('items', items.data);
writeJson('gems', gems.data.gems);
writeJson('gem_requirements', gems.data.requirements);
writeJson('gem_scaling', gems.data.scaling);
writeJson('runes', runes.data);
writeJson('mods', mods);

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
    if (items.icons.icons[`${ddsPath.slice(0, -4)}.png`] === undefined && (await source.file(ddsPath)) === null) {
        unshippedItemArt.push(ddsPath);
    }
}

if (unshippedItemArt.length > 0) {
    console.warn(`items: ${unshippedItemArt.length} icon(s) not in this patch, shipped without art:\n  ${unshippedItemArt.join('\n  ')}`);
}

for (const [label, report] of [
    ['items', { missing: items.icons.report.missing - unshippedItemArt.length }],
    ['gems', gems.icons.report],
    ['runes', runes.icons.report],
    ['tooltip header', tooltipHeader.report],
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
        ...Object.entries(tooltipHeader.icons),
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
    `mods: ${mods.length} item affixes; implicits on ${Object.keys(implicits).length} bases (${unresolvedImplicits} unresolved refs)`,
);
