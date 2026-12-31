import { afterEach, expect, test, vi } from 'vitest';
import { jewelReplacer, namedJewels, upgradedJewels } from '@/lib/upgradeDraft';
import type { TreeJewel } from '@/types/tree';

afterEach(() => vi.unstubAllGlobals());

test('a jewel on a base the data lacks is asked for once', async () => {
    const jewel = { baseType: 'Gone Jewel', mods: [] } as unknown as TreeJewel;

    vi.stubGlobal(
        'fetch',
        vi.fn(async () => ({
            ok: true,
            json: async () => ({
                plan: {
                    sections: {
                        single: {
                            tree: {
                                allocation: { jewels: { 7: { ...jewel } } },
                            },
                        },
                    },
                },
            }),
        })),
    );

    const named = namedJewels({ 7: jewel });
    const upgraded = await upgradedJewels(named);

    expect(named).toHaveLength(1);
    expect(upgraded).toEqual({ 7: jewel });
    expect(namedJewels(upgraded ?? {})).toEqual([]);
});

test('upgraded jewels replace the old ones, and the same tree always gives the same result', () => {
    const old = { baseType: 'Ruby', mods: [] } as unknown as TreeJewel;
    const gone = { baseType: 'Gone Jewel', mods: [] } as unknown as TreeJewel;
    const upgraded = { ...old, base: 'JewelStr' } as TreeJewel;
    const replace = jewelReplacer(
        [
            [7, old],
            [8, gone],
        ],
        { 7: upgraded, 8: { ...gone } },
    );
    const tree = { jewels: { 7: old, 8: gone } };
    const unchanged = { jewels: { 8: gone } };

    expect(replace(tree)).toEqual({ jewels: { 7: upgraded, 8: gone } });
    expect(replace(tree)).toBe(replace(tree));
    expect(replace(unchanged)).toBe(unchanged);
    expect(replace(null)).toBeNull();
});
