import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import FilterPanel from '@/components/planner/FilterPanel';

// The embedded live preview fetches /filter/preview; stub the network so the panel
// renders standalone.
vi.stubGlobal(
    'fetch',
    vi.fn(() => new Promise(() => {})),
);

const themes = [{ value: 'default', label: 'Default', swatch: '#c8aa6e' }];

const strictness = [
    { value: '0-soft', label: 'Soft', level: 0 },
    { value: '1-regular', label: 'Regular', level: 1 },
    { value: '6-uber-plus-strict', label: 'Uber-plus strict', level: 6 },
];

// Regular still lists gold; the strictest level has nothing left to toggle for it.
const categories = {
    '0-soft': [
        { value: 'gold-piles', label: 'Gold (small & medium piles)' },
        { value: 'jewels', label: 'Jewels' },
    ],
    '1-regular': [
        { value: 'gold-piles', label: 'Gold (small & medium piles)' },
        { value: 'jewels', label: 'Jewels' },
    ],
    '6-uber-plus-strict': [{ value: 'jewels', label: 'Jewels' }],
};

const renderPanel = () =>
    render(
        <FilterPanel
            themes={themes}
            strictness={strictness}
            categories={categories}
            buildSlug="abc123"
        />,
    );

const downloadHref = (): string =>
    screen.getByRole('link', { name: /^Download/ }).getAttribute('href') ?? '';

const open = (field: RegExp): void => {
    fireEvent.keyDown(screen.getByRole('button', { name: field }), {
        key: 'Enter',
    });
};

const GOLD = 'Gold (small & medium piles)';

test('a category turned off is left out of the download, and the menu stays for another', () => {
    renderPanel();
    expect(downloadHref()).not.toContain('off=');

    open(/^Categories: All shown/);
    fireEvent.click(screen.getByRole('menuitemcheckbox', { name: GOLD }));

    expect(downloadHref()).toContain('off=gold-piles');
    expect(screen.getByText('1 hidden')).toBeTruthy();
    fireEvent.click(screen.getByRole('menuitemcheckbox', { name: GOLD }));
    expect(downloadHref()).not.toContain('off=');
});

test('only the categories of the chosen strictness are listed, and stale picks leave the URL', () => {
    renderPanel();
    open(/^Categories/);
    fireEvent.click(screen.getByRole('menuitemcheckbox', { name: GOLD }));
    fireEvent.keyDown(document.activeElement!, { key: 'Escape' });

    // The strictest level has no gold blocks left: the pick no longer reaches the URL.
    open(/^Strictness: Regular/);
    fireEvent.click(
        screen.getByRole('menuitemcheckbox', { name: 'Uber-plus strict' }),
    );
    fireEvent.click(screen.getByRole('menuitemcheckbox', { name: 'Regular' }));
    expect(downloadHref()).not.toContain('off=');
    expect(downloadHref()).toContain('strictness=6-uber-plus-strict');
    expect(screen.getByText('All shown')).toBeTruthy();

    // Back on a permissive level the pick transparently returns.
    fireEvent.click(screen.getByRole('menuitemcheckbox', { name: 'Regular' }));
    expect(downloadHref()).toContain('off=gold-piles');
});

test('several strictness levels go in one download, and the last one cannot be unticked', () => {
    renderPanel();
    open(/^Strictness: Regular/);
    const tick = (name: string) =>
        fireEvent.click(screen.getByRole('menuitemcheckbox', { name }));

    tick('Regular');
    expect(downloadHref()).toContain('strictness=1-regular');

    tick('Uber-plus strict');
    tick('Soft');
    expect(downloadHref()).toContain(
        'strictness=0-soft,1-regular,6-uber-plus-strict',
    );
    expect(screen.getByText('3 levels')).toBeTruthy();
    expect(screen.getByText('Download 3 filters (ZIP)')).toBeTruthy();

    tick('Regular');
    tick('Uber-plus strict');
    expect(downloadHref()).toMatch(/strictness=0-soft$/);
    expect(screen.getByText('Download filter')).toBeTruthy();
});
