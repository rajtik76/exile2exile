import { render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { LegalPage } from '@/components/legal-page';

vi.mock('@inertiajs/react', () => ({ Head: () => null }));

test('a page shows the day its text last changed', () => {
    render(
        <LegalPage title="Privacy Policy" updated="2027-03-04">
            body
        </LegalPage>,
    );

    screen.getByText('Last updated March 4, 2027');
});

test('an undated page shows no update line', () => {
    render(<LegalPage title="PoE2 patch webhook">body</LegalPage>);

    expect(screen.queryByText(/Last updated/)).toBeNull();
});
