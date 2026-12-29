import { render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import PlannerGems, { withOrigin } from '@/components/planner/PlannerGems';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';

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

test('a gem that cannot be drawn is named, and the others stay', () => {
    panelLayout.mockReturnValue({ data: null, missed: true });
    vi.stubGlobal(
        'fetch',
        vi.fn(() => Promise.resolve(new Response())),
    );
    vi.spyOn(console, 'error').mockImplementation(() => {});

    const broken = {
        type: 'gem',
        id: 'Broken',
        name: 'Broken Gem',
        gem: { ascendancies: 'none' },
    } as unknown as PlanReference;

    render(
        <ReferencesProvider map={{ [refKey('gem', 'Broken')]: broken }}>
            <PlannerGems
                editable={false}
                groups={[
                    { id: 'g1', gems: [{ type: 'gem', id: 'Arc' }] },
                    { id: 'g2', gems: [{ type: 'gem', id: 'Broken' }] },
                ]}
            />
        </ReferencesProvider>,
    );

    expect(screen.getByText('Arc')).toBeTruthy();
    expect(screen.getByText(/Broken Gem could not be drawn/)).toBeTruthy();
    expect(fetch).toHaveBeenCalledTimes(1);

    vi.restoreAllMocks();
    vi.unstubAllGlobals();
});

test.each([true, false])(
    'the level beside what gives the skill stays marked as changed: %s',
    (changed) => {
        const at = { x: 10, y: 40 };
        const { level } = withOrigin(
            {
                name: { text: 'Elemental Storm', at, align: 'left' },
                level: {
                    label: { text: 'Level:', at, align: 'left' },
                    value: { text: '30', at, align: 'middle' },
                    changed,
                },
            },
            'Stormweaver',
        );

        expect(level?.changed).toBe(changed);
        expect(level?.value.text).toBe('30');
        expect(level?.label.text).toMatch(/^Level\s+from Stormweaver$/);
    },
);
