import type { ClassDef } from '@poe2-toolkit/tree-core';
import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { expect, test, vi } from 'vitest';
import ClassNotch from '@/components/passive-tree/ClassNotch';

vi.mock('@/lib/classCatalog', () => ({
    useClassCatalog: () => ({ classes: null, failed: false }),
    classPortraitUrl: () => null,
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

function show(props: Partial<ComponentProps<typeof ClassNotch>> = {}) {
    const onPick = vi.fn();
    render(
        <ClassNotch
            classes={CLASSES}
            classId={0}
            ascendancy="Lich"
            isLocked={false}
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
    screen.getByText('Lich');
    expect(screen.queryByRole('button')).toBeNull();
});

test('a tree of an unknown class can be given one', () => {
    const onPick = show({ classId: null, ascendancy: null });
    fireEvent.click(button('Class: Choose a class'));
    fireEvent.click(button('Lich'));
    expect(onPick).toHaveBeenCalledExactlyOnceWith(0, 'Lich');
});
