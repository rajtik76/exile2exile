// Where the extraction writes its app-ready output. Shared by build-data.mjs (which
// writes the GGPK JSON) and tree/publish.mjs (which fingerprints that same JSON into
// version.json), so the two can never drift apart and hash the wrong directory.

import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

// DATA_OUT roots the output tree somewhere else (a staging release dir) while
// keeping the repo-relative layout inside it; unset, outputs land in the repo.
export const DATA_ROOT = process.env.DATA_OUT
    ? resolve(process.env.DATA_OUT)
    : fileURLToPath(new URL('../../', import.meta.url));

export const GGPK_OUT = join(DATA_ROOT, 'resources/poe2/ggpk');
export const ICONS_OUT = join(DATA_ROOT, 'public/icons/poe2');
export const TREE_PUBLIC = join(DATA_ROOT, 'public/tree/current');
