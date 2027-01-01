import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import {
    NewTreeActions,
    SavedTreeActions,
} from '@/components/passive-tree/TreeActions';
import type { PlannerState } from '@/lib/usePlannerState';

const page = vi.hoisted(() => ({
    props: { errors: {} as Record<string, string> },
    flash: {} as Record<string, unknown>,
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    usePage: () => page,
}));

const planner = (state: Partial<PlannerState> = {}) =>
    ({
        canSave: true,
        dirty: true,
        code: '',
        allocation: null,
        buildError: null,
        save: vi.fn(),
        ...state,
    }) as unknown as PlannerState;

const button = (name: string) =>
    screen.getByRole<HTMLButtonElement>('button', { name });
const pick = (name: string) => {
    fireEvent.keyDown(button('More for this tree'), { key: 'Enter' });
    fireEvent.click(screen.getByRole('menuitem', { name }));
};

beforeEach(() => {
    page.props.errors = {};
    page.flash = {};
});

test('the import form closes only once the build is loaded', () => {
    const loadBuild = vi.fn();
    render(
        <NewTreeActions
            planner={planner({ code: 'https://pobb.in/abc', loadBuild })}
        />,
    );

    fireEvent.click(button('Import from Path of Building'));
    fireEvent.click(button('Import build'));
    screen.getByRole('dialog');

    loadBuild.mock.calls[0][0]();

    return vi.waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
});

test('closing the import form drops the import still running', () => {
    const cancelLoad = vi.fn();
    render(<NewTreeActions planner={planner({ cancelLoad })} />);

    fireEvent.click(button('Import from Path of Building'));
    fireEvent.click(button('Cancel'));
    expect(cancelLoad).toHaveBeenCalledOnce();
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('a saved tree without changes has nothing to save', () => {
    render(
        <SavedTreeActions
            planner={planner({ dirty: false })}
            slug="abc"
            token="s3cr3t"
        />,
    );
    expect(button('Save changes').disabled).toBe(true);
});

test('the links open by themselves after the first save alone, then from the menu', () => {
    page.flash = { firstSave: true };
    const { unmount } = render(
        <SavedTreeActions planner={planner()} slug="abc" token="s3cr3t" />,
    );
    screen.getByRole('dialog', { name: 'Your tree is saved' });
    expect(screen.queryByRole('button', { name: 'Delete tree' })).toBeNull();
    unmount();

    page.flash = {};
    render(<SavedTreeActions planner={planner()} slug="abc" token="s3cr3t" />);
    expect(screen.queryByRole('dialog')).toBeNull();
    pick('Manage tree');
    fireEvent.click(button('Show'));
    screen.getByText('s3cr3t');
});

test('the export of a saved tree keeps its place while there is nothing to export', () => {
    const state = { snapshot: null } as unknown as PlannerState;
    render(
        <SavedTreeActions planner={planner(state)} slug="abc" token="s3cr3t" />,
    );
    pick('PoB code');
    expect(screen.queryByRole('dialog')).toBeNull();
    expect(
        screen
            .getByRole('menuitem', { name: 'PoB code' })
            .getAttribute('aria-disabled'),
    ).toBe('true');
});

test('deleting asks for a confirmation, again after a refused one', () => {
    const { unmount } = render(
        <SavedTreeActions planner={planner()} slug="abc" token="s3cr3t" />,
    );
    pick('Manage tree');
    fireEvent.click(button('Delete tree'));
    expect(button('Delete for good').disabled).toBe(true);
    unmount();

    page.props.errors = { token: 'Wrong token.' };
    render(<SavedTreeActions planner={planner()} slug="abc" token="s3cr3t" />);
    screen.getByRole('dialog', { name: 'Manage tree' });
    screen.getByText('Wrong token.');
});

test('a tree with something in it is exported, an empty one has no export', async () => {
    const fetched = vi.fn().mockResolvedValue({
        ok: true,
        status: 200,
        json: async () => ({ code: 'eNrt', leftOut: [] }),
    });
    vi.stubGlobal('fetch', fetched);
    const { unmount } = render(<NewTreeActions planner={planner()} />);
    pick('PoB code');
    expect(
        screen
            .getByRole('menuitem', { name: 'PoB code' })
            .getAttribute('aria-disabled'),
    ).toBe('true');
    unmount();

    const snapshot = { className: 'Witch', allocated: [4] };
    render(
        <NewTreeActions
            planner={planner({ snapshot } as unknown as PlannerState)}
        />,
    );
    pick('PoB code');
    await screen.findByDisplayValue('eNrt');
    expect(fetched.mock.calls[0][0]).toBe('/tree/export');
    expect(fetched.mock.calls[0][1].body).toBe(JSON.stringify(snapshot));
    vi.unstubAllGlobals();
});

test('the size of the tooltips is picked in the menu, which stays open for another try', () => {
    window.localStorage.clear();
    render(<NewTreeActions planner={planner()} />);
    fireEvent.keyDown(button('More for this tree'), { key: 'Enter' });

    fireEvent.click(screen.getByRole('menuitemradio', { name: '175%' }));
    expect(
        screen
            .getByRole('menuitemradio', { name: '175%' })
            .getAttribute('aria-checked'),
    ).toBe('true');
    expect(
        document.documentElement.style.getPropertyValue('--tooltip-size'),
    ).toBe('1.75');
});
