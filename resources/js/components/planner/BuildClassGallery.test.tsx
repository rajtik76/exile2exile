import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import BuildClassGallery from '@/components/planner/BuildClassGallery';

vi.mock('@/lib/classCatalog', async (original) => ({
    ...(await original<object>()),
    useClassCatalog: () => ({
        failed: false,
        retry: () => {},
        classes: [
            {
                id: 1,
                name: 'Witch',
                portrait: 'portrait-witch',
                ascendancies: [
                    { id: 'Lich', name: 'Lich', internalId: 'Witch3' },
                ],
            },
            {
                id: 2,
                name: 'Ranger',
                portrait: 'portrait-ranger',
                ascendancies: [
                    { id: 'Deadeye', name: 'Deadeye', internalId: 'Ranger1' },
                ],
            },
        ],
    }),
}));

beforeEach(() => {
    vi.stubGlobal('matchMedia', () => ({ matches: false }));
});

/** Its name, without the one of the portrait beside it. */
const option = (name: string): HTMLElement =>
    screen.getByText(name, { selector: 'button span' });

test('opens on the first class and picks nothing by itself', () => {
    const onPick = vi.fn();
    render(<BuildClassGallery onPick={onPick} />);

    screen.getByRole('heading', { name: 'Witch' });
    option('Lich');

    fireEvent.click(option('Ranger'));
    screen.getByRole('heading', { name: 'Ranger' });
    expect(screen.queryByText('Lich')).toBeNull();
    expect(onPick).not.toHaveBeenCalled();
});

test('picks the open class with an ascendancy or without', () => {
    const onPick = vi.fn();
    render(<BuildClassGallery onPick={onPick} />);
    fireEvent.click(option('Ranger'));

    fireEvent.click(option('Deadeye'));
    expect(onPick).toHaveBeenLastCalledWith({
        className: 'Ranger',
        ascendId: 'Deadeye',
    });

    fireEvent.click(option('No ascendancy'));
    expect(onPick).toHaveBeenLastCalledWith({
        className: 'Ranger',
        ascendId: null,
    });
});

test('offers the import only where a build can start from one', () => {
    const { rerender } = render(<BuildClassGallery onPick={() => {}} />);
    expect(screen.queryByText('Import from Path of Building')).toBeNull();

    const onImport = vi.fn();
    rerender(<BuildClassGallery onPick={() => {}} onImport={onImport} />);
    fireEvent.click(screen.getByText('Import from Path of Building'));
    expect(onImport).toHaveBeenCalledOnce();
});
