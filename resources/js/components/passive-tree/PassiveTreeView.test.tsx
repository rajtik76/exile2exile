import type { BuildAllocation, TreeData } from '@poe2-toolkit/tree-core';
import type * as TreeReact from '@poe2-toolkit/tree-react';
import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { StrictMode } from 'react';
import { beforeEach, expect, test, vi } from 'vitest';

/**
 * Regression coverage for a bug where the touch tap-to-inspect tooltip only
 * ever wired up when `editable` - so a read-only build view (or the /t
 * viewer) showed nothing when a node was tapped on a phone, even though
 * inspecting a node never edits anything. See PassiveTreeView's
 * `handleNodeInspect` and the `coarsePointer` gating on its detail tooltip.
 */

let coarsePointer = true;

vi.mock('@/hooks/use-coarse-pointer', () => ({
    useCoarsePointer: () => coarsePointer,
}));

const FIXTURE_DATA = {
    version: '0_5',
    constants: { centreInnerRadius: 0 },
    groups: {},
    nodes: {
        101: {
            skill: 101,
            group: 1,
            name: 'Test Notable',
            icon: 'Art/test.dds',
            stats: ['10% increased Life'],
            x: 0,
            y: 0,
            out: [],
            in: [],
            connections: [],
            isNotable: true,
        },
        102: {
            skill: 102,
            group: 1,
            name: 'Jewel Socket',
            icon: 'Art/test.dds',
            stats: [],
            x: 10,
            y: 0,
            out: [],
            in: [],
            connections: [],
            isJewelSocket: true,
        },
        103: {
            skill: 103,
            group: 1,
            name: 'Crystalline Phylactery',
            icon: 'Art/test.dds',
            stats: [],
            x: 20,
            y: 0,
            out: [],
            in: [],
            connections: [],
            isNotable: true,
            containJewelSocket: true,
        },
        104: {
            skill: 104,
            group: 1,
            name: 'Attribute',
            icon: 'Art/test.dds',
            stats: ['+5 to any Attribute'],
            x: 30,
            y: 0,
            out: [],
            in: [],
            connections: [],
            isAttribute: true,
            options: [
                { id: 1, name: 'Strength', stats: [], icon: '' },
                { id: 2, name: 'Dexterity', stats: [], icon: '' },
                { id: 3, name: 'Intelligence', stats: [], icon: '' },
            ],
            conditionalOptions: [
                {
                    id: 46793,
                    name: 'Damage',
                    stats: [],
                    icon: '',
                    unlockNodes: [101],
                },
            ],
        },
    },
    classes: [
        {
            id: 0,
            name: 'Warrior',
            baseStr: 0,
            baseDex: 0,
            baseInt: 0,
            startNode: 999,
            centre: { image: 'Warrior', x: 0, y: 0 },
            ascendancies: [],
        },
    ],
    questRewards: [
        { skill: 40, name: 'Wolf Head', stats: ['+10% to Cold Resistance'] },
        { skill: 41, name: 'Relics', stats: [] },
        { skill: 42, name: 'Kabala Relic', stats: ['+1 Slot'], choiceOf: 41 },
        { skill: 43, name: 'Sun Relic', stats: ['+2 Slots'], choiceOf: 41 },
    ],
    jewelSlots: [],
    bounds: { min_x: -100, min_y: -100, max_x: 100, max_y: 100 },
} as unknown as TreeData;

const TOOLTIP_DATA = {
    colours: {},
    keywords: {},
    art: {
        passive: {
            headers: {
                notable: { left: 'L', middle: 'M', right: 'R' },
            },
        },
        pin: { pin: 'P', close: 'C', background: 'B' },
    },
    anointments: {},
    strings: {
        PassiveSkillMultiSelectionNodePopupDescription:
            'Select one option to allocate',
    },
};

let tooltipData: typeof TOOLTIP_DATA | null = TOOLTIP_DATA;

vi.mock('@/lib/tooltipData', () => ({
    useTooltipData: () => tooltipData,
    tooltipArtUrl: (reference: string) => reference,
}));

vi.mock('@/lib/useTreeData', () => ({
    useTreeData: () => ({
        data: FIXTURE_DATA,
        resources: null,
        budget: { basic: 100, weaponSet: 10 },
        error: null,
    }),
}));

let latestTreeViewProps: {
    onNodeClick?: (skill: number, screen: { x: number; y: number }) => void;
    onQuestRewardClick?: (
        skill: number,
        screen: { x: number; y: number },
    ) => void;
    onInteractStart?: () => void;
    onNodeHover?: (skill: number | null) => void;
    centreSprites?: object;
} = {};

vi.mock('@poe2-toolkit/tree-react', async (importOriginal) => ({
    centreSprites: (await importOriginal<typeof TreeReact>()).centreSprites,
    DEFAULT_TREE_COLORS: {
        weaponSet: { 1: 0xff0000, 2: 0x00ff00, 3: 0x0000ff },
    },
    TreeView: (props: typeof latestTreeViewProps) => {
        latestTreeViewProps = props;

        return <div data-testid="tree-view-stub" />;
    },
}));

vi.mock('@poe2-toolkit/tree-core', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    buildTreeGraph: vi.fn(),
    buildAscendancyGraph: vi.fn(),
    toggleAllocationInMode: vi.fn(),
    toggleAscendancyAllocation: vi.fn(),
    migrateVariantChoices: vi.fn(),
    classOverrideNode: (
        _data: TreeData,
        _classId: number | null,
        node: unknown,
    ) => node,
    chosenAttributeOption: () => undefined,
    ascendancyStartNode: () => undefined,
}));

vi.mock('@poe2-toolkit/tree-scene', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    buildScene: (data: TreeData) => ({
        nodes: Object.values(data.nodes).map((node) => ({
            skill: node.skill,
            kind: 'notable',
        })),
        centre: {
            classes: data.classes.map((cls) => ({
                classId: cls.id,
                startNode: cls.startNode,
            })),
        },
    }),
    allocatedBoundsWithCentre: () => null,
}));

const { default: PassiveTreeView } = await import('./PassiveTreeView');

beforeEach(async () => {
    latestTreeViewProps = {};
    coarsePointer = true;
    tooltipData = TOOLTIP_DATA;

    const core = await import('@poe2-toolkit/tree-core');
    vi.mocked(core.migrateVariantChoices).mockImplementation(
        (_data, allocation) => allocation,
    );
});

test('a mobile tap shows the node detail tooltip in read-only mode', () => {
    render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
        />,
    );

    expect(screen.queryByText('Test Notable')).toBeNull();

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 10, y: 10 });
    });

    expect(screen.getByText('Test Notable')).toBeTruthy();
});

test('a mobile tap-away dismisses the read-only detail tooltip', () => {
    render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 10, y: 10 });
    });

    expect(screen.getByText('Test Notable')).toBeTruthy();

    act(() => {
        latestTreeViewProps.onInteractStart?.();
    });

    expect(screen.queryByText('Test Notable')).toBeNull();
});

/**
 * Regression guard: entering fullscreen must stay a plain className swap on
 * the same stage element (`relative h-full ...` -> `fixed inset-0 z-[120] ...`),
 * never a remount. An earlier attempt at fixing the fullscreen stage's z-index
 * getting trapped by a page ancestor's stacking context routed it through
 * `createPortal` instead - which, since the container argument changed between
 * windowed and fullscreen, tore the whole stage (including the PixiJS canvas
 * `TreeView` wraps) down and rebuilt it on every toggle, silently resetting
 * pan/zoom and reinitialising WebGL for nothing. The actual fix lives with the
 * page instead (it hides its own `SectionNav` while the tree is fullscreen -
 * see `PlannerTree`'s `onFullscreenChange` doc), so this component never
 * needs to move its own DOM.
 */
test('the search button unfolds the search and a press on the tree folds it again', () => {
    render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            allocation={{ classId: 0, allocated: [] }}
            showSearch
            showPointsCounter
        />,
    );

    const toggle = screen.getByRole('button', { name: 'Search the tree' });
    expect(toggle.getAttribute('aria-expanded')).toBe('false');

    fireEvent.click(toggle);
    expect(toggle.getAttribute('aria-expanded')).toBe('true');

    act(() => {
        latestTreeViewProps.onInteractStart?.();
    });
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
});

test('entering fullscreen swaps the stage class without remounting the canvas', () => {
    render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
        />,
    );

    const stubBefore = screen.getByTestId('tree-view-stub');
    expect(stubBefore.closest('.fixed.inset-0')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Fullscreen' }));

    const stubAfter = screen.getByTestId('tree-view-stub');
    expect(stubAfter).toBe(stubBefore);
    expect(stubAfter.closest('.fixed.inset-0')).not.toBeNull();
});

/**
 * Regression coverage for a bug where a caller hiding its own UI while the
 * tree is fullscreen (`SectionNav`, via `onFullscreenChange`) could get stuck
 * that way forever: if this component unmounts - or remounts under a fresh
 * `key`, e.g. the page switching phase tabs behind the overlay - while still
 * fullscreen, nothing ever told the caller fullscreen ended, since the only
 * two call sites for `onFullscreenChange(false)` are the toggle button and the
 * Escape-key handler. An unmount-only effect now fires it explicitly.
 */
test('unmounting while fullscreen tells the caller fullscreen ended', () => {
    const onFullscreenChange = vi.fn();

    const { unmount } = render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onFullscreenChange={onFullscreenChange}
        />,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Fullscreen' }));
    expect(onFullscreenChange).toHaveBeenLastCalledWith(true);

    unmount();

    expect(onFullscreenChange).toHaveBeenLastCalledWith(false);
});

test('unmounting while windowed does not fire a spurious fullscreen-ended call', () => {
    const onFullscreenChange = vi.fn();

    const { unmount } = render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onFullscreenChange={onFullscreenChange}
        />,
    );

    unmount();

    expect(onFullscreenChange).not.toHaveBeenCalled();
});

/**
 * Regression coverage for a bug where Escape pressed with nothing to close
 * swallowed the next fullscreen toggle. The handler read the picker and the
 * fullscreen flag through nested state updaters; React can defer such an
 * updater to the next render, where it ran after the toggle and reset
 * fullscreen to false.
 */
test('Escape leaves fullscreen and never swallows the next toggle', () => {
    const onFullscreenChange = vi.fn();

    render(
        <StrictMode>
            <PassiveTreeView
                editable={false}
                classId={0}
                ascendancy={null}
                showSearch={false}
                showPointsCounter={false}
                allocation={{ allocated: [] }}
                onFullscreenChange={onFullscreenChange}
            />
        </StrictMode>,
    );

    const stage = () =>
        screen.getByTestId('tree-view-stub').closest('.fixed.inset-0');

    fireEvent.click(screen.getByRole('button', { name: 'Fullscreen' }));
    fireEvent.keyDown(window, { key: 'Escape' });

    expect(stage()).toBeNull();
    expect(onFullscreenChange).toHaveBeenLastCalledWith(false);
    expect(onFullscreenChange).toHaveBeenCalledTimes(2);

    // Nothing is open now, so this press has nothing to close.
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(onFullscreenChange).toHaveBeenCalledTimes(2);

    fireEvent.click(screen.getByRole('button', { name: 'Fullscreen' }));

    expect(stage()).not.toBeNull();
    expect(onFullscreenChange).toHaveBeenLastCalledWith(true);
});

/**
 * Regression coverage for clicks lost on the tree: a fresh `centreSprites`
 * object each render made TreeView rebuild its whole scene on every hover and
 * press, freezing the page long enough for hand jitter to read as a pan.
 */
test('re-rendering on a press keeps the centre sprites the same object', () => {
    render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
        />,
    );

    const spritesBefore = latestTreeViewProps.centreSprites;
    expect(spritesBefore).toBeDefined();

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 10, y: 10 });
    });

    expect(screen.getByText('Test Notable')).toBeTruthy();
    expect(latestTreeViewProps.centreSprites).toBe(spritesBefore);
});

test('a mouse press keeps the hover tooltip until the press turns into a pan', () => {
    coarsePointer = false;

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onAllocationChange={vi.fn()}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeHover?.(101);
    });
    act(() => {
        latestTreeViewProps.onInteractStart?.();
    });

    expect(screen.getByText('Test Notable')).toBeTruthy();

    act(() => {
        latestTreeViewProps.onNodeHover?.(null);
    });

    expect(screen.queryByText('Test Notable')).toBeNull();
});

test('Alt holds the hover tooltip after the pointer leaves the node and lets the pointer onto it', () => {
    coarsePointer = false;

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onAllocationChange={vi.fn()}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeHover?.(101);
    });
    fireEvent.keyDown(window, { key: 'Alt' });
    act(() => {
        latestTreeViewProps.onNodeHover?.(null);
    });

    const tooltip = screen.getByText('Test Notable').closest('.absolute');

    expect(tooltip?.className).toContain('pointer-events-auto');

    fireEvent.keyUp(window, { key: 'Alt' });

    expect(screen.queryByText('Test Notable')).toBeNull();
});

test('a click tree-core turns down (a weapon-set click on a socket) leaves the build untouched', async () => {
    coarsePointer = false;
    const core = await import('@poe2-toolkit/tree-core');
    vi.mocked(core.buildTreeGraph).mockReturnValue(new Map());
    vi.mocked(core.toggleAllocationInMode).mockImplementation(
        (_data, _start, current) => current,
    );
    const onAllocationChange = vi.fn();

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onAllocationChange={onAllocationChange}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 0, y: 0 });
    });

    expect(core.toggleAllocationInMode).toHaveBeenCalled();
    expect(onAllocationChange).not.toHaveBeenCalled();
});

test('a mobile tap tooltip plans the path only from its button, as a second tap on the node does', async () => {
    const core = await import('@poe2-toolkit/tree-core');
    vi.mocked(core.buildTreeGraph).mockReturnValue(new Map());
    vi.mocked(core.toggleAllocationInMode).mockImplementation(
        (_data, _start, current) => ({ ...current, allocated: [101] }),
    );
    const onAllocationChange = vi.fn();

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onAllocationChange={onAllocationChange}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 10, y: 10 });
    });

    const stat = screen.getByText('10% increased Life');

    // The tap's pointer-up must not reach the stage, which would drop the arm.
    fireEvent.pointerUp(stat);
    fireEvent.click(stat);

    expect(screen.getByText('Test Notable')).toBeTruthy();
    expect(onAllocationChange).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Allocate' }));

    expect(core.toggleAllocationInMode).toHaveBeenCalled();
    expect(onAllocationChange).toHaveBeenCalled();
    expect(screen.queryByText('Test Notable')).toBeNull();
});

test('a read-only mobile tap tooltip has no button and a tap on it keeps it open', () => {
    render(
        <PassiveTreeView
            editable={false}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 10, y: 10 });
    });

    fireEvent.click(screen.getByText('10% increased Life'));

    expect(screen.getByText('Test Notable')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Allocate' })).toBeNull();
});

test('a mobile tap tooltip keeps its button while the tooltip data is missing', () => {
    tooltipData = null;

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [] }}
            onAllocationChange={vi.fn()}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 10, y: 10 });
    });

    expect(screen.queryByText('Test Notable')).toBeNull();
    expect(screen.getByRole('button', { name: 'Allocate' })).toBeTruthy();
});

/** Edits a build the way a stored Pathfinder pick migrates: node 777 joins the loaded build. */
async function editWithPathfinderMigration() {
    coarsePointer = false;
    const core = await import('@poe2-toolkit/tree-core');
    vi.mocked(core.buildTreeGraph).mockReturnValue(new Map());
    vi.mocked(core.migrateVariantChoices).mockImplementation(
        (_data, allocation) => ({
            ...allocation,
            allocated: [...allocation.allocated, 777],
        }),
    );
    vi.mocked(core.toggleAllocationInMode).mockImplementation(
        (_data, _start, current) => ({
            ...current,
            allocated: [...current.allocated, 101],
        }),
    );

    return core;
}

test('a loaded build is edited in its migrated form', async () => {
    await editWithPathfinderMigration();
    const onAllocationChange = vi.fn();

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [5] }}
            onAllocationChange={onAllocationChange}
        />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 0, y: 0 });
    });

    expect(onAllocationChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ allocated: [5, 777, 101] }),
    );
});

test('an edit that comes back from the page is not migrated again', async () => {
    const core = await editWithPathfinderMigration();
    const onAllocationChange = vi.fn();
    const props = {
        editable: true,
        classId: 0,
        ascendancy: null,
        showSearch: false,
        showPointsCounter: false,
        onAllocationChange,
    } as const;

    const { rerender } = render(
        <PassiveTreeView {...props} allocation={{ allocated: [5] }} />,
    );

    act(() => {
        latestTreeViewProps.onNodeClick?.(101, { x: 0, y: 0 });
    });

    rerender(
        <PassiveTreeView
            {...props}
            allocation={{ allocated: [5, 777, 101] }}
        />,
    );
    vi.mocked(core.toggleAllocationInMode).mockClear();

    act(() => {
        latestTreeViewProps.onNodeClick?.(102, { x: 0, y: 0 });
    });

    expect(core.toggleAllocationInMode).toHaveBeenCalledWith(
        expect.anything(),
        expect.anything(),
        expect.objectContaining({ allocated: [5, 777, 101] }),
        102,
        expect.anything(),
        expect.anything(),
    );
});

const JEWEL = {
    name: 'Ruby',
    rarity: 'MAGIC',
    base: 'Ruby',
    baseType: 'Ruby',
    mods: [],
};

/** An editable tree with its jewel socket allocated. */
function renderSocket(jewels: Record<number, typeof JEWEL>) {
    const jewelEditing = { onEdit: vi.fn(), onRemove: vi.fn() };

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ allocated: [102, 103], jewels }}
            onAllocationChange={vi.fn()}
            jewelEditing={jewelEditing}
        />,
    );

    return jewelEditing;
}

test('a click on an allocated jewel socket offers a jewel', () => {
    vi.useFakeTimers();
    coarsePointer = false;
    const { onEdit } = renderSocket({});

    act(() => {
        latestTreeViewProps.onNodeClick?.(102, { x: 0, y: 0 });
        vi.runAllTimers();
    });
    vi.useRealTimers();

    expect(screen.queryByRole('button', { name: 'Remove jewel' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Add a jewel' }));

    expect(onEdit).toHaveBeenCalledWith(102);
    expect(screen.queryByRole('button', { name: 'Add a jewel' })).toBeNull();
});

test('a tap on a filled jewel socket offers to change and remove its jewel at once', () => {
    const { onEdit, onRemove } = renderSocket({ 102: JEWEL });
    const tap = () =>
        act(() => {
            latestTreeViewProps.onNodeClick?.(102, { x: 0, y: 0 });
        });

    tap();
    expect(screen.getByRole('button', { name: 'Clear path' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Remove jewel' }));
    tap();
    fireEvent.click(screen.getByRole('button', { name: 'Change jewel' }));

    expect(onRemove).toHaveBeenCalledWith(102);
    expect(onEdit).toHaveBeenCalledWith(102);
});

test('an Escape a dialog over the tree took does not leave fullscreen', () => {
    renderSocket({});
    fireEvent.click(screen.getByRole('button', { name: 'Fullscreen' }));

    const taken = new KeyboardEvent('keydown', {
        key: 'Escape',
        cancelable: true,
    });
    taken.preventDefault();
    fireEvent(window, taken);

    expect(
        screen.getByTestId('tree-view-stub').closest('.fixed.inset-0'),
    ).not.toBeNull();
});

test('a passive that holds a jewel offers one as a socket does', () => {
    const { onEdit } = renderSocket({});

    act(() => {
        latestTreeViewProps.onNodeClick?.(103, { x: 0, y: 0 });
    });
    fireEvent.click(screen.getByRole('button', { name: 'Add a jewel' }));

    expect(onEdit).toHaveBeenCalledWith(103);
});

function renderRewards(questRewards: number[], editable = true) {
    const onQuestRewardsChange = vi.fn();

    render(
        <PassiveTreeView
            editable={editable}
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={{ classId: 0, allocated: [101] }}
            questRewards={questRewards}
            onQuestRewardsChange={onQuestRewardsChange}
        />,
    );

    const click = (skill: number) =>
        act(() => {
            latestTreeViewProps.onQuestRewardClick?.(skill, { x: 0, y: 0 });
        });

    return { onQuestRewardsChange, click };
}

test('a click takes a quest reward and gives it back', () => {
    coarsePointer = false;
    const taking = renderRewards([42]);
    taking.click(40);
    expect(taking.onQuestRewardsChange).toHaveBeenCalledWith([40, 42]);

    cleanup();
    const giving = renderRewards([40, 42]);
    giving.click(40);
    expect(giving.onQuestRewardsChange).toHaveBeenCalledWith([42]);
});

test('a double click on a quest reward takes it once', () => {
    coarsePointer = false;
    const { onQuestRewardsChange, click } = renderRewards([]);

    click(40);
    click(40);
    expect(onQuestRewardsChange).toHaveBeenCalledOnce();
});

test('a click on a quest reward with options offers them', () => {
    coarsePointer = false;
    const { onQuestRewardsChange, click } = renderRewards([40, 42]);

    click(41);
    expect(onQuestRewardsChange).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: '2. Sun Relic' }));
    expect(onQuestRewardsChange).toHaveBeenLastCalledWith([40, 43]);

    click(41);
    fireEvent.click(screen.getByRole('button', { name: 'Remove' }));
    expect(onQuestRewardsChange).toHaveBeenLastCalledWith([40]);
});

test('a tap shows a quest reward before it takes it', () => {
    const { onQuestRewardsChange, click } = renderRewards([]);

    click(40);
    expect(screen.getByText('Wolf Head')).toBeTruthy();
    expect(onQuestRewardsChange).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Allocate' }));
    expect(onQuestRewardsChange).toHaveBeenCalledWith([40]);

    click(41);
    fireEvent.click(screen.getByRole('button', { name: '1. Kabala Relic' }));
    expect(onQuestRewardsChange).toHaveBeenLastCalledWith([42]);
});

test('a reader only sees what a quest reward is', () => {
    const { click } = renderRewards([42], false);

    click(41);
    expect(screen.getByText('Kabala Relic')).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Sun Relic/ })).toBeNull();
});

/** Opens the picker of the allocated attribute node (its second tap). */
async function openAttributePicker(
    allocation: Partial<BuildAllocation> & { allocated: number[] },
) {
    const core = await import('@poe2-toolkit/tree-core');
    vi.mocked(core.buildTreeGraph).mockReturnValue(new Map());
    const onAllocationChange = vi.fn();

    render(
        <PassiveTreeView
            editable
            classId={0}
            ascendancy={null}
            showSearch={false}
            showPointsCounter={false}
            allocation={allocation}
            onAllocationChange={onAllocationChange}
        />,
    );

    for (let tap = 0; tap < 2; tap++) {
        act(() => {
            latestTreeViewProps.onNodeClick?.(104, { x: 10, y: 10 });
        });
    }

    return onAllocationChange;
}

test('an option another passive opens takes the place of the attribute', async () => {
    const onAllocationChange = await openAttributePicker({
        allocated: [101, 104],
        attributeChoices: { 104: 'str' },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Damage' }));

    const [next] = onAllocationChange.mock.calls[0];
    expect(next.variantChoices).toEqual({ 104: 46793 });
    expect(next.attributeChoices).toBeUndefined();
});

test.each([
    ['Dexterity', { 104: 'dex' }],
    ['Any', undefined],
])('%s takes the place of that option', async (name, attributeChoices) => {
    const onAllocationChange = await openAttributePicker({
        allocated: [101, 104],
        variantChoices: { 104: 46793 },
    });

    fireEvent.click(screen.getByRole('button', { name }));

    const [next] = onAllocationChange.mock.calls[0];
    expect(next.variantChoices).toBeUndefined();
    expect(next.attributeChoices).toEqual(attributeChoices);
});

test('the option is not offered without the passive that opens it', async () => {
    await openAttributePicker({ allocated: [104] });

    expect(screen.getByRole('button', { name: 'Strength' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Damage' })).toBeNull();
});
