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
    fireEvent.change(screen.getByLabelText('Move to'), {
        target: { value: '0' },
    });
    // An arrow key on the select changes it too: only the button moves the gem.
    expect(move).not.toHaveBeenCalled();
    fireEvent.click(screen.getByText('Move'));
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
    expect(sheet.textContent).toContain('Remove skill');

    fireEvent.click(screen.getByText('Chills enemies'));
    expect(onClose).not.toHaveBeenCalled();

    fireEvent.click(sheet.parentElement!);
    expect(onClose).toHaveBeenCalledOnce();
});

test('a gem the ascendancy gives can be moved, not changed or removed', () => {
    render(
        <SelectedGem
            name="Life Remnants"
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
    expect(screen.queryByText('Remove skill')).toBeNull();
});
