import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
    Link: (props: React.ComponentProps<'a'>) => <a {...props} />,
}));
vi.mock('@/routes', () => ({ news: { url: () => '/news' } }));
vi.mock('@/lib/news', () => ({
    NEWS: [
        {
            id: 'newest',
            date: '2027-03-01',
            title: 'Newest feature',
            notice: { icon: '' },
        },
        {
            id: 'older',
            date: '2027-02-01',
            title: 'Older feature',
            notice: { icon: '' },
        },
    ],
}));

/** The line as a fresh page load draws it: what was closed is known from storage alone. */
async function openPage(): Promise<void> {
    cleanup();
    vi.resetModules();

    const { default: NewsLine } = await import('./NewsLine');

    render(<NewsLine />);
}

const line = () => screen.queryByRole('complementary');

beforeEach(() => {
    vi.useFakeTimers({ now: new Date('2027-03-02'), toFake: ['Date'] });
    localStorage.clear();
});

afterEach(() => {
    cleanup();
    vi.useRealTimers();
    vi.restoreAllMocks();
});

test('the newest feature is announced, with a link to its entry', async () => {
    await openPage();

    screen.getByText('Newest feature');
    expect(screen.getByRole('link').getAttribute('href')).toBe('/news#newest');
});

test('a closed notice does not come back', async () => {
    await openPage();
    fireEvent.click(screen.getByRole('button', { name: 'Close this notice' }));
    expect(line()).toBeNull();

    await openPage();
    expect(line()).toBeNull();
});

test('closing an older notice does not hide the newest one', async () => {
    localStorage.setItem('news-closed', '"older"');
    await openPage();

    expect(line()).not.toBeNull();
});

test('a notice closes even where the browser stores nothing', async () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
        throw new DOMException('denied');
    });
    await openPage();
    fireEvent.click(screen.getByRole('button', { name: 'Close this notice' }));

    expect(line()).toBeNull();
});

test('a feature is news for 30 days', async () => {
    vi.setSystemTime(new Date('2027-03-30T23:59:00Z'));
    await openPage();
    expect(line()).not.toBeNull();

    vi.setSystemTime(new Date('2027-03-31T00:00:00Z'));
    await openPage();
    expect(line()).toBeNull();
});
