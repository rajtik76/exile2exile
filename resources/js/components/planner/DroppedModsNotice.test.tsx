import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import DroppedModsNotice from '@/components/planner/DroppedModsNotice';

test('lists dropped mods grouped by item label, line by line', () => {
    render(
        <DroppedModsNotice
            report={{
                dropped: [
                    {
                        phase: null,
                        slots: {
                            gloves: ['135% increased Armour and Evasion'],
                            helmet: [
                                '+34% to Cold Resistance',
                                '+12 to Dexterity',
                            ],
                        },
                    },
                ],
                leftOut: [],
            }}
            onDismiss={() => {}}
        />,
    );

    // Slot keys render as their paper-doll labels, each line shown verbatim.
    expect(screen.getByText('Gloves')).toBeTruthy();
    expect(screen.getByText('Helmet')).toBeTruthy();
    expect(screen.getByText('135% increased Armour and Evasion')).toBeTruthy();
    expect(screen.getByText('+34% to Cold Resistance')).toBeTruthy();
    // The count spans every item's lines.
    expect(screen.getByText(/3 things couldn't be imported/)).toBeTruthy();
});

test('tells phases apart and names the loadouts left out', () => {
    render(
        <DroppedModsNotice
            report={{
                dropped: [
                    {
                        phase: 'Act 1',
                        slots: { gloves: ['First'], belt: ['Same'] },
                    },
                    {
                        phase: 'Mapping',
                        slots: { gloves: ['Second'], belt: ['Same'] },
                    },
                ],
                leftOut: ['Tree "Old": no item set and skill set belong to it'],
            }}
            onDismiss={() => {}}
        />,
    );

    expect(screen.getByText('Gloves - Act 1')).toBeTruthy();
    expect(screen.getByText('Gloves - Mapping')).toBeTruthy();
    expect(screen.getByText('Belt - Act 1, Mapping')).toBeTruthy();
    expect(screen.getAllByText('Same')).toHaveLength(1);
    expect(screen.getByText(/Tree "Old"/)).toBeTruthy();
    expect(screen.getByText(/4 things couldn't be imported/)).toBeTruthy();
});

test('dismiss button fires onDismiss', () => {
    const onDismiss = vi.fn();
    render(
        <DroppedModsNotice
            report={{
                dropped: [{ phase: null, slots: { gloves: ['A line'] } }],
                leftOut: [],
            }}
            onDismiss={onDismiss}
        />,
    );

    fireEvent.click(screen.getByLabelText('Dismiss'));
    expect(onDismiss).toHaveBeenCalledOnce();
});

test('renders nothing when there is nothing to report', () => {
    const { container } = render(
        <DroppedModsNotice
            report={{ dropped: [], leftOut: [] }}
            onDismiss={() => {}}
        />,
    );

    expect(container.firstChild).toBeNull();
});
