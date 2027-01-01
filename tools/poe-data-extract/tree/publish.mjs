// Publishes the tree extract into the app: data.json + classes.json + the renderer atlases +
// centre art, into public/tree/current/. The renderer loads webp, so the extractor's
// PNG output is re-encoded with `sharp` (prebuilt binaries on macOS + CI Linux). This
// is the consumer-side publish step: it consumes `@poe2-tree/extractor`'s
// output (out/tree/), it is not part of extraction.
//
// Usage: node tree/publish.mjs   (after the extractor wrote out/tree/)

import { mkdirSync, copyFileSync, existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { instillableNodes } from '@poe2-toolkit/tree-core';
import sharp from 'sharp';
import { GGPK_OUT, TREE_PUBLIC } from '../paths.mjs';
import { stampVersion } from './stamp.mjs';

const OUT = new URL('../out/tree/', import.meta.url);
// DATA_OUT roots the published tree in a staging release dir (same repo-relative
// layout inside it, see paths.mjs); unset, it publishes into the repo's public/.
const PUBLIC = pathToFileURL(`${TREE_PUBLIC}/`);

// The version.json written last fingerprints the GGPK JSON build-data.mjs wrote, so
// that must exist first. Fail before touching anything rather than halfway, which
// would leave a published tree with no stamp.
if (!existsSync(GGPK_OUT)) {
  throw new Error(`${GGPK_OUT} is missing - run build-data.mjs (or the whole refresh) before publishing the tree.`);
}
const ASSETS = new URL('assets/', PUBLIC);
const CENTRE = new URL('assets/centre/', PUBLIC);
mkdirSync(fileURLToPath(ASSETS), { recursive: true });
mkdirSync(fileURLToPath(CENTRE), { recursive: true });

// Every atlas is drawn scaled down on screen, so near-lossless alpha and high colour
// quality are wasted bytes. Compress per atlas to what each needs: the soft mastery
// glows tolerate aggressive quality, the coloured icons stay crispest. `effort: 6` is
// sharp's slowest, smallest encode. Pixel dimensions are never changed, so the frame-map
// JSONs (and the renderer's source rects) stay valid.
// For art of lines a few pixels thin, which a lossy encode smears.
const LOSSLESS = 'lossless';
const pngToWebp = (pngPath, webpPath, quality = 80) =>
  sharp(pngPath).webp(quality === LOSSLESS ? { lossless: true, effort: 6 } : { quality, alphaQuality: quality, effort: 6 }).toFile(webpPath);

// DATA_JSON_ONLY (the pre-test extraction) publishes only the JSON the server reads -
// data.json + the atlas frame maps with their sheet size - and skips the heavy webp
// encode and centre art, which are client-render-only.
const jsonOnly = Boolean(process.env.DATA_JSON_ONLY);

// 1) data.json + classes.json (the class catalog the server and the class pickers read) +
// ascendancy-skills.json (what the planner adds to a build's skills) + quest-rewards.json (the passives quests grant)
for (const file of ['data.json', 'classes.json', 'ascendancy-skills.json', 'quest-rewards.json']) {
  copyFileSync(fileURLToPath(new URL(file, OUT)), fileURLToPath(new URL(file, PUBLIC)));
  console.log(`${file} published`);
}

// The passives an amulet can be instilled with: what the item editor offers without the whole tree.
const tree = JSON.parse(readFileSync(fileURLToPath(new URL('data.json', OUT)), 'utf8'));
writeFileSync(
  fileURLToPath(new URL('instilled-passives.json', PUBLIC)),
  JSON.stringify(instillableNodes(tree).map(({ skill, name, stats }) => ({ skill, name, stats }))),
);

// The notables a jewel's mod puts in place of the tree's (Undying Hate), which are not on the tree.
writeFileSync(
  fileURLToPath(new URL('jewel-passives.json', PUBLIC)),
  JSON.stringify(Object.values(tree.jewelPassives ?? {}).map(({ skill, name, stats }) => ({ skill, name, stats }))),
);

// 2) the node atlases, the jewels' circles and the quest rewards: PNG -> webp, + their frame-map JSON. Quality per atlas:
// the mastery glows are soft (q62), the live icons stay sharp (q72), the thin frame
// keeps detail (q80). Unallocated nodes reuse the sharp icons dimmed at render time,
// so there is no separate disabled atlas.
const ATLASES = [
  { name: 'skills', quality: 72 },
  { name: 'frame', quality: 80 },
  { name: 'mastery-effect-active', quality: 62 },
  { name: 'jewel-radius', quality: 72 },
  { name: 'quest-rewards', quality: 80 },
];
async function publishAtlas(name, quality, from, to) {
  const srcPng = fileURLToPath(new URL(`${name}.png`, from));
  const frameMap = JSON.parse(readFileSync(fileURLToPath(new URL(`${name}.json`, from)), 'utf8'));
  // Carry the atlas sheet's pixel size in the frame map so the server can crop notable
  // art from it without ever reading the binary webp (which the JSON-only path skips).
  const meta = await sharp(srcPng).metadata();
  frameMap.sheet = { w: meta.width, h: meta.height };
  writeFileSync(fileURLToPath(new URL(`${name}.json`, to)), JSON.stringify(frameMap));

  if (!jsonOnly) {
    await pngToWebp(srcPng, fileURLToPath(new URL(`${name}.webp`, to)), quality);
  }
  console.log(`atlas ${name}${jsonOnly ? ' (json only)' : ` -> webp (q${quality})`}`);
}

for (const { name, quality } of ATLASES) {
  await publishAtlas(name, quality, new URL('assets/', OUT), ASSETS);
}

// 3) centre art: per-class + per-ascendancy portraits + the two ring sprites
let centre = 0;
if (!jsonOnly) {
  const centreDir = fileURLToPath(new URL('centre/', OUT));
  for (const file of readdirSync(centreDir)) {
    if (!file.endsWith('.png')) { continue; }
    await pngToWebp(`${centreDir}${file}`, fileURLToPath(new URL(file.replace(/\.png$/, '.webp'), CENTRE)));
    centre += 1;
  }
}
console.log(`centre art: ${centre} -> webp`);

// 4) the passive tree of the Atlas: its data, atlases and backgrounds
const ATLAS_OUT = new URL('atlas-tree/', OUT);
const ATLAS_PUBLIC = new URL('atlas-tree/', PUBLIC);
mkdirSync(fileURLToPath(new URL('backgrounds/', ATLAS_PUBLIC)), { recursive: true });
copyFileSync(fileURLToPath(new URL('data.json', ATLAS_OUT)), fileURLToPath(new URL('data.json', ATLAS_PUBLIC)));

for (const { name, quality } of [
  { name: 'skills', quality: 72 },
  { name: 'frame', quality: 80 },
  { name: 'ui', quality: 80 },
  { name: 'lines', quality: LOSSLESS },
]) {
  await publishAtlas(name, quality, ATLAS_OUT, ATLAS_PUBLIC);
}

if (!jsonOnly) {
  const backgrounds = fileURLToPath(new URL('backgrounds/', ATLAS_OUT));
  for (const file of readdirSync(backgrounds).filter((name) => name.endsWith('.png'))) {
    await pngToWebp(`${backgrounds}${file}`, fileURLToPath(new URL(`backgrounds/${file.replace(/\.png$/, '.webp')}`, ATLAS_PUBLIC)), 72);
  }
}
console.log('atlas tree published');

// 5) content stamp. The patch is the caller's (the workflow's PATCH env, originally the
// app's detected version) - the stamp proves the export completed for that version.
stampVersion(process.env.PATCH);
console.log(`published to ${TREE_PUBLIC}/`);
