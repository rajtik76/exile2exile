import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { expect, test, vi } from 'vitest';
import PhaseTabs from '@/components/planner/PhaseTabs';

/** The switcher with its panel open. */
function show(props: Partial<ComponentProps<typeof PhaseTabs>> = {}) {
    render(
        <PhaseTabs
            mode="phases"
            tabs={[
                { id: 'act-1', label: 'Act I', kind: 'base' },
                { id: 'c-1', label: 'Mapping', kind: 'custom' },
            ]}
            activeTabId="c-1"
            onSelectTab={() => {}}
            {...props}
        />,
    );

    fireEvent.click(screen.getByRole('button', { expanded: false }));
}

/** Open the tools and pick one. */
function pick(item: string): void {
    if (screen.queryByRole('menu') === null) {
        fireEvent.keyDown(screen.getByLabelText('Phase tools'), {
            key: 'Enter',
        });
    }

    fireEvent.click(screen.getByRole('menuitem', { name: item }));
}

const isOpen = (): boolean =>
    screen.queryByRole('button', { name: 'Act I' }) !== null;

test('picks a phase and closes', () => {
    const onSelectTab = vi.fn();
    show({ onSelectTab });

    expect(
        screen
            .getByRole('button', { name: 'Mapping' })
            .getAttribute('aria-current'),
    ).toBe('true');

    fireEvent.click(screen.getByRole('button', { name: 'Act I' }));
    expect(onSelectTab).toHaveBeenCalledWith('act-1');
    expect(isOpen()).toBe(false);
});

test('closes on Escape and on a press elsewhere', () => {
    show();
    fireEvent.keyDown(document.body, { key: 'Escape' });
    expect(isOpen()).toBe(false);

    fireEvent.click(screen.getByRole('button', { name: 'Phase: Mapping' }));
    expect(isOpen()).toBe(true);
    fireEvent.pointerDown(document.body);
    expect(isOpen()).toBe(false);
});

test('names a new phase, suggesting the next act', () => {
    const onAddTab = vi.fn();
    show({ editable: true, onAddTab });

    fireEvent.click(screen.getByRole('button', { name: 'Add new phase' }));

    const input = screen.getByLabelText('Phase name');
    expect(input).toHaveProperty('value', 'Act II');

    fireEvent.change(input, { target: { value: ' Bossing ' } });
    fireEvent.keyDown(input, { key: 'Enter' });

    expect(onAddTab).toHaveBeenCalledWith('Bossing');
});

test('a cancelled naming adds nothing and goes back to the phases', () => {
    const onAddTab = vi.fn();
    show({ editable: true, onAddTab });

    pick('Add new phase');
    fireEvent.keyDown(screen.getByLabelText('Phase name'), { key: 'Escape' });

    expect(onAddTab).not.toHaveBeenCalled();
    expect(isOpen()).toBe(true);
});

test('moves, removes and renames the open phase from the tools', () => {
    const onMoveTab = vi.fn();
    const onRenameTab = vi.fn();
    const onRemoveTab = vi.fn();
    show({ editable: true, onMoveTab, onRenameTab, onRemoveTab });

    pick('Move up');
    expect(onMoveTab).toHaveBeenCalledWith('c-1', 'left');
    // The last of the phases; the menu has stayed open.
    expect(
        screen
            .getByRole('menuitem', { name: 'Move down' })
            .getAttribute('aria-disabled'),
    ).toBe('true');

    pick('Delete');
    expect(onRemoveTab).toHaveBeenCalledWith('c-1');

    pick('Rename');
    fireEvent.change(screen.getByLabelText('Phase name'), {
        target: { value: 'Maps' },
    });
    fireEvent.click(screen.getByRole('button', { name: 'Save' }));
    expect(onRenameTab).toHaveBeenCalledWith('c-1', 'Maps');
});

test('a build without phases can take them up again', () => {
    const onSetMode = vi.fn();
    show({ editable: true, mode: 'single', onSetMode });

    fireEvent.click(screen.getByRole('button', { name: 'Use phases' }));
    expect(onSetMode).toHaveBeenCalledWith('phases');
});

test('a finished build has nothing to edit', () => {
    show();

    expect(screen.queryByRole('button', { name: 'Add new phase' })).toBeNull();
    expect(screen.queryByLabelText('Phase tools')).toBeNull();
});
