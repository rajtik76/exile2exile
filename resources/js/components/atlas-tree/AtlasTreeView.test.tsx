import type { TreeData } from '@poe2-toolkit/tree-core';
import type * as TreeReact from '@poe2-toolkit/tree-react';
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import type { NodePick } from '@/components/passive-tree/nodeTooltip';
import { notifyPointLimit } from '@/components/passive-tree/pointLimitToast';
import AtlasTreeView from './AtlasTreeView';

let coarsePointer = false;

const view = vi.hoisted(() => ({
    props: null as TreeReact.TreeViewProps | null,
    pick: undefined as NodePick | undefined,
}));

vi.mock('@/hooks/use-coarse-pointer', () => ({
    useCoarsePointer: () => coarsePointer,
}));

vi.mock('@/components/passive-tree/pointLimitToast', () => ({
    notifyPointLimit: vi.fn(),
}));

vi.mock('@/lib/tooltipData', () => ({
    useTooltipData: () => ({}),
    tooltipArtUrl: (reference: string) => reference,
}));

vi.mock('@poe2-toolkit/tree-react', async (original) => ({
    ...(await original<typeof TreeReact>()),
    TreeView: (props: TreeReact.TreeViewProps) => {
        view.props = props;

        return null;
    },
}));

vi.mock('@/components/passive-tree/nodeTooltip', () => ({
    NodeTooltip: ({
        passive,
        pick,
        action,
    }: {
        passive: { id: number };
        pick?: NodePick;
        action?: { label: string; onAction: () => void };
    }) => {
        view.pick = pick;

        return (
            <div data-testid="tooltip">
                {passive.id}
                {action && (
                    <button type="button" onClick={action.onAction}>
                        {action.label}
                    </button>
                )}
            </div>
        );
    },
}));

const node = (
    skill: number,
    atlasTree: string,
    neighbours: number[],
    more: object = {},
) => ({
    skill,
    atlasTree,
    group: 1,
    orbit: 0,
    orbitIndex: 0,
    name: `Node ${skill}`,
    icon: 'Art/test.dds',
    stats: [],
    x: skill * 10,
    y: 0,
    connections: neighbours.map((id) => ({ id, orbit: 0 })),
    ...more,
});

const art = {
    root: 'root',
    background: 'background',
    backgroundSize: 100,
    backgroundOffset: { x: 0, y: 0 },
    counterOffset: { x: 0, y: 0 },
};

// Atlas: 1 (root) - 2 - 3 (a choice of 31 and 32). Breach: 11 (root) - 12 - 13.
const DATA = {
    version: '1_0',
    constants: { centreInnerRadius: 0 },
    groups: { 1: { x: 0, y: 0, orbits: [0], nodes: [] } },
    nodes: {
        1: node(1, 'Atlas', [2]),
        2: node(2, 'Atlas', [1, 3]),
        3: node(3, 'Atlas', [2], {
            isKeystone: true,
            isMultipleChoiceVariant: true,
            options: [
                { id: 31, name: 'First', icon: 'a', stats: ['First'] },
                { id: 32, name: 'Second', icon: 'b', stats: ['Second'] },
            ],
        }),
        11: node(11, 'Breach', [12]),
        12: node(12, 'Breach', [11, 13], { name: 'Hiveblood' }),
        13: node(13, 'Breach', [12]),
    },
    classes: [],
    jewelSlots: [],
    bounds: { minX: 0, minY: 0, maxX: 200, maxY: 10 },
    atlasTrees: [
        { id: 'Atlas', root: 1, maxPoints: 2, art },
        { id: 'Breach', root: 11, maxPoints: 1, art },
    ],
} as unknown as TreeData;

vi.mock('@/lib/atlas-tree', () => ({
    useAtlasTree: () => ({ data: DATA, resources: null, error: null }),
    atlasBackgroundUrl: (name: string) => name,
}));

const click = (skill: number) =>
    act(() => view.props?.onNodeClick?.(skill, { x: 0, y: 0 }));
const tab = (name: string) => screen.getByRole('radio', { name });

beforeEach(() => {
    cleanup();
    vi.clearAllMocks();
    coarsePointer = false;
    view.props = null;
    view.pick = undefined;
    render(<AtlasTreeView />);
});

test('a click takes the path to a node and only the points of its tree', () => {
    click(3);

    expect(tab('Atlas 2/2')).toBeTruthy();
    expect(tab('Breach 0/1')).toBeTruthy();
});

test('another tree keeps what was taken in the first', () => {
    click(2);
    fireEvent.click(tab('Breach 0/1'));
    click(12);

    expect(view.props?.scene.atlas?.id).toBe('Breach');
    expect(tab('Atlas 1/2')).toBeTruthy();
    expect(tab('Breach 1/1')).toBeTruthy();
});

test('a path longer than the points of its tree is refused', () => {
    fireEvent.click(tab('Breach 0/1'));
    click(13);
    expect(tab('Breach 0/1')).toBeTruthy();
    expect(notifyPointLimit).toHaveBeenCalledExactlyOnceWith(
        'Breach tree point',
        1,
    );

    click(12);
    expect(tab('Breach 1/1')).toBeTruthy();
});

test('clearing empties only the tree shown', () => {
    click(2);
    fireEvent.click(tab('Breach 0/1'));
    click(12);
    fireEvent.click(screen.getByRole('button', { name: 'Clear this tree' }));

    expect(tab('Atlas 1/2')).toBeTruthy();
    expect(tab('Breach 0/1')).toBeTruthy();
});

test('a node with options is taken with them open, and a second click does not give it back', () => {
    click(3);
    expect(view.pick?.kind).toBe('listed');

    act(() => view.pick?.kind === 'listed' && view.pick.onPick(1));
    click(3);
    expect(tab('Atlas 2/2')).toBeTruthy();

    act(() => view.pick?.kind === 'listed' && view.pick.onClear());
    expect(tab('Atlas 1/2')).toBeTruthy();
});

test('a search marks the trees it finds something in', () => {
    fireEvent.change(screen.getByRole('textbox'), {
        target: { value: 'Hiveblood' },
    });

    expect(tab('Breach 0/1, 1 found')).toBeTruthy();
    expect(tab('Atlas 0/2')).toBeTruthy();
});

test('Enter goes to the tree the searched node is on', () => {
    const search = screen.getByRole('textbox');
    fireEvent.change(search, { target: { value: 'Hiveblood' } });
    fireEvent.keyDown(search, { key: 'Enter' });

    expect(view.props?.scene.atlas?.id).toBe('Breach');
    expect(view.props?.highlight).toEqual(new Set([12]));
    expect(view.props?.focus).not.toBeNull();
});

test('a tap shows the node first, its button takes it', () => {
    cleanup();
    coarsePointer = true;
    render(<AtlasTreeView />);

    click(2);
    expect(screen.getByTestId('tooltip').textContent).toContain('2');
    expect(tab('Atlas 0/2')).toBeTruthy();

    fireEvent.click(screen.getByRole('button', { name: 'Allocate' }));
    expect(tab('Atlas 1/2')).toBeTruthy();
});
