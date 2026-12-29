import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import PobExportDialog from '@/components/PobExportDialog';

const writeText = vi.fn(() => Promise.resolve());

function answer(status: number, body: unknown) {
    const fetched = vi.fn().mockResolvedValue({
        ok: status === 200,
        status,
        json: async () => body,
    });
    vi.stubGlobal('fetch', fetched);

    return fetched;
}

const button = (name: string) =>
    screen.getByRole<HTMLButtonElement>('button', { name });

beforeEach(() => {
    writeText.mockClear();
    Object.assign(navigator, { clipboard: { writeText } });
});

afterEach(() => vi.unstubAllGlobals());

test('shows the code of a saved build, what is not in it, and copies the code', async () => {
    const fetched = answer(200, {
        code: 'eNrt',
        leftOut: ['Helmet: an item without a base'],
    });
    render(
        <PobExportDialog
            noun="build"
            source={{ url: '/build-planner/abc/pob' }}
            hasPhases
            onClose={() => {}}
        />,
    );
    expect(button('Copy code').disabled).toBe(true);

    await waitFor(() =>
        expect(screen.getByRole('textbox')).toHaveProperty('value', 'eNrt'),
    );
    screen.getByText('Helmet: an item without a base');
    screen.getByText(/Every phase comes in as a loadout/);
    fireEvent.click(button('Copy code'));
    expect(writeText).toHaveBeenCalledWith('eNrt');
    await waitFor(() => button('Copied'));
    expect(fetched.mock.calls[0]).toMatchObject([
        '/build-planner/abc/pob',
        { method: 'GET' },
    ]);
});

test('sends what the editor holds and says why it was refused', async () => {
    const fetched = answer(422, {
        errors: { build: ['Pick a class before exporting the build.'] },
    });
    render(
        <PobExportDialog
            noun="tree"
            source={{ url: '/tree/export', body: { allocated: [4] } }}
            onClose={() => {}}
        />,
    );

    await waitFor(() =>
        expect(screen.getByRole('alert').textContent).toBe(
            'Pick a class before exporting the build.',
        ),
    );
    expect(button('Copy code').disabled).toBe(true);
    expect(fetched.mock.calls[0][1]).toMatchObject({
        method: 'POST',
        body: '{"allocated":[4]}',
    });
});

test('says so when the server cannot be reached', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('x')));
    render(
        <PobExportDialog
            noun="tree"
            source={{ url: '/t/abc/pob' }}
            onClose={() => {}}
        />,
    );

    await waitFor(() =>
        expect(screen.getByRole('alert').textContent).toMatch(/reached/),
    );
});
