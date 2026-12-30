import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import UndrawnItems from '@/components/planner/UndrawnItems';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

const item = (id: string, name = ''): ItemPlan =>
    ({ base: { type: 'base', id }, name }) as ItemPlan;

test('names what the doll does not draw, and lets an author take it off', () => {
    const onRemove = vi.fn();

    render(
        <UndrawnItems
            slots={{ helmet: item('Hood'), arm2: item('Caster Arm') }}
            bodyRunes={[null, null, { type: 'rune', id: 'Body Rune' }]}
            map={{} as ReferenceMap}
            onRemove={onRemove}
        />,
    );

    expect(screen.queryByText('Hood')).toBeNull();
    expect(screen.getByText('Body: Body Rune')).toBeTruthy();
    fireEvent.click(
        screen.getByRole('button', {
            name: 'Remove Caster Arm from Transcendent arm 2',
        }),
    );
    expect(onRemove).toHaveBeenCalledWith('arm2');
});

test('shows nothing for a character without any', () => {
    const { container } = render(
        <UndrawnItems
            slots={{ helmet: item('Hood') }}
            map={{} as ReferenceMap}
        />,
    );

    expect(container.innerHTML).toBe('');
});
