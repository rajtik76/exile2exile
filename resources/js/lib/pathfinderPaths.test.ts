import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import {
    ascendancyNodeOwner,
    buildTreeGraph,
    migrateVariantChoices,
    passivePointBonus,
    pruneAllocation,
    toggleAllocationInMode,
    toggleAscendancyAllocation,
} from '@poe2-toolkit/tree-core';
import type {
    ClassDef,
    TreeData,
    TreeGraph,
    WeaponSetAllocation,
} from '@poe2-toolkit/tree-core';
import { normalizeGggTree } from '@poe2-toolkit/tree-core/ggg';
import type { GggTreeJson } from '@poe2-toolkit/tree-core/ggg';
import { beforeAll, describe, expect, it } from 'vitest';
import { TREE_VERSION } from '@/lib/tree-scene';

/*
 * Pathfinder on the live tree (1.0.0.5.2 and later): Path Seeker became a
 * multiple-choice parent with the paths as nodes of their own. Needs the
 * extracted tree, which CI's unit run does not download.
 */
const DATA_FILE = resolve(__dirname, '../../../public/tree/current/data.json');
const PATH_SEEKER = 16433;
const WARRIOR_PATH = 57253;
const SORCERESS_PATH = 12795;
const PASSIVE_POINTS = 12183;
const MELEE_DAMAGE = 3936;
const SPELL_DAMAGE = 4739;

function liveTree(): TreeData | null {
    if (!existsSync(DATA_FILE)) {
        return null;
    }

    const data = normalizeGggTree(
        JSON.parse(readFileSync(DATA_FILE, 'utf8')) as GggTreeJson,
        TREE_VERSION,
    );

    return data.nodes[PATH_SEEKER]?.isMultipleChoice ? data : null;
}

const data = liveTree();

describe.skipIf(data === null)('Pathfinder paths on the live tree', () => {
    // Collection runs this body even when skipped, so the tree is read in beforeAll.
    let tree: TreeData;
    let ranger: ClassDef;
    let owner: string;
    let graph: TreeGraph;

    beforeAll(() => {
        tree = data as TreeData;
        ranger = tree.classes.find((cls) => cls.name === 'Ranger')!;
        const pathfinder = ranger.ascendancies.find(
            (asc) => asc.name === 'Pathfinder',
        )!;
        owner = ascendancyNodeOwner(tree, pathfinder.id);
        graph = buildTreeGraph(tree, ranger.startNode);
    });

    const loaded = (saved: WeaponSetAllocation): WeaponSetAllocation =>
        pruneAllocation(
            tree,
            ranger.startNode,
            migrateVariantChoices(tree, saved),
        );

    it('turns a saved Warrior pick into its path node and keeps what it roots', () => {
        const next = loaded({
            allocated: [PASSIVE_POINTS, PATH_SEEKER, MELEE_DAMAGE],
            weaponSets: {},
            variantChoices: { [PATH_SEEKER]: WARRIOR_PATH },
        });

        expect(next.allocated).toEqual(
            expect.arrayContaining([PATH_SEEKER, WARRIOR_PATH, MELEE_DAMAGE]),
        );
        expect(next.variantChoices ?? {}).toEqual({});
        expect(passivePointBonus(tree, next.allocated)).toBeGreaterThanOrEqual(
            4,
        );
    });

    it('gives a Path Seeker saved without a pick the Sorceress path it took then', () => {
        const next = loaded({
            allocated: [PASSIVE_POINTS, PATH_SEEKER, SPELL_DAMAGE],
            weaponSets: {},
        });

        expect(next.allocated).toEqual(
            expect.arrayContaining([PATH_SEEKER, SORCERESS_PATH, SPELL_DAMAGE]),
        );
    });

    it('paths from the picked start alone and drops it with the path', () => {
        const click = (current: WeaponSetAllocation, skill: number) =>
            tree.nodes[skill]?.ascendancyName === owner
                ? toggleAscendancyAllocation(
                      tree,
                      owner,
                      current,
                      skill,
                      ranger.startNode,
                      graph,
                  )
                : toggleAllocationInMode(
                      tree,
                      ranger.startNode,
                      current,
                      skill,
                      0,
                      graph,
                  );

        let build: WeaponSetAllocation = { allocated: [], weaponSets: {} };
        build = click(build, PATH_SEEKER);
        build = click(build, WARRIOR_PATH);

        expect(build.allocated).toContain(WARRIOR_PATH);

        const before = new Set(build.allocated);
        build = click(build, MELEE_DAMAGE);

        expect(build.allocated.filter((id) => !before.has(id))).toEqual([
            MELEE_DAMAGE,
        ]);

        build = click(build, SORCERESS_PATH);

        expect(build.allocated).toContain(SORCERESS_PATH);
        expect(build.allocated).not.toContain(WARRIOR_PATH);
        expect(build.allocated).not.toContain(MELEE_DAMAGE);
    });
});
