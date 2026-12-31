// Words mods at their rolls, as the game's tooltip does, through poe2-toolkit's own
// renderer: a range of one value reads as that value. The app asks it when it writes a build out as Markdown
// (App\Pob\GameData\RolledStatLines).
//
// In a directory of its own: extractorFingerprint covers the scripts beside build-data.mjs,
// and a change here must not make the server extract its data again.
//
// Usage: node render.mjs <stat-descriptions.json> <tooltips.json> < mods.json
//   in:  [{ "stats": ["base_maximum_life"], "rolls": [[75, 75]] }, ...], a mod for the passives in a jewel's radius
//        with its "radiusPassives"
//   out: [["+75 to maximum Life"], ...], null for a mod the descriptions do not word

import { readFileSync } from 'node:fs';
import { renderBlock, renderRange, statIndexOf } from '@poe2-toolkit/ggpk/stat-descriptions';
import { modLines } from '@poe2-toolkit/tooltip-core';

const [descriptionsPath, tooltipsPath] = process.argv.slice(2);
const readJson = (path) => JSON.parse(readFileSync(path, 'utf8'));

const index = statIndexOf(readJson(descriptionsPath));
const mods = readJson(0);
const tooltips = mods.some(({ radiusPassives }) => radiusPassives) ? readJson(tooltipsPath) : null;

/** The lines with the sentence that says which passives in the radius have them. */
const inRadius = (lines, radiusPassives) =>
    modLines({ id: 'mod', mods: { mod: { stats: lines, rolls: [], radiusPassives } } }, tooltips).map((line) => line.map(({ text }) => text).join(''));

process.stdout.write(
    JSON.stringify(
        mods.map(({ stats, rolls, radiusPassives }) => {
            const mins = rolls.map(([min]) => min);
            const maxs = rolls.map(([, max]) => max);
            // A range keeps the number of what a value stands for ("Skills" of 98), a value names it.
            const { lines, unresolved } = rolls.every(([min, max]) => min === max)
                ? renderBlock(index, stats, mins, { descriptionOrder: true })
                : renderRange(index, stats, mins, maxs, { descriptionOrder: true });

            if (lines.length === 0) {
                return unresolved.length > 0 ? null : lines;
            }

            return radiusPassives ? inRadius(lines, radiusPassives) : lines;
        }),
    ),
);
