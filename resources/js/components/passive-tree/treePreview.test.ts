import { buildAscendancyGraph, buildTreeGraph } from '@poe2-toolkit/tree-core';
import type { TreeData, TreeNode } from '@poe2-toolkit/tree-core';
import { describe, expect, it } from 'vitest';
import { ascendancyPreviewFor, previewFor } from './treePreview';

/**
 * `previewFor` and `ascendancyPreviewFor` drive the hover overlay: the gold path
 * a click would allocate, or the removal-tinted set + edges it would remove.
 * These tests pin both against a hand-built miniature tree.
 */

/** A node with only the fields tree-core's allocation reads. */
function node(
    skill: number,
    links: number[],
    extra: Partial<TreeNode> = {},
): TreeNode {
    return {
        skill,
        group: 0,
        orbit: 0,
        orbitIndex: 0,
        x: 0,
        y: 0,
        connections: links.map((id) => ({ id, orbit: 0 })),
        name: `Node ${skill}`,
        icon: '',
        stats: [],
        ...extra,
    } as TreeNode;
}

// Main tree: start(0)-1-2 trunk; 2 is a junction to leaves 3 and 4.
// Ascendancy "Asc": start 10-11-12.
const data = {
    version: 'test',
    constants: {},
    groups: {},
    nodes: {
        0: node(0, [1], { classesStart: ['Test'] }),
        1: node(1, [0, 2]),
        2: node(2, [1, 3, 4]),
        3: node(3, [2]),
        4: node(4, [2]),
        10: node(10, [11], {
            ascendancyName: 'Asc',
            isAscendancyStart: true,
        }),
        11: node(11, [10, 12], { ascendancyName: 'Asc' }),
        12: node(12, [11], { ascendancyName: 'Asc' }),
    },
    classes: [],
    jewelSlots: [],
    bounds: { minX: 0, minY: 0, maxX: 0, maxY: 0 },
} as unknown as TreeData;

const start = 0;
const graph = buildTreeGraph(data, start);

describe('previewFor - removal', () => {
    it('marks the clicked junction, its branches, and the edges between them', () => {
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [1, 2, 3, 4], weaponSets: {} },
            2,
            0,
        );

        expect(preview?.kind).toBe('remove');
        // The clicked node and everything that depended on it (PoB semantics).
        expect([...(preview?.nodes ?? [])].sort()).toEqual([2, 3, 4]);
        // The edges from the junction to each branch, 1:1 with what is deleted.
        expect([...(preview?.edges ?? [])].sort()).toEqual(['2-3', '2-4']);
    });

    it('marks just the clicked tip, with no edge', () => {
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [1, 2, 3, 4], weaponSets: {} },
            4,
            0,
        );

        expect([...(preview?.nodes ?? [])]).toEqual([4]);
        expect(preview?.edges.size).toBe(0);
    });
});

describe('previewFor - allocate', () => {
    it('returns the path to add and its edges, anchored to the tree', () => {
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [], weaponSets: {} },
            3,
            0,
        );

        expect(preview?.kind).toBe('add');
        expect([...(preview?.nodes ?? [])].sort()).toEqual([1, 2, 3]);
        expect([...(preview?.edges ?? [])].sort()).toEqual([
            '0-1',
            '1-2',
            '2-3',
        ]);
    });

    it('tints a weapon-set path in its set', () => {
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [], weaponSets: {} },
            3,
            1,
        );

        expect(preview?.weaponSet).toBe(1);
    });

    it('shows the weapon-set branch a basic path turns basic', () => {
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [1, 2], weaponSets: { 1: 1, 2: 1 } },
            3,
            0,
        );

        expect([...(preview?.nodes ?? [])]).toEqual([3]);
        expect([...(preview?.promotes ?? [])].sort()).toEqual([1, 2]);
    });

    it('shows the cut-off nodes the same click prunes', () => {
        // 4 hangs on nothing (a stale import); any click prunes it.
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [4], weaponSets: {} },
            1,
            0,
        );

        expect([...(preview?.nodes ?? [])]).toEqual([1]);
        expect([...(preview?.removes ?? [])]).toEqual([4]);
    });

    it('returns null when the target is unreachable in this mode', () => {
        // 2 belongs to weapon set II; a set I path to 3 would have to cross it.
        const preview = previewFor(
            data,
            graph,
            start,
            { allocated: [1, 2], weaponSets: { 1: 2, 2: 2 } },
            3,
            1,
        );

        expect(preview).toBeNull();
    });
});

describe('ascendancyPreviewFor', () => {
    const ascGraph = buildAscendancyGraph(data, 'Asc');

    it('previews the ascendancy path a click allocates', () => {
        const preview = ascendancyPreviewFor(
            data,
            'Asc',
            { allocated: [], weaponSets: {} },
            12,
            start,
            graph,
            ascGraph,
        );

        expect(preview?.kind).toBe('add');
        expect([...(preview?.nodes ?? [])].sort()).toEqual([11, 12]);
        expect([...(preview?.edges ?? [])].sort()).toEqual(['10-11', '11-12']);
    });

    it('previews what a click removes, keeping the main tree', () => {
        const preview = ascendancyPreviewFor(
            data,
            'Asc',
            { allocated: [1, 11, 12], weaponSets: {} },
            11,
            start,
            graph,
            ascGraph,
        );

        expect(preview?.kind).toBe('remove');
        expect([...(preview?.nodes ?? [])].sort()).toEqual([11, 12]);
        expect([...(preview?.edges ?? [])]).toEqual(['11-12']);
    });
});
