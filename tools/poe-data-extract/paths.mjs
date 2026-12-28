// Where the extraction writes its app-ready output. Shared by build-data.mjs (which
// writes the GGPK JSON) and tree/publish.mjs (which fingerprints that same JSON into
// version.json), so the two can never drift apart and hash the wrong directory.

import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const TOOL_DIR = dirname(fileURLToPath(import.meta.url));

// DATA_OUT roots the output tree somewhere else (a staging release dir) while
// keeping the repo-relative layout inside it; unset, outputs land in the repo.
export const DATA_ROOT = process.env.DATA_OUT
    ? resolve(process.env.DATA_OUT)
    : resolve(TOOL_DIR, '../..');

const directory = (path) => (path ? resolve(path) : null);

// The downloaded GGG bundles, a folder per patch. Production keeps them on its persistent
// volume, where a deploy does not wipe them.
export const CACHE_DIR = directory(process.env.GGPK_CACHE_DIR) ?? join(TOOL_DIR, '.cache');

// The backups of raw patches (raw-backup.mjs). Unset: none are kept or read.
export const RAW_DIR = directory(process.env.GGPK_RAW_DIR);

export const GGPK_OUT = join(DATA_ROOT, 'resources/poe2/ggpk');
export const ICONS_OUT = join(DATA_ROOT, 'public/icons/poe2');
export const TREE_PUBLIC = join(DATA_ROOT, 'public/tree/current');
