import { fireEvent, render, waitFor } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import ReferencePicker from '@/components/planner/ReferencePicker';

afterEach(() => vi.unstubAllGlobals());

/** Stub fetch, recording every requested URL; every call resolves to an empty result. */
function captureFetch(): string[] {
    const urls: string[] = [];

    vi.stubGlobal(
        'fetch',
        vi.fn((url: string | URL) => {
            urls.push(String(url));

            return Promise.resolve({
                ok: true,
                json: () => Promise.resolve({ results: [] }),
            } as Response);
        }),
    );

    return urls;
}

test('a locked picker searches its lockType even after the lock changes', async () => {
    const urls = captureFetch();
    const props = { onPick: () => {}, onClose: () => {}, placeholder: 'find' };

    const { rerender, getByPlaceholderText } = render(
        <ReferencePicker lockType="base" {...props} />,
    );

    // The slot toggled base -> unique. The picker stays mounted, so its internal filter
    // state is stale - the lock must still win, or an equipment slot leaks gems (a typeless
    // request returns gems + runes + uniques).
    rerender(<ReferencePicker lockType="unique" {...props} />);

    fireEvent.change(getByPlaceholderText('find'), {
        target: { value: 'life' },
    });

    await waitFor(() =>
        expect(urls.some((url) => url.includes('type=unique'))).toBe(true),
    );

    // Never the stale base type, and never a typeless request (which would return gems).
    expect(urls.every((url) => url.includes('type='))).toBe(true);
    expect(urls.some((url) => url.includes('type=base'))).toBe(false);
});

test('an unlocked picker defaults to a typeless (all) search', async () => {
    const urls = captureFetch();

    const { getByPlaceholderText } = render(
        <ReferencePicker
            onPick={() => {}}
            onClose={() => {}}
            placeholder="find"
        />,
    );

    fireEvent.change(getByPlaceholderText('find'), {
        target: { value: 'ice' },
    });

    await waitFor(() => expect(urls.length).toBeGreaterThan(0));

    // No lock, no filter chosen → "all", so no type param (server searches gems/runes/uniques).
    expect(urls.every((url) => !url.includes('type='))).toBe(true);
});

test('a refused result comes last, says why and cannot be picked', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve({
                ok: true,
                json: () =>
                    Promise.resolve({
                        results: [
                            { type: 'gem', id: 'Taken', name: 'Taken' },
                            { type: 'gem', id: 'Free', name: 'Free' },
                        ],
                    }),
            } as Response),
        ),
    );
    const onPick = vi.fn();

    const { getByPlaceholderText, findByText, getAllByRole } = render(
        <ReferencePicker
            lockType="gem"
            placeholder="find"
            onPick={onPick}
            onClose={() => {}}
            refusal={({ id }) => (id === 'Taken' ? 'No room for it' : null)}
        />,
    );

    fireEvent.change(getByPlaceholderText('find'), { target: { value: 'a' } });
    fireEvent.click(await findByText('No room for it'));
    expect(getAllByRole('listitem').map((row) => row.textContent)).toEqual([
        'Free',
        'TakenNo room for it',
    ]);
    expect(onPick).not.toHaveBeenCalled();

    fireEvent.click(await findByText('Free'));
    expect(onPick).toHaveBeenCalledWith(
        expect.objectContaining({ id: 'Free' }),
    );
});

test('a search shorter than it takes asks for more letters, not the server', async () => {
    const urls = captureFetch();
    const { getByPlaceholderText, findByText } = render(
        <ReferencePicker
            lockType="gem"
            minQuery={2}
            placeholder="find"
            onPick={() => {}}
            onClose={() => {}}
        />,
    );

    fireEvent.change(getByPlaceholderText('find'), { target: { value: 'a' } });
    await findByText('Type at least 2 letters.');
    expect(urls).toEqual([]);

    fireEvent.change(getByPlaceholderText('find'), { target: { value: 'ar' } });
    await waitFor(() => expect(urls).toHaveLength(1));
});
