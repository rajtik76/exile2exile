import type { CatalogClass, TreeData } from '@poe2-toolkit/tree-core';
import { act, renderHook, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

// Keep the catalog under test free of the tree-scene asset plumbing.
vi.mock('@/lib/tree-scene', () => ({
    TREE_BASE: '/tree/current',
    treeAssetUrl: (name: string) => `/tree/current/assets/${name}.webp`,
}));
vi.mock('@/lib/assetVersion', () => ({
    withAssetVersion: (url: string) => url,
}));

import {
    ascendancyLabel,
    centreSprites,
    classPortraitUrl,
    resolveAscendancyName,
    resolveClassId,
} from '@/lib/classCatalog';

vi.mock('@/lib/errorReport', () => ({ reportCaught: vi.fn() }));

const tree = {
    classes: [
        { id: 0, name: 'Witch', ascendancies: [] },
        { id: 1, name: 'Ranger', ascendancies: [] },
        {
            id: 2,
            name: 'Mercenary',
            ascendancies: [
                {
                    id: 'Tactician',
                    name: 'Tactician',
                    internalId: 'Mercenary1',
                },
                {
                    id: 'Witchhunter',
                    name: 'Witchhunter',
                    internalId: 'Mercenary2',
                },
            ],
        },
    ],
} as unknown as TreeData;

const catalog: CatalogClass[] = [
    {
        id: 0,
        name: 'Witch',
        portrait: 'portrait-witch',
        ascendancies: [
            {
                id: 'Blood Mage',
                name: 'Blood Mage',
                internalId: 'Witch2',
                portrait: 'ascendancy-blood-mage',
            },
        ],
    },
    {
        id: 7,
        name: 'Mercenary',
        portrait: 'portrait-mercenary',
        ascendancies: [
            {
                id: 'Witchhunter',
                name: 'Witchhunter',
                internalId: 'Mercenary2',
                portrait: 'ascendancy-witchhunter',
            },
        ],
    },
];

describe('resolveClassId', () => {
    it('resolves a class name case-insensitively to its live id', () => {
        expect(resolveClassId(tree, 'witch')).toBe(0);
        expect(resolveClassId(tree, 'Ranger')).toBe(1);
    });

    it('returns null for an empty or unknown name', () => {
        expect(resolveClassId(tree, null)).toBeNull();
        expect(resolveClassId(tree, '')).toBeNull();
        expect(resolveClassId(tree, 'Templar')).toBeNull();
    });
});

describe('resolveAscendancyName', () => {
    it('resolves the display-name key the class gallery stores', () => {
        expect(resolveAscendancyName(tree, 'Mercenary', 'Witchhunter')).toBe(
            'Witchhunter',
        );
    });

    it('resolves the GGG internal id the PoB import stores', () => {
        expect(resolveAscendancyName(tree, 'Mercenary', 'Mercenary2')).toBe(
            'Witchhunter',
        );
        expect(resolveAscendancyName(tree, 'mercenary', 'Mercenary1')).toBe(
            'Tactician',
        );
    });

    it('returns null for a missing class, ascendancy or key', () => {
        expect(resolveAscendancyName(tree, null, 'Witchhunter')).toBeNull();
        expect(resolveAscendancyName(tree, 'Mercenary', null)).toBeNull();
        expect(resolveAscendancyName(tree, 'Templar', 'Templar1')).toBeNull();
        expect(resolveAscendancyName(tree, 'Mercenary', 'Nope')).toBeNull();
        expect(resolveAscendancyName(tree, 'Witch', 'Witch1')).toBeNull();
    });
});

/**
 * `ascendancyLabel` lets the planner pages label a build without the passive tree:
 * from the catalog, or from the server's resolution while the catalog loads. The one
 * thing it must never do is put a raw internal id in front of a reader.
 */
describe('ascendancyLabel', () => {
    it('names an ascendancy by either key the catalog lists', () => {
        expect(ascendancyLabel(catalog, 'Mercenary', 'Witchhunter', null)).toBe(
            'Witchhunter',
        );
        expect(ascendancyLabel(catalog, 'witch', 'Witch2', null)).toBe(
            'Blood Mage',
        );
    });

    it('takes the server resolution while the catalog loads', () => {
        expect(
            ascendancyLabel(null, 'Mercenary', 'Mercenary2', 'Witchhunter'),
        ).toBe('Witchhunter');
    });

    it('returns null rather than echoing an unresolved id', () => {
        expect(
            ascendancyLabel(null, 'Mercenary', 'Mercenary2', null),
        ).toBeNull();
        expect(
            ascendancyLabel(catalog, 'Mercenary', 'Blood Mage', null),
        ).toBeNull();
    });

    it('returns null for a missing class or ascendancy', () => {
        expect(
            ascendancyLabel(catalog, 'Mercenary', null, 'Witchhunter'),
        ).toBeNull();
        expect(ascendancyLabel(catalog, null, 'Witchhunter', 'X')).toBeNull();
        expect(ascendancyLabel(catalog, 'Ranger', '', 'Deadeye')).toBeNull();
    });
});

describe('classPortraitUrl', () => {
    it('shows the ascendancy portrait, else the class portrait', () => {
        expect(classPortraitUrl(catalog, 'Witch', 'Blood Mage')).toBe(
            '/tree/current/assets/centre/ascendancy-blood-mage.webp',
        );
        expect(classPortraitUrl(catalog, 'Witch', 'Witch2')).toBe(
            '/tree/current/assets/centre/ascendancy-blood-mage.webp',
        );
        expect(classPortraitUrl(catalog, 'witch')).toBe(
            '/tree/current/assets/centre/portrait-witch.webp',
        );
        expect(classPortraitUrl(catalog, 'Witch', 'Titan')).toBe(
            '/tree/current/assets/centre/portrait-witch.webp',
        );
    });

    it('returns null for a class the catalog does not list', () => {
        expect(classPortraitUrl(catalog, '?')).toBeNull();
        expect(classPortraitUrl(catalog, 'Templar')).toBeNull();
    });
});

describe('centreSprites', () => {
    it('returns undefined without a known class', () => {
        expect(centreSprites(tree, 99, null)).toBeUndefined();
        expect(centreSprites(tree, null, null)).toBeUndefined();
    });

    it('builds the hub from the ascendancy portrait and both rings, each whole', () => {
        expect(centreSprites(tree, 2, 'Witchhunter')).toEqual({
            portrait: {
                url: '/tree/current/assets/centre/ascendancy-witchhunter.webp',
            },
            ringStatic: { url: '/tree/current/assets/centre/ring-static.webp' },
            ringActive: { url: '/tree/current/assets/centre/ring-active.webp' },
        });
    });

    it('shows the class portrait without an ascendancy', () => {
        expect(centreSprites(tree, 0, null)?.portrait?.url).toBe(
            '/tree/current/assets/centre/portrait-witch.webp',
        );
    });
});

describe('useClassCatalog', () => {
    // A fresh module per test: the catalog is cached module-wide once loaded.
    async function freshHook() {
        vi.resetModules();

        return (await import('@/lib/classCatalog')).useClassCatalog;
    }

    it('reports a failed load and loads again on retry', async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce(new Response(null, { status: 404 }))
            .mockResolvedValueOnce(Response.json(catalog));
        vi.stubGlobal('fetch', fetchMock);
        const useClassCatalog = await freshHook();

        const { result } = renderHook(() => useClassCatalog());

        await waitFor(() => expect(result.current.failed).toBe(true));
        expect(result.current.classes).toBeNull();

        act(() => result.current.retry());

        await waitFor(() => expect(result.current.classes).toEqual(catalog));
        expect(result.current.failed).toBe(false);
        expect(fetchMock).toHaveBeenCalledTimes(2);

        vi.unstubAllGlobals();
    });
});
