// Decodes the GGPK tables the pipeline reads into tables/English/<Name>.json through
// @poe2-toolkit/ggpk's exportTables: every column each toolkit extractor reads (its
// GGPK_COLUMNS) plus the tables this tool reads on its own (config.example.json:
// build-data.mjs, mod-catalogue.mjs, pob-compare). Bundles come from the same .cache
// the extractors read later, so tables and files stay on one patch. A second run on the
// same patch decodes nothing; bundles of every other patch are pruned afterwards.
//
// Usage: npm run extract   (runs resolvePatch.mjs first via the "preextract" npm hook,
// which writes the config.json this reads its patch from - `node extract.mjs` directly
// skips that and will fail without one)

import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { exportTables, pruneCache } from '@poe2-toolkit/ggpk';
import { GGPK_COLUMNS as GEM_COLUMNS } from '@poe2-toolkit/gem-extractor';
import { GGPK_COLUMNS as ITEM_COLUMNS } from '@poe2-toolkit/item-extractor';
import { GGPK_COLUMNS as MOD_COLUMNS } from '@poe2-toolkit/mod-extractor';
import { GGPK_COLUMNS as PAPERDOLL_COLUMNS } from '@poe2-toolkit/paperdoll-extractor';
import { GGPK_COLUMNS as RUNE_COLUMNS } from '@poe2-toolkit/rune-extractor';
import { GGPK_COLUMNS as TOOLTIP_COLUMNS } from '@poe2-toolkit/tooltip-extractor';
import { GGPK_COLUMNS as TREE_COLUMNS } from '@poe2-toolkit/tree-extractor';

const toolDir = fileURLToPath(new URL('./', import.meta.url));
const config = JSON.parse(await readFile(join(toolDir, 'config.json'), 'utf-8'));

if (!config.patch) {
  console.error('config.json has no "patch" (run through `npm run extract`).');
  process.exit(1);
}

const cacheDir = join(toolDir, '.cache');

const exportOptions = {
  patch: config.patch,
  tables: [
    ...TREE_COLUMNS,
    ...ITEM_COLUMNS,
    ...GEM_COLUMNS,
    ...RUNE_COLUMNS,
    ...MOD_COLUMNS,
    ...PAPERDOLL_COLUMNS,
    ...TOOLTIP_COLUMNS,
    ...config.tables,
  ],
  tablesDir: join(toolDir, 'tables/English'),
  cacheDir,
  refreshSchema: process.env.REFRESH_SCHEMA === '1',
};

// A schema kept from an earlier export may predate a column a newer extractor reads;
// the toolkit then asks for a refresh, so one retry with the latest schema follows.
const exportWithFreshSchemaOnDemand = async () => {
  try {
    return await exportTables(exportOptions);
  } catch (error) {
    if (exportOptions.refreshSchema || !String(error?.message).includes('refreshSchema')) {
      throw error;
    }

    console.warn(`kept table schema is stale, decoding again with the latest:\n${error.message}`);

    return exportTables({ ...exportOptions, refreshSchema: true });
  }
};

const { decoded, removed } = await exportWithFreshSchemaOnDemand();

console.log(`tables: ${decoded.length} decoded, ${removed.length} removed`);

const pruned = await pruneCache({ cacheDir, keep: [config.patch] });

if (pruned.length > 0) {
  console.log(`bundle cache pruned: ${pruned.join(', ')}`);
}
