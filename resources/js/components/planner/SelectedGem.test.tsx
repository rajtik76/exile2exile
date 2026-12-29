import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import SelectedGem from '@/components/planner/SelectedGem';

function selected(details?: React.ReactNode, held = false) {
    const onClose = vi.fn();
    const move = vi.fn();

    render(
        <>
            <p>outside</p>
            <SelectedGem
                name="Heart of Ice"
                kind="Skill gem"
                details={details}
                destinations={[{ label: '2. Arc (swap)', move }]}
                removeLabel="Remove skill"
                held={held}
                onChange={() => {}}
                onRemove={() => {}}
                onClose={onClose}
            />
        </>,
    );

    return { onClose, move };
}

test('the bar closes by a click elsewhere and by Escape, not by its own controls', () => {
    const { onClose, move } = selected();

    fireEvent.click(screen.getByText('Change'));
    fireEvent.keyDown(screen.getByLabelText('Move to'), { key: 'Enter' });
    fireEvent.click(screen.getByRole('menuitem', { name: '2. Arc (swap)' }));
    expect(move).toHaveBeenCalledOnce();
    expect(onClose).not.toHaveBeenCalled();

    fireEvent.click(screen.getByText('outside'));
    fireEvent.keyDown(document, { key: 'Escape' });
    expect(onClose).toHaveBeenCalledTimes(2);
});

test('the bar stays while the picker it opened is in front', () => {
    const { onClose } = selected(undefined, true);

    fireEvent.click(screen.getByText('outside'));
    expect(onClose).not.toHaveBeenCalled();
});

test('the sheet shows the description with the actions, and closes by a tap beside it', () => {
    const { onClose } = selected(<p>Chills enemies</p>);
    const sheet = screen.getByRole('dialog');

    expect(sheet.textContent).toContain('Chills enemies');
    screen.getByRole('button', { name: 'Remove skill' });

    fireEvent.click(screen.getByText('Chills enemies'));
    expect(onClose).not.toHaveBeenCalled();

    fireEvent.click(sheet.parentElement!);
    expect(onClose).toHaveBeenCalledOnce();
});

test('a gem the ascendancy gives can be moved, not changed or removed', () => {
    render(
        <SelectedGem
            name="Life Remnants"
            kind="Skill gem"
            destinations={[]}
            removeLabel="Remove skill"
            fixedBy="Blood Mage"
            onChange={() => {}}
            onRemove={() => {}}
            onClose={() => {}}
        />,
    );

    expect(screen.getByText("From Blood Mage, can't be removed")).toBeTruthy();
    expect(screen.getByLabelText('Move to')).toBeTruthy();
    expect(screen.queryByText('Change')).toBeNull();
    expect(screen.queryByText('Remove')).toBeNull();
});
