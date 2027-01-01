import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import DraftChoice from '@/components/planner/DraftChoice';

test('only an answer closes it, never Escape or a click beside it', () => {
    const decision = { openDraft: vi.fn(), openSaved: vi.fn() };

    render(<DraftChoice noun="tree" decision={decision} />);

    const dialog = screen.getByRole('alertdialog', {
        name: 'Which version do you want to open?',
    });

    fireEvent.keyDown(document, { key: 'Escape' });
    fireEvent.click(dialog.parentElement!.parentElement!);

    expect(decision.openDraft).not.toHaveBeenCalled();
    expect(decision.openSaved).not.toHaveBeenCalled();

    fireEvent.click(
        screen.getByRole('button', { name: 'Open the saved tree' }),
    );
    fireEvent.click(screen.getByRole('button', { name: 'Open my changes' }));

    expect(decision.openSaved).toHaveBeenCalledOnce();
    expect(decision.openDraft).toHaveBeenCalledOnce();
});

test('an unsaved build found after a delete is opened or dropped for a new one', () => {
    const decision = {
        openDraft: vi.fn(),
        openSaved: vi.fn(),
        isUnsaved: true,
    };
    render(<DraftChoice noun="build" decision={decision} />);

    screen.getByRole('alertdialog', { name: 'You have an unsaved build' });
    fireEvent.click(screen.getByRole('button', { name: 'Open unsaved build' }));
    expect(decision.openDraft).toHaveBeenCalledOnce();
    fireEvent.click(screen.getByRole('button', { name: 'Start a new build' }));
    expect(decision.openSaved).toHaveBeenCalledOnce();
});
