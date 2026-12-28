import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { PageBoundary, PartBoundary } from '@/components/ErrorBoundary';
import { reportError, ReportedPageContext } from '@/lib/errorReport';
import type { ReportedPage } from '@/lib/errorReport';

vi.mock('@/lib/errorReport', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    reportError: vi.fn(),
}));

const PAGE: ReportedPage = {
    component: 'planner/show',
    path: '/build-planner/abc',
    patch: '1.0.1.2',
};

beforeEach(() => {
    vi.mocked(reportError).mockClear();
    // React logs every caught error.
    vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => vi.restoreAllMocks());

function Tree({ error }: { error: Error | null }) {
    if (error) {
        throw error;
    }

    return <p>The tree</p>;
}

test('a part that fails leaves the rest of the page and says so', () => {
    const error = new Error('no node');

    render(
        <ReportedPageContext value={PAGE}>
            <p>The gems</p>
            <PartBoundary part="passive tree">
                <Tree error={error} />
            </PartBoundary>
        </ReportedPageContext>,
    );

    expect(screen.getByText('The gems')).toBeTruthy();
    expect(screen.getByRole('alert').textContent).toContain(
        'The passive tree could not be drawn',
    );
    expect(reportError).toHaveBeenCalledExactlyOnceWith(
        PAGE,
        'passive tree',
        error,
        expect.stringContaining('Tree'),
    );
});

test('a retry draws the part again', () => {
    const part = (error: Error | null) => (
        <PartBoundary part="passive tree">
            <Tree error={error} />
        </PartBoundary>
    );
    const { rerender } = render(part(new Error('no node')));

    rerender(part(null));
    expect(screen.queryByText('The tree')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Try again' }));
    expect(screen.getByText('The tree')).toBeTruthy();
});

test('a part is drawn again once what it is drawn from changes', () => {
    const part = (error: Error | null, resetKey: string) => (
        <PartBoundary part="passive tree" resetKey={resetKey}>
            <Tree error={error} />
        </PartBoundary>
    );
    const { rerender } = render(part(new Error('no node'), 'one'));

    rerender(part(null, 'two'));

    expect(screen.getByText('The tree')).toBeTruthy();
});

test('a page that fails offers a reload and a way out', () => {
    render(
        <PageBoundary>
            <Tree error={new Error('no node')} />
        </PageBoundary>,
    );

    expect(screen.getByRole('alert')).toBeTruthy();
    expect(
        screen.getByRole('button', { name: 'Reload the page' }),
    ).toBeTruthy();
    expect(
        screen
            .getByRole('link', { name: 'Back to the start' })
            .getAttribute('href'),
    ).toBe('/');
});
