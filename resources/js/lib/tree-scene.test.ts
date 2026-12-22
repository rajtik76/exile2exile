import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * The heavy renderer/normaliser imports tree-scene pulls in are stubbed so
 * these tests exercise only the fetch, validation and memoisation.
 */

vi.mock('@poe2-toolkit/tree-core/ggg', () => ({
    normalizeGggTree: (raw: unknown) => raw,
}));

vi.mock('@/lib/tree-atlases', () => ({
    ICON_ATLASES: ['skills'],
    loadTreeAtlases: vi.fn(),
}));

function mockTreeFetch(payload: unknown, ok = true, status = 200): void {
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve({
                ok,
                status,
                json: () => Promise.resolve(payload),
            } as Response),
        ),
    );
}

beforeEach(() => {
    // tree-scene memoises the raw fetch at module scope; reset it per case so
    // each test sees its own mocked payload.
    vi.resetModules();
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('treeAssetUrl', () => {
    it('builds a webp url under the asset base', async () => {
        const { treeAssetUrl, treeAssetBase } =
            await import('@/lib/tree-scene');

        expect(treeAssetBase).toBe('/tree/current/assets');
        expect(treeAssetUrl('skills')).toBe('/tree/current/assets/skills.webp');
    });
});

describe('loadTreeData', () => {
    it('normalises the raw payload and memoises across calls', async () => {
        const payload = { nodes: { 1: {} }, groups: {}, classes: [] };
        mockTreeFetch(payload);

        const { loadTreeData } = await import('@/lib/tree-scene');

        const first = await loadTreeData();
        await loadTreeData();

        // normalizeGggTree is stubbed to identity, so the raw payload comes back.
        expect(first).toEqual(payload);
        // Memoised: the shared raw fetch fired only once for both calls.
        expect(fetch).toHaveBeenCalledOnce();
    });

    it('fetches an older patch from its own snapshot, stamped with its hash and separately memoised', async () => {
        const payload = { nodes: { 1: {} }, groups: {}, classes: [] };
        mockTreeFetch(payload);

        const { loadTreeData, patchTree } = await import('@/lib/tree-scene');

        await loadTreeData();
        await loadTreeData(patchTree('4.4.3.1', 'abc'));
        await loadTreeData(patchTree('4.4.3.1', 'abc'));

        expect(fetch).toHaveBeenCalledTimes(2);
        expect(fetch).toHaveBeenLastCalledWith(
            '/tree/patches/4.4.3.1/data.json?v=abc',
        );
    });

    it('rejects a payload that is not a tree extract', async () => {
        // A misrouted or truncated response: JSON, but not the tree tables.
        mockTreeFetch({ message: 'not found' });

        const { loadTreeData } = await import('@/lib/tree-scene');

        await expect(loadTreeData()).rejects.toThrow('Malformed tree data');
    });

    it('starts afresh after a failed load', async () => {
        const payload = { nodes: { 1: {} }, groups: {}, classes: [] };
        const { loadTreeData } = await import('@/lib/tree-scene');

        mockTreeFetch(null, false, 503);
        await expect(loadTreeData()).rejects.toThrow('HTTP 503');

        mockTreeFetch(payload);
        await expect(loadTreeData()).resolves.toEqual(payload);
    });
});

describe('loadTreeResources', () => {
    beforeEach(async () => {
        vi.useFakeTimers();
        const { loadTreeAtlases } = await import('@/lib/tree-atlases');
        vi.mocked(loadTreeAtlases).mockReset();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('tries again when a sheet fails to load', async () => {
        const resources = { manifest: { frames: {} }, atlases: {} };
        const { loadTreeAtlases } = await import('@/lib/tree-atlases');
        vi.mocked(loadTreeAtlases)
            .mockRejectedValueOnce(new Error('offline'))
            .mockResolvedValue(resources);

        const { loadTreeResources } = await import('@/lib/tree-scene');
        const loading = loadTreeResources();
        await vi.runAllTimersAsync();

        await expect(loading).resolves.toBe(resources);
        expect(loadTreeAtlases).toHaveBeenCalledTimes(2);
    });

    it('gives up after its retries, and starts afresh for the next reader', async () => {
        const resources = { manifest: { frames: {} }, atlases: {} };
        const { loadTreeAtlases } = await import('@/lib/tree-atlases');
        vi.mocked(loadTreeAtlases).mockRejectedValue(new Error('offline'));

        const { loadTreeResources } = await import('@/lib/tree-scene');
        const failed = expect(loadTreeResources()).rejects.toThrow('offline');
        await vi.runAllTimersAsync();
        await failed;
        expect(loadTreeAtlases).toHaveBeenCalledTimes(3);

        vi.mocked(loadTreeAtlases).mockResolvedValue(resources);
        await expect(loadTreeResources()).resolves.toBe(resources);
    });

    it('delegates to the atlas loader and memoises the promise', async () => {
        const resources = { manifest: { frames: {} }, atlases: {} };
        const { loadTreeAtlases } = await import('@/lib/tree-atlases');
        vi.mocked(loadTreeAtlases).mockResolvedValue(resources);

        const { loadTreeResources } = await import('@/lib/tree-scene');

        await expect(loadTreeResources()).resolves.toBe(resources);
        await loadTreeResources();
        expect(loadTreeAtlases).toHaveBeenCalledOnce();
    });

    it('stamps the atlases of an older patch with its own hash, not the live one', async () => {
        const { loadTreeAtlases } = await import('@/lib/tree-atlases');
        vi.mocked(loadTreeAtlases).mockResolvedValue({
            manifest: { frames: {} },
            atlases: {},
        });

        const { loadTreeResources, patchTree } =
            await import('@/lib/tree-scene');

        await loadTreeResources(patchTree('4.4.3.1', 'abc'));

        const [assetBase, stamp] =
            vi.mocked(loadTreeAtlases).mock.lastCall ?? [];
        expect(assetBase).toBe('/tree/patches/4.4.3.1/assets');
        expect(stamp?.('/x.webp')).toBe('/x.webp?v=abc');
    });
});

describe('loadTreeIcons', () => {
    it('loads the skill icons even when the full set of sheets fails', async () => {
        vi.useFakeTimers();
        const icons = { manifest: { frames: {} }, atlases: {} };
        const { loadTreeAtlases } = await import('@/lib/tree-atlases');
        vi.mocked(loadTreeAtlases)
            .mockReset()
            .mockImplementation((_base, _stamp, names) =>
                names?.join() === 'skills'
                    ? Promise.resolve(icons)
                    : Promise.reject(new Error('frame.webp')),
            );

        const { loadTreeIcons, loadTreeResources } =
            await import('@/lib/tree-scene');
        const failed =
            expect(loadTreeResources()).rejects.toThrow('frame.webp');

        await expect(loadTreeIcons()).resolves.toBe(icons);
        await vi.runAllTimersAsync();
        await failed;
        vi.useRealTimers();
    });
});

describe('settledTreeData', () => {
    const tree = { nodes: {}, groups: {}, classes: [] };

    it('never starts the download, and reports the tree once another loader has it', async () => {
        mockTreeFetch(tree);

        const { loadTreeData, onTreeDataSettled, settledTreeData } =
            await import('@/lib/tree-scene');
        const listener = vi.fn();
        onTreeDataSettled(listener);

        expect(settledTreeData()).toBeNull();
        expect(fetch).not.toHaveBeenCalled();

        await loadTreeData();

        expect(listener).toHaveBeenCalledOnce();
        expect(settledTreeData()).toEqual(tree);
    });
});
