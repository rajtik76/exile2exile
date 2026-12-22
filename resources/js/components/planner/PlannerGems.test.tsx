import { render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import PlannerGems from '@/components/planner/PlannerGems';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';

const panelLayout = vi.fn();

vi.mock('@/lib/tooltipData', () => ({
    useSkillPanelLayout: () => panelLayout(),
    useKalguuranLimits: () => null,
    useTooltipData: () => null,
    tooltipArtUrl: (reference: string) => reference,
}));

const gems = () =>
    render(
        <ReferencesProvider map={{}}>
            <PlannerGems
                editable
                groups={[{ id: 'g1', gems: [{ type: 'gem', id: 'Arc' }] }]}
            />
        </ReferencesProvider>,
    );

beforeEach(() => panelLayout.mockReset());

// The window itself is drawn in tests/Browser/SkillsWindowTest.php, on the game's data.
test('waits for the window', () => {
    panelLayout.mockReturnValue({ data: null, failed: false });
    const { container } = gems();

    expect(container.querySelector('[aria-busy]')).toBeTruthy();
    expect(screen.queryByRole('alert')).toBeNull();
});

test('a window that cannot load says so instead of loading for ever', () => {
    panelLayout.mockReturnValue({ data: null, failed: true });
    const { container } = gems();

    expect(screen.getByRole('alert').textContent).toContain('could not load');
    expect(container.querySelector('[aria-busy]')).toBeNull();
});
