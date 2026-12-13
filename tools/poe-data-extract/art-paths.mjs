// The app's JSON names art by the PNG the extractors write under public/icons/poe2,
// not by the raw GGPK reference (a DDS path or a UIImages sprite name), so the PHP
// side reads every path as-is. The naming rule is the toolkit's own `iconFile`, the
// same one the extractors key their PNGs by - it lives nowhere else.
//
// Also runnable on an existing release root, for data written before this
// conversion existed (an archived era):
//
//   node tools/poe-data-extract/art-paths.mjs <release-root>
//
// rewrites its items/gems/runes JSON in place, strips the bbcode older extractors
// left in gem descriptions and writes gem_tooltip_art.json.

import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { stripBbcode } from '@poe2-toolkit/gem-extractor';
import { iconFile } from '@poe2-toolkit/ggpk/icon-file';

/** Per mapping file, the fields holding a GGPK art reference. */
export const ART_FIELDS = {
    items: ['icon'],
    runes: ['icon'],
    gems: ['icon', 'hoverImage', 'itemArt'],
};

// iconFile leaves a PNG path as it is, so a file converted earlier (an archive run
// twice) is safe to convert again.
export function pngPath(reference) {
    return typeof reference === 'string' ? iconFile(reference) : null;
}

/** A copy of a mapping (keyed by name/id) with its art fields turned into PNG paths. */
export function withPngArt(entries, fields) {
    return Object.fromEntries(
        Object.entries(entries).map(([key, entry]) => {
            const converted = { ...entry };

            for (const field of fields) {
                if (field in converted) {
                    converted[field] = pngPath(converted[field]);
                }
            }

            return [key, converted];
        }),
    );
}

/**
 * A copy of the gem mapping with each description stripped of bbcode the way the
 * gem-extractor strips it today ("[Charges|Power Charges]" -> "Power Charges");
 * extractors before 2.x left it in, and the app no longer strips it itself.
 */
export function withPlainDescriptions(gems) {
    return Object.fromEntries(
        Object.entries(gems).map(([key, gem]) => [
            key,
            typeof gem.description === 'string'
                ? { ...gem, description: stripBbcode(gem.description) }
                : gem,
        ]),
    );
}

/** gem-extractor's `tooltipArt` (sprite names) as the PNG paths its icons are written to. */
export function tooltipArtPaths(tooltipArt) {
    return Object.fromEntries(
        Object.entries(tooltipArt).map(([role, sprite]) => [role, pngPath(sprite)]),
    );
}

// Before gem-extractor 2.5 build-data.mjs decoded the gem title bar and the hover
// placeholder itself, under these fixed names; an archived release only has those.
const LEGACY_GEM_TOOLTIP_ART = {
    title: 'ui/tooltip-header-gem-title.png',
    titleLineage: 'ui/tooltip-header-gem-title.png',
    hoverFallback: 'ui/gem-hover-placeholder.png',
};

function convertRelease(root) {
    const ggpk = join(root, 'resources/poe2/ggpk');

    for (const [name, fields] of Object.entries(ART_FIELDS)) {
        const file = join(ggpk, `${name}.json`);

        if (!existsSync(file)) {
            continue;
        }

        const entries = withPngArt(JSON.parse(readFileSync(file, 'utf8')), fields);
        const converted = name === 'gems' ? withPlainDescriptions(entries) : entries;
        writeFileSync(file, JSON.stringify(converted, null, 2));
        console.log(`converted ${file}`);
    }

    const tooltipArtFile = join(ggpk, 'gem_tooltip_art.json');

    if (!existsSync(tooltipArtFile)) {
        const shipped = Object.fromEntries(
            Object.entries(LEGACY_GEM_TOOLTIP_ART).filter(([, path]) =>
                existsSync(join(root, 'public/icons/poe2', path)),
            ),
        );
        writeFileSync(tooltipArtFile, JSON.stringify(shipped, null, 2));
        console.log(`wrote ${tooltipArtFile}`);
    }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const root = process.argv[2];

    if (!root) {
        console.error('usage: node art-paths.mjs <release-root>');
        process.exit(1);
    }

    convertRelease(resolve(root));
}
