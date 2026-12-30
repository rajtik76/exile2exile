import { act, render, screen, waitFor } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import PobImportPanel from '@/components/planner/PobImportPanel';

const CODE = 'https://pobb.in/abc';

function stubImport() {
    const fetched = vi.fn().mockResolvedValue({
        ok: true,
        status: 200,
        json: async () => ({ title: 'Lich', plan: {}, importId: 'abc' }),
    });
    vi.stubGlobal('fetch', fetched);

    return fetched;
}

afterEach(() => vi.unstubAllGlobals());

test('imports a code brought from the landing by itself, once', async () => {
    const fetched = stubImport();
    const onImported = vi.fn();
    render(
        <PobImportPanel
            initialCode={CODE}
            onImported={onImported}
            onClose={() => {}}
        />,
    );

    await waitFor(() => expect(onImported).toHaveBeenCalledOnce());
    expect(fetched).toHaveBeenCalledOnce();
    expect(onImported.mock.calls[0][4]).toBe('abc');
});

test('waits for the author when the import would replace an unsaved build', () => {
    const fetched = stubImport();
    render(
        <PobImportPanel
            initialCode={CODE}
            replacesDraft
            onImported={() => {}}
            onClose={() => {}}
        />,
    );

    expect(fetched).not.toHaveBeenCalled();
    screen.getByText(/Importing replaces it/);
    expect(screen.getByRole('textbox')).toHaveProperty('value', CODE);
});

test('an import still running when the panel closes changes nothing', async () => {
    let answer: (response: unknown) => void = () => {};
    const fetched = vi.fn<typeof fetch>(
        () =>
            new Promise((resolve) => {
                answer = resolve as typeof answer;
            }),
    );
    vi.stubGlobal('fetch', fetched);
    const onImported = vi.fn();
    const { unmount } = render(
        <PobImportPanel
            initialCode={CODE}
            onImported={onImported}
            onClose={() => {}}
        />,
    );

    unmount();
    await act(async () =>
        answer({
            ok: true,
            status: 200,
            json: async () => ({ title: 'Lich', plan: {} }),
        }),
    );

    expect(fetched.mock.calls[0][1]?.signal?.aborted).toBe(true);
    expect(onImported).not.toHaveBeenCalled();
});
