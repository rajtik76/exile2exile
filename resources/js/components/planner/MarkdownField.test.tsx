import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import MarkdownField from '@/components/planner/MarkdownField';

const button = (name: string) => screen.queryByRole('button', { name });

test('reads as text until it is edited, and again once done', () => {
    const onChange = vi.fn();
    render(
        <MarkdownField name="note" value="Cap **fire**." onChange={onChange} />,
    );

    screen.getByText('fire');
    expect(screen.queryByRole('textbox')).toBeNull();
    expect(button('Reference')).toBeNull();

    fireEvent.click(button('Edit note')!);
    fireEvent.change(screen.getByRole('textbox'), { target: { value: 'New' } });
    expect(onChange).toHaveBeenCalledWith('New');
    expect(button('Reference')).not.toBeNull();

    fireEvent.click(button('Done')!);
    expect(screen.queryByRole('textbox')).toBeNull();
});

test('an empty one offers to be added', () => {
    render(<MarkdownField name="note" value="" onChange={() => {}} />);

    fireEvent.click(button('Add a note')!);
    expect(document.activeElement).toBe(screen.getByRole('textbox'));
});

test('a refused one opens by itself and says why', () => {
    const field = (error?: string) => (
        <MarkdownField
            name="description"
            value=""
            onChange={() => {}}
            error={error}
        />
    );
    const { rerender } = render(field());
    expect(screen.queryByRole('textbox')).toBeNull();

    rerender(field('A description is required.'));
    screen.getByRole('textbox');
    screen.getByText('A description is required.');

    // Closed with nothing written, it still says so when the save is refused again.
    fireEvent.click(button('Done')!);
    screen.getByText('A description is required.');
});
