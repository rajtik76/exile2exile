import { render, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import SaveProblems from '@/components/planner/SaveProblems';

test('a refused item is announced with its reason', () => {
    render(
        <SaveProblems
            errors={{ 'sections.single.items.slots.helmet': 'Wrong value.' }}
            tabs={[]}
        />,
    );

    expect(screen.getByRole('alert').textContent).toContain(
        'Helmet: Wrong value.',
    );
});

test('nothing shows while there is nothing to add to the field errors', () => {
    render(<SaveProblems errors={{ title: 'Name it.' }} tabs={[]} />);

    expect(screen.queryByRole('alert')).toBeNull();
});
