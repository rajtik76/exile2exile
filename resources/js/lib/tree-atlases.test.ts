import type { RenderResources } from '@poe2-toolkit/tree-react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

vi.mock('@/lib/assetVersion', () => ({
    withAssetVersion: (url: string) => url,
}));

import { atlasSprite, loadTreeAtlases } from '@/lib/tree-atlases';

/** A fake <img> whose `src` setter resolves the load on the next tick. */
class FakeImage {
    onload: (() => void) | null = null;
    onerror: (() => void) | null = null;
    set src(_value: string) {
        queueMicrotask(() => this.onload?.());
    }
}

beforeEach(() => {
    vi.stubGlobal('Image', FakeImage);
    vi.stubGlobal(
        'fetch',
        vi.fn((url: string) =>
            Promise.resolve({
                ok: true,
                json: () =>
                    Promise.resolve({
                        frames: url.includes('frame')
                            ? {
                                  normalActive: {
                                      frame: { x: 1, y: 2, w: 3, h: 4 },
                                  },
                              }
                            : {
                                  keystoneActive: {
                                      frame: { x: 5, y: 6, w: 7, h: 8 },
                                  },
                              },
                    }),
            } as unknown as Response),
        ),
    );
});

afterEach(() => {
    vi.unstubAllGlobals();
});

test('loads every node atlas and keys its frames as the extractor wrote them', async () => {
    const resources = await loadTreeAtlases('/tree/current');

    expect(resources.manifest.frames.normalActive).toEqual({
        atlas: 'frame',
        x: 1,
        y: 2,
        w: 3,
        h: 4,
    });
    expect(resources.manifest.frames.keystoneActive).toMatchObject({
        x: 5,
        y: 6,
    });
    expect(Object.keys(resources.atlases)).toEqual(
        expect.arrayContaining([
            'skills',
            'frame',
            'mastery-effect-active',
            'jewel-radius',
            'quest-rewards',
        ]),
    );
});

test('loads a tree that has no jewel circles or quest rewards', async () => {
    const found = vi.mocked(fetch).getMockImplementation()!;
    vi.mocked(fetch).mockImplementation((url, init) =>
        /jewel-radius|quest-rewards/.test(String(url))
            ? Promise.resolve({ ok: false, status: 404 } as Response)
            : found(url, init),
    );

    const resources = await loadTreeAtlases('/tree/patches/0.5');

    expect(Object.keys(resources.atlases)).toEqual([
        'skills',
        'frame',
        'mastery-effect-active',
    ]);
});

test('rejects when a manifest fetch is not ok', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve({
                ok: false,
                status: 404,
                json: () => Promise.resolve({}),
            } as unknown as Response),
        ),
    );

    await expect(loadTreeAtlases('/tree/current')).rejects.toThrow('HTTP 404');
});

test('rejects a manifest without a frame map', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve({
                ok: true,
                // JSON, but not an atlas manifest.
                json: () => Promise.resolve({ message: 'not found' }),
            } as unknown as Response),
        ),
    );

    await expect(loadTreeAtlases('/tree/current')).rejects.toThrow(
        'Malformed atlas manifest',
    );
});

/** A real <img> reporting a decoded sheet size, as a loaded atlas would. */
function loadedSheet(
    src: string,
    width: number,
    height: number,
): HTMLImageElement {
    const image = document.createElement('img');
    image.src = src;
    Object.defineProperty(image, 'naturalWidth', { value: width });
    Object.defineProperty(image, 'naturalHeight', { value: height });

    return image;
}

test('crops a known frame out of its loaded atlas sheet', function () {
    const resources = {
        manifest: {
            frames: {
                'normalActive:plusstrength.dds': {
                    atlas: 'skills',
                    x: 780,
                    y: 3727,
                    w: 64,
                    h: 64,
                },
            },
        },
        atlases: { skills: loadedSheet('/tree/skills.webp?v=abc', 2015, 3986) },
    } as unknown as RenderResources;

    expect(atlasSprite(resources, 'normalActive:plusstrength.dds')).toEqual({
        url: expect.stringContaining('/tree/skills.webp?v=abc'),
        x: 780,
        y: 3727,
        w: 64,
        h: 64,
        sheetW: 2015,
        sheetH: 3986,
    });
});

test('has no crop for an unknown key or an undecoded sheet', function () {
    const resources = {
        manifest: {
            frames: { known: { atlas: 'skills', x: 0, y: 0, w: 64, h: 64 } },
        },
        atlases: { skills: loadedSheet('/tree/skills.webp', 0, 0) },
    } as unknown as RenderResources;

    expect(atlasSprite(resources, 'missing')).toBeNull();
    expect(atlasSprite(resources, 'known')).toBeNull();
});
