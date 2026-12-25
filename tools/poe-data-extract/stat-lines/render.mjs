// Words mods at their rolls, as the game's tooltip does, through poe2-toolkit's own
// renderer: a range of one value reads as that value. The app asks it when it writes a build out as Markdown
// (App\Pob\GameData\RolledStatLines).
//
// In a directory of its own: extractorFingerprint covers the scripts beside build-data.mjs,
// and a change here must not make the server extract its data again.
//
// Usage: node render.mjs <stat-descriptions.json> < mods.json
//   in:  [{ "stats": ["base_maximum_life"], "rolls": [[75, 75]] }, ...]
//   out: [["+75 to maximum Life"], ...], null for a mod the descriptions do not word

import { readFileSync } from 'node:fs';
import { renderRange, statIndexOf } from '@poe2-toolkit/ggpk/stat-descriptions';

const index = statIndexOf(JSON.parse(readFileSync(process.argv[2], 'utf8')));
const mods = JSON.parse(readFileSync(0, 'utf8'));

process.stdout.write(
    JSON.stringify(
        mods.map(({ stats, rolls }) => {
            const { lines, unresolved } = renderRange(
                index,
                stats,
                rolls.map(([min]) => min),
                rolls.map(([, max]) => max),
                { descriptionOrder: true },
            );

            return lines.length === 0 && unresolved.length > 0 ? null : lines;
        }),
    ),
);
