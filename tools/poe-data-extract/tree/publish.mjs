// Publishes the tree extract into the app: data.json + classes.json + the renderer atlases +
// centre art, into public/tree/current/. The renderer loads webp, so the extractor's
// PNG output is re-encoded with `sharp` (prebuilt binaries on macOS + CI Linux). This
// is the consumer-side publish step: it consumes `@poe2-tree/extractor`'s
// output (out/tree/), it is not part of extraction.
//
// Usage: node tree/publish.mjs   (after the extractor wrote out/tree/)

import { mkdirSync, copyFileSync, existsSync, readdirSync, readFileSync, writeFileSync, statSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { createHash } from 'node:crypto';
import sharp from 'sharp';
import { GGPK_OUT, TREE_PUBLIC } from '../paths.mjs';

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
const pngToWebp = (pngPath, webpPath, quality = 80) =>
  sharp(pngPath).webp({ quality, alphaQuality: quality, effort: 6 }).toFile(webpPath);

// DATA_JSON_ONLY (the pre-test extraction) publishes only the JSON the server reads -
// data.json + the atlas frame maps with their sheet size - and skips the heavy webp
// encode and centre art, which are client-render-only.
const jsonOnly = Boolean(process.env.DATA_JSON_ONLY);

// 1) data.json + classes.json (the class catalog the server and the class pickers read)
for (const file of ['data.json', 'classes.json']) {
  copyFileSync(fileURLToPath(new URL(file, OUT)), fileURLToPath(new URL(file, PUBLIC)));
  console.log(`${file} published`);
}

// 2) the three node atlases: PNG -> webp, + their frame-map JSON. Quality per atlas:
// the mastery glows are soft (q62), the live icons stay sharp (q72), the thin frame
// keeps detail (q80). Unallocated nodes reuse the sharp icons dimmed at render time,
// so there is no separate disabled atlas.
const ATLASES = [
  { name: 'skills', quality: 72 },
  { name: 'frame', quality: 80 },
  { name: 'mastery-effect-active', quality: 62 },
];
for (const { name, quality } of ATLASES) {
  const srcPng = fileURLToPath(new URL(`assets/${name}.png`, OUT));
  const frameMap = JSON.parse(readFileSync(fileURLToPath(new URL(`assets/${name}.json`, OUT)), 'utf8'));
  // Carry the atlas sheet's pixel size in the frame map so the server can crop notable
  // art from it without ever reading the binary webp (which the JSON-only path skips).
  const meta = await sharp(srcPng).metadata();
  frameMap.sheet = { w: meta.width, h: meta.height };
  writeFileSync(fileURLToPath(new URL(`${name}.json`, ASSETS)), JSON.stringify(frameMap));

  if (!jsonOnly) {
    await pngToWebp(srcPng, fileURLToPath(new URL(`${name}.webp`, ASSETS)), quality);
  }
  console.log(`atlas ${name}${jsonOnly ? ' (json only)' : ` -> webp (q${quality})`}`);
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

// 4) content stamp. Hash everything just published into version.json. The app
// reads it (via a <meta> tag) and appends ?v=<hash> to every tree asset URL, so
// a data refresh busts the browser cache while unchanged data keeps the long
// immutable cache served from the version-less /tree/current path. The hash is
// order-stable and excludes the stamp file itself.
const publicDir = fileURLToPath(PUBLIC);
const stampHash = createHash('sha256');
for (const rel of readdirSync(publicDir, { recursive: true }).sort()) {
  if (rel === 'version.json') { continue; }
  const abs = `${publicDir}${rel}`;
  if (!statSync(abs).isFile()) { continue; }
  stampHash.update(rel);
  stampHash.update(readFileSync(abs));
}
const version = stampHash.digest('hex').slice(0, 12);
// Stamp the patch the data was built from alongside the content hash, so the app can
// show which game version its committed data is on. The patch is the caller's (the
// workflow's PATCH env, originally the app's detected version) - this stamp proves the
// export completed for that version.
const patch = process.env.PATCH;
if (!patch) {
  throw new Error('PATCH env is required (the version this data was built for); set it before running publish.mjs.');
}

// 5) data fingerprint. The app keys every derived-data cache on it, so it must move
// with ANY extracted data the server reads - the GGPK item/gem/rune/mod JSON as well
// as the tree. `v` alone only tracks the tree, so a same-patch re-extraction that
// changed only items would keep serving the old caches.
const dataHash = createHash('sha256');
dataHash.update(version);
for (const file of readdirSync(GGPK_OUT).filter((name) => name.endsWith('.json')).sort()) {
  dataHash.update(file);
  dataHash.update(readFileSync(resolve(GGPK_OUT, file)));
}
const data = dataHash.digest('hex').slice(0, 12);

writeFileSync(`${publicDir}version.json`, `${JSON.stringify({ v: version, data, patch })}\n`);
console.log(`version stamp: ${version}, data ${data} (patch ${patch})`);
console.log(`published to ${publicDir}`);
