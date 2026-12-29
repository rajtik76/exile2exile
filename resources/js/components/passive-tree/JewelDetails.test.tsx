import { render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { reportError } from '@/lib/errorReport';
import type { TreeJewel } from '@/types/tree';
import { JewelDetails } from './nodeTooltip';

vi.mock('@/lib/errorReport', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    reportError: vi.fn(),
}));

// What the lazy import of a chunk that is gone after a deploy ends in.
vi.mock('./JewelCard', () => {
    throw new Error('Failed to fetch dynamically imported module');
});

test('a jewel whose card cannot be loaded keeps its text', async () => {
    // React logs every caught error.
    const log = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    const jewel = {
        name: 'Rift Prism',
        rarity: 'RARE',
        baseType: 'Ruby',
        icon: null,
        mods: ['8% increased Fire Damage'],
        item: {},
    } as unknown as TreeJewel;

    render(<JewelDetails jewel={jewel} />);
    await vi.waitFor(() => expect(reportError).toHaveBeenCalled());

    expect(screen.getByText('Rift Prism')).toBeTruthy();
    expect(screen.getByText('% increased Fire Damage')).toBeTruthy();
    log.mockRestore();
});
