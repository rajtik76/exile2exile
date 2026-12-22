// Writes public/tree/current/version.json. The app reads it (via a <meta> tag) and
// appends ?v=<hash> to every tree asset URL, so a data refresh busts the browser cache
// while unchanged data keeps the long immutable cache served from the version-less
// /tree/current path. Both writers of that directory call it - publish.mjs (the tree)
// and build-data.mjs (tooltips.json) - so running either alone never leaves a stale stamp.

import { existsSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { extractorFingerprint } from '../fingerprint.mjs';
import { GGPK_OUT, TREE_PUBLIC } from '../paths.mjs';

/**
 * Hash the published tree into `v` and every GGPK JSON (on top of `v`) into `data`.
 * The app keys every derived-data cache on `data`, so it must move with ANY extracted
 * data the server reads - `v` alone only tracks the tree, and a same-patch re-extraction
 * that changed only items would keep serving the old caches. `patch` is the version the
 * data was built for; the app shows it as the game version its data is on. `extractor`
 * is the extractor that built it (see fingerprint.mjs).
 *
 * @param {string} patch
 * @returns {{ v: string, data: string, patch: string, extractor: string }}
 */
export function stampVersion(patch) {
  if (!patch) {
    throw new Error('A patch is required (the version this data was built for) to stamp version.json.');
  }

  // Order-stable, and excludes the stamp file itself.
  const treeHash = createHash('sha256');
  for (const rel of readdirSync(TREE_PUBLIC, { recursive: true }).sort()) {
    if (rel === 'version.json') { continue; }
    const abs = join(TREE_PUBLIC, rel);
    if (!statSync(abs).isFile()) { continue; }
    treeHash.update(rel);
    treeHash.update(readFileSync(abs));
  }
  const v = treeHash.digest('hex').slice(0, 12);

  const dataHash = createHash('sha256');
  dataHash.update(v);
  for (const file of readdirSync(GGPK_OUT).filter((name) => name.endsWith('.json')).sort()) {
    dataHash.update(file);
    dataHash.update(readFileSync(join(GGPK_OUT, file)));
  }
  const data = dataHash.digest('hex').slice(0, 12);

  const stamp = { v, data, patch, extractor: extractorFingerprint() };
  writeFileSync(join(TREE_PUBLIC, 'version.json'), `${JSON.stringify(stamp)}\n`);
  console.log(`version stamp: ${v}, data ${data} (patch ${patch})`);

  return stamp;
}

/**
 * Re-hash after a data-only rebuild (build-data.mjs) without claiming a new patch: the
 * tree under the stamp is still whatever publish.mjs last wrote. `fallbackPatch` only
 * applies when nothing was published yet.
 *
 * @param {string} fallbackPatch
 * @returns {{ v: string, data: string, patch: string, extractor: string }}
 */
export function restampData(fallbackPatch) {
  const stampFile = join(TREE_PUBLIC, 'version.json');
  const publishedPatch = existsSync(stampFile) ? JSON.parse(readFileSync(stampFile, 'utf8')).patch : null;

  return stampVersion(publishedPatch || fallbackPatch);
}
