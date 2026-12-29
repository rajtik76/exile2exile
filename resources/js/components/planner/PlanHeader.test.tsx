import { fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { expect, test, vi } from 'vitest';
import PlanHeader, {
    PlanName,
    PlanNameField,
} from '@/components/planner/PlanHeader';

const LONG = '## Playstyle\n\n- first\n- second';

function show(props: Partial<ComponentProps<typeof PlanHeader>> = {}) {
    return render(
        <PlanHeader
            eyebrow="Build guide"
            className="Witch"
            ascendancyName="Lich"
            name={<PlanName>Minions</PlanName>}
            description="Stay behind them."
            {...props}
        />,
    );
}

test('a description stands under the name, whatever it holds', () => {
    show({ description: LONG });
    screen.getByText('second');
    expect(screen.queryByText('Edit description')).toBeNull();
});

test('the editor offers to add a description, or to edit the one there is', () => {
    const { rerender } = show({
        description: '',
        onDescriptionChange: () => {},
    });
    screen.getByRole('button', { name: 'Add a description' });

    rerender(
        <PlanHeader
            eyebrow="Build planner"
            className="Witch"
            ascendancyName={null}
            name={null}
            description={LONG}
            onDescriptionChange={() => {}}
        />,
    );
    screen.getByRole('button', { name: 'Edit description' });
    expect(screen.getAllByText('second')).toHaveLength(1);
});

test('a name stays one line of text', () => {
    const onChange = vi.fn();
    render(<PlanNameField value="Lich" onChange={onChange} />);

    fireEvent.change(screen.getByLabelText('Build name'), {
        target: { value: 'Lich\n  starter' },
    });
    expect(onChange).toHaveBeenCalledWith('Lich starter');
});
