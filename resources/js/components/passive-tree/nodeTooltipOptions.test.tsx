import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import type * as TooltipReact from '@poe2-toolkit/tooltip-react';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { NodeTooltip } from './nodeTooltip';

vi.mock('@/lib/drawTooltip', () => ({ drawTooltip: () => ({}) }));

// tooltip-react's own rows, in a root that stops clicks as its does.
vi.mock('@poe2-toolkit/tooltip-react', async (original) => ({
    ...(await original<typeof TooltipReact>()),
    TooltipView: () => (
        <div onClick={(event) => event.stopPropagation()}>
            <p>Select a bonus</p>
            <ol>
                <li className="poe2-tooltip__option">First</li>
                <li className="poe2-tooltip__option">
                    <span>Second</span>
                </li>
            </ol>
        </div>
    ),
}));

test('a click on an option of the tooltip picks it, one beside the options does not', () => {
    const onPick = vi.fn();

    render(
        <NodeTooltip
            passive={{ kind: 'node', id: 1, tree: {} } as never}
            tooltipData={{} as TooltipData}
            pointer={{ x: 0, y: 0 }}
            stage={null}
            allocated
            pick={{ kind: 'listed', onPick, onClear: () => {} }}
        />,
    );

    fireEvent.click(screen.getByText('Select a bonus'));
    expect(onPick).not.toHaveBeenCalled();

    fireEvent.click(screen.getByText('Second'));
    expect(onPick).toHaveBeenCalledExactlyOnceWith(1);
});
