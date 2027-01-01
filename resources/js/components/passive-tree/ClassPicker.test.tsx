import type { ClassDef } from '@poe2-toolkit/tree-core';
import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { expect, test, vi } from 'vitest';
import ClassPicker from '@/components/passive-tree/ClassPicker';

vi.mock('@/lib/classCatalog', () => ({
    useClassCatalog: () => ({ classes: null, failed: false }),
    classPortraitUrl: () => null,
    centreArtUrl: (name: string) => name,
    findClass: (_: unknown, name: string) => ({ name, portrait: '' }),
    findAscendancy: (_: unknown, __: unknown, name: string | null) =>
        name && { name, portrait: '' },
}));

const CLASSES = [
    {
        id: 0,
        name: 'Witch',
        ascendancies: [
            { id: 'Lich', name: 'Lich' },
            { id: 'Blood Mage', name: 'Blood Mage' },
        ],
    },
    {
        id: 1,
        name: 'Ranger',
        ascendancies: [{ id: 'Deadeye', name: 'Deadeye' }],
    },
] as unknown as ClassDef[];

function show(props: Partial<ComponentProps<typeof ClassPicker>> = {}) {
    const onPick = vi.fn();
    render(
        <ClassPicker
            classes={CLASSES}
            classId={0}
            ascendancy="Lich"
            isLocked={false}
            points={0}
            onPick={onPick}
            {...props}
        />,
    );

    return onPick;
}

const button = (name: string) => screen.getByRole('button', { name });

test('is named by the ascendancy, else by the class', () => {
    show();
    button('Class: Lich');
    show({ ascendancy: null });
    button('Class: Witch');
});

test('another class only opens until an ascendancy of it, or none, is picked', () => {
    const onPick = show();
    fireEvent.click(button('Class: Lich'));
    fireEvent.click(button('Ranger'));
    expect(onPick).not.toHaveBeenCalled();
    expect(screen.queryByRole('button', { name: 'Blood Mage' })).toBeNull();

    fireEvent.click(button('No ascendancy'));
    expect(onPick).toHaveBeenCalledExactlyOnceWith(1, null);
    // Picked, so the panel is gone.
    expect(screen.queryByRole('button', { name: 'Ranger' })).toBeNull();
});

test('Escape and a press elsewhere close it with nothing picked', () => {
    const onPick = show();

    for (const close of [
        () => fireEvent.keyDown(document.body, { key: 'Escape' }),
        () => fireEvent.pointerDown(document.body),
        // The shade over the tree.
        () =>
            fireEvent.click(
                button('Class: Lich').parentElement!.firstElementChild!,
            ),
    ]) {
        fireEvent.click(button('Class: Lich'));
        button('Ranger');
        close();
        expect(screen.queryByRole('button', { name: 'Ranger' })).toBeNull();
    }

    expect(onPick).not.toHaveBeenCalled();
});

test('an imported build only shows its class', () => {
    show({ isLocked: true });
    screen.getByRole('img', { name: 'Witch, Lich' });
    expect(screen.queryByRole('button')).toBeNull();
});

test('a tree of an unknown class can be given one', () => {
    const onPick = show({ classId: null, ascendancy: null });
    fireEvent.click(button('Class: Choose a class'));
    fireEvent.click(button('Lich'));
    expect(onPick).toHaveBeenCalledExactlyOnceWith(0, 'Lich');
});

test('an untouched tree asks for the class by itself, with nothing to clear', () => {
    const onPick = show({ startsOpen: true, ascendancy: null });
    screen.getByRole('heading', { name: 'Choose your class' });
    expect(screen.queryByText(/Another class starts/)).toBeNull();

    fireEvent.click(button('Blood Mage'));
    expect(onPick).toHaveBeenCalledExactlyOnceWith(0, 'Blood Mage');
    expect(screen.queryByRole('heading', { name: 'Class' })).toBeNull();
});

test('a tree with points warns that another class clears them', () => {
    show({ points: 12 });
    fireEvent.click(button('Class: Lich'));
    screen.getByText(/your 12 points are cleared/);
});

test('the medallion shows the class opened and the ascendancy pointed at', () => {
    show();
    fireEvent.click(button('Class: Lich'));
    screen.getByRole('img', { name: 'Witch, Lich' });
    fireEvent.click(button('Ranger'));
    screen.getByRole('img', { name: 'Ranger' });

    fireEvent.pointerEnter(button('Deadeye'));
    screen.getByRole('img', { name: 'Ranger, Deadeye' });
    fireEvent.pointerLeave(button('Deadeye'));
    screen.getByRole('img', { name: 'Ranger' });

    // Nothing was picked.
    fireEvent.keyDown(document.body, { key: 'Escape' });
    screen.getByRole('img', { name: 'Witch, Lich' });
});
