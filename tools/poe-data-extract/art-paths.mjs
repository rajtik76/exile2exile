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
// rewrites its items/gems/runes JSON in place and strips the bbcode older extractors
// left in gem descriptions.

import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { stripBbcode } from '@poe2-toolkit/gem-extractor';
import { iconFile } from '@poe2-toolkit/ggpk/icon-file';

/** Per mapping file, the fields holding a GGPK art reference. */
export const ART_FIELDS = {
    items: ['icon'],
    runes: ['icon'],
    gems: ['icon', 'hoverImage', 'itemArt', 'socketArt'],
};

// iconFile leaves a PNG path as it is, so a file converted earlier (an archive run
// twice) is safe to convert again.
export function pngPath(reference) {
    return typeof reference === 'string' ? iconFile(reference) : null;
}

/** An art field's value: one reference, or several under names of their own (a lineage support's `socketArt`). */
function pngArt(value) {
    return value !== null && typeof value === 'object'
        ? Object.fromEntries(Object.entries(value).map(([part, reference]) => [part, pngPath(reference)]))
        : pngPath(value);
}

/** A copy of a mapping (keyed by name/id) with its art fields turned into PNG paths. */
export function withPngArt(entries, fields) {
    return Object.fromEntries(
        Object.entries(entries).map(([key, entry]) => {
            const converted = { ...entry };

            for (const field of fields) {
                if (field in converted) {
                    converted[field] = pngArt(converted[field]);
                }
            }

            // A unique's art variants (item-extractor's `variants`) carry art of their own, and so
            // do the rows of a base's name in an era's data; the live data has only their ids.
            for (const list of ['baseVariants', 'variants']) {
                if (!Array.isArray(converted[list])) {
                    continue;
                }

                converted[list] = converted[list].map((variant) => {
                    if (typeof variant === 'string') {
                        return variant;
                    }

                    const row = { ...variant };

                    for (const field of fields) {
                        if (field in row) {
                            row[field] = pngPath(row[field]);
                        }
                    }

                    return row;
                });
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

}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const root = process.argv[2];

    if (!root) {
        console.error('usage: node art-paths.mjs <release-root>');
        process.exit(1);
    }

    convertRelease(resolve(root));
}
