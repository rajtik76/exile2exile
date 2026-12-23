import { render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import PlannerGems from '@/components/planner/PlannerGems';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';

const panelLayout = vi.fn();

vi.mock('@/lib/tooltipData', () => ({
    useSkillPanelLayout: () => panelLayout(),
    useKalguuranLimits: () => null,
    useGrantedSkillSockets: () => null,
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
    panelLayout.mockReturnValue({ data: null, missed: false });
    const { container } = gems();

    expect(container.querySelector('[aria-busy]')).toBeTruthy();
    expect(screen.queryByRole('status')).toBeNull();
});

test('names the gems while the window cannot load, its data older than it', () => {
    panelLayout.mockReturnValue({ data: null, missed: true });
    const { container } = gems();

    expect(screen.getByRole('status').textContent).toContain('not available');
    expect(screen.getByText('Arc')).toBeTruthy();
    expect(container.querySelector('[aria-busy]')).toBeNull();
});
