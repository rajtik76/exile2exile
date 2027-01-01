import type { TreeData } from '@poe2-toolkit/tree-core';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import type { JewelEditing } from '@/components/passive-tree/PassiveTreeView';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { ModsProvider } from '@/components/planner/ModsContext';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import type { PlanBuild } from '@/types/planner';
import type { TreeAllocation } from '@/types/tree';

/**
 * Two invariants live here.
 *
 * 1. `onFullscreenChange` passthrough: the page hides its own `SectionNav` waypoint
 *    while the tree is fullscreen (see `PassiveTreeView`'s unmount-cleanup fix and
 *    this prop's own doc comment) - that only works if `PlannerTree` forwards the
 *    callback instead of swallowing it.
 * 2. Deferred loading: the tree is the page's heaviest asset by far (the normalised
 *    tree JSON plus the GGG sprite atlases) and sits far below the fold on both
 *    planner pages, so nothing about it may be fetched until its frame nears the
 *    viewport. This regressed once already - a page-level `useTreeData()` call starts
 *    the download on mount and makes the deferral meaningless, which is invisible in
 *    the UI and only shows up in a network trace.
 */

// Hoisted so the mock factory below can reach the spies.
const mocks = vi.hoisted(() => ({
    loadTreeData: vi.fn(),
    loadTreeResources: vi.fn(),
}));

// The loaders are mocked, not `useTreeData` itself: the point is to observe whether the
// fetches happen at all, which a mocked hook would hide.
vi.mock('@/lib/tree-scene', () => ({
    TREE_VERSION: '1_0',
    LIVE_TREE: { base: '/tree/current', version: null },
    patchTree: (patch: string, version: string) => ({
        base: `/tree/patches/${patch}`,
        version,
    }),
    treeSourceKey: (source: { base: string; version: string | null }) =>
        `${source.base}?${source.version ?? ''}`,
    treeAssetBase: '/tree/current/assets',
    treeAssetUrl: (name: string) => `/tree/current/assets/${name}.webp`,
    loadTreeData: () => mocks.loadTreeData(),
    loadTreeResources: () => mocks.loadTreeResources(),
}));

// The jewel editor's data files.
vi.mock('@/lib/tooltipData', async () => {
    const fixture = await import('@/components/build/itemTooltipData.fixture');

    return {
        tooltipArtUrl: (reference: string) => reference,
        useTooltipData: () => fixture.ITEM_TOOLTIP_DATA,
        useStatDescriptions: () => fixture.NO_STAT_DESCRIPTIONS,
        useBones: () => null,
        useQualityTypes: () => null,
    };
});

let latestPassiveTreeViewProps: {
    jewelEditing?: JewelEditing;
    onFullscreenChange?: (fullscreen: boolean) => void;
    onClearBuild?: () => void;
} = {};

// The real canvas boots a WebGL renderer, which jsdom has none of; these tests only
// care about whether it got mounted and what it was handed.
vi.mock('@/components/passive-tree/PassiveTreeView', () => ({
    default: (props: typeof latestPassiveTreeViewProps) => {
        latestPassiveTreeViewProps = props;

        return <div>tree canvas</div>;
    },
}));

const { default: PlannerTree } = await import('./PlannerTree');

const TREE = {
    nodes: {
        700: { skill: 700, isJewelSocket: true },
        701: { skill: 701, isJewelSocket: true },
        702: { skill: 702, isJewelSocket: true, noRadius: true },
        703: {
            skill: 703,
            containJewelSocket: true,
            statIds: ['phylactery_can_only_contain_non_unique_jewel'],
        },
    },
    classes: [
        {
            id: 3,
            name: 'Mercenary',
            ascendancies: [
                {
                    id: 'Witchhunter',
                    name: 'Witchhunter',
                    internalId: 'Mercenary2',
                },
            ],
        },
    ],
} as unknown as TreeData;

/** A controllable IntersectionObserver stub, as in {@link LazyMount}'s own tests. */
class FakeIntersectionObserver {
    static instances: FakeIntersectionObserver[] = [];

    disconnect = vi.fn();
    observe = vi.fn();

    constructor(private callback: IntersectionObserverCallback) {
        FakeIntersectionObserver.instances.push(this);
    }

    intersect(): void {
        this.callback(
            [{ isIntersecting: true } as IntersectionObserverEntry],
            this as unknown as IntersectionObserver,
        );
    }
}

let originalIntersectionObserver: typeof IntersectionObserver | undefined;

beforeEach(() => {
    latestPassiveTreeViewProps = {};
    FakeIntersectionObserver.instances = [];
    mocks.loadTreeData.mockResolvedValue(TREE);
    mocks.loadTreeResources.mockResolvedValue({
        manifest: { frames: {} },
        atlases: {},
    });
    originalIntersectionObserver = globalThis.IntersectionObserver;
    globalThis.IntersectionObserver =
        FakeIntersectionObserver as unknown as typeof IntersectionObserver;
});

afterEach(() => {
    globalThis.IntersectionObserver =
        originalIntersectionObserver as typeof IntersectionObserver;
    vi.clearAllMocks();
});

const build: PlanBuild = { className: 'Mercenary', ascendId: 'Witchhunter' };
const allocation: TreeAllocation = {
    allocated: [],
    attributeChoices: {},
    weaponSets: {},
    jewels: {},
    treeVersion: null,
};

/** Bring the frame into view and let the loaders' promises settle. */
async function scrollIntoView(): Promise<void> {
    await act(async () => {
        FakeIntersectionObserver.instances[0]?.intersect();
    });
}

test('it fetches nothing until the frame nears the viewport', () => {
    const { container } = render(
        <PlannerTree editable={false} build={build} allocation={allocation} />,
    );

    expect(mocks.loadTreeData).not.toHaveBeenCalled();
    expect(mocks.loadTreeResources).not.toHaveBeenCalled();
    expect(screen.queryByText('tree canvas')).toBeNull();
    // A skeleton stands in meanwhile, so the frame keeps its height and the page does
    // not shift when the canvas arrives.
    expect(container.querySelector('.animate-pulse')).not.toBeNull();
});

test('it loads the tree and mounts the canvas once the frame nears the viewport', async () => {
    render(
        <PlannerTree editable={false} build={build} allocation={allocation} />,
    );

    await scrollIntoView();

    expect(mocks.loadTreeData).toHaveBeenCalledTimes(1);
    expect(screen.getByText('tree canvas')).toBeTruthy();
    // The sprite atlases are the canvas's own business (it is the only thing that blits
    // them, and it is stubbed here) - this wrapper never asks for them.
    expect(mocks.loadTreeResources).not.toHaveBeenCalled();
});

test('forwards onFullscreenChange to the underlying PassiveTreeView', async () => {
    const onFullscreenChange = vi.fn();

    render(
        <PlannerTree
            build={build}
            allocation={allocation}
            editable={false}
            onFullscreenChange={onFullscreenChange}
        />,
    );

    await scrollIntoView();

    expect(latestPassiveTreeViewProps.onFullscreenChange).toBe(
        onFullscreenChange,
    );
});

const jewelReferences: ReferenceMap = {
    [refKey('base', 'Ruby')]: baseReference('Ruby', {
        itemClass: 'Jewel',
        inventoryType: 'passivejewels',
        modDomain: 'Atlas',
    }),
    [refKey('unique', 'Red Nightmare')]: {
        type: 'unique',
        id: 'Red Nightmare',
        name: 'Red Nightmare',
        baseType: 'Ruby',
        jewelLimit: { group: 'Red Nightmare', count: 1 },
    },
};

const madeRuby = {
    name: 'Ruby',
    rarity: 'MAGIC',
    base: 'Ruby',
    baseType: 'Ruby',
    mods: [],
    item: {
        ...emptyItem(),
        rarity: 'magic' as const,
        base: { type: 'base' as const, id: 'Ruby' },
    },
};

async function renderEditor(
    jewels: TreeAllocation['jewels'],
    socket: number,
): Promise<ReturnType<typeof vi.fn>> {
    const onAllocationChange = vi.fn();

    render(
        <ReferencesProvider map={jewelReferences}>
            <ModsProvider map={{}}>
                <PlannerTree
                    editable
                    build={build}
                    allocation={{
                        ...allocation,
                        allocated: [700, 701, 702],
                        jewels,
                    }}
                    onAllocationChange={onAllocationChange}
                />
            </ModsProvider>
        </ReferencesProvider>,
    );
    await scrollIntoView();
    act(() => latestPassiveTreeViewProps.jewelEditing?.onEdit(socket));
    // The editor loads on its first use.
    await screen.findByRole('button', { name: 'Done' });

    return onAllocationChange;
}

test('an edited jewel reaches the tree once, when its editor closes', async () => {
    const onAllocationChange = await renderEditor({ 700: madeRuby }, 700);

    fireEvent.click(screen.getByRole('button', { name: 'Corrupted' }));
    expect(onAllocationChange).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Done' }));

    expect(onAllocationChange).toHaveBeenCalledTimes(1);
    expect(onAllocationChange.mock.calls[0][0].jewels[700]).toMatchObject({
        name: 'Ruby',
        item: { corrupted: true },
    });
    expect(screen.queryByRole('button', { name: 'Done' })).toBeNull();
});

test('an imported jewel stays as it is when its editor closes without a pick', async () => {
    const onAllocationChange = await renderEditor(
        { 700: { ...madeRuby, item: undefined } },
        700,
    );

    fireEvent.click(screen.getByTitle('Close editor'));

    expect(onAllocationChange).not.toHaveBeenCalled();
});

test('removing a jewel empties its socket and leaves the others', async () => {
    const onAllocationChange = await renderEditor(
        { 700: madeRuby, 701: madeRuby },
        700,
    );

    act(() => latestPassiveTreeViewProps.jewelEditing?.onRemove(701));

    expect(Object.keys(onAllocationChange.mock.calls[0][0].jewels)).toEqual([
        '700',
    ]);
});

test('a unique jewel over its limit cannot be confirmed', async () => {
    const unique = {
        ...madeRuby,
        name: 'Red Nightmare',
        rarity: 'UNIQUE',
        item: {
            ...emptyItem(),
            rarity: 'unique' as const,
            base: { type: 'unique' as const, id: 'Red Nightmare' },
        },
    };

    await renderEditor({ 700: unique, 701: unique }, 700);

    expect(screen.getByRole('alert').textContent).toContain('Limited to 1');
    expect(
        screen.getByRole<HTMLButtonElement>('button', { name: 'Done' })
            .disabled,
    ).toBe(true);
});

test('only a normal socket offers unique jewels', async () => {
    await renderEditor({}, 702);
    expect(screen.queryByPlaceholderText(/base or unique/)).toBeNull();
    fireEvent.click(screen.getByTitle('Close editor'));

    act(() => latestPassiveTreeViewProps.jewelEditing?.onEdit(700));
    expect(await screen.findByPlaceholderText(/base or unique/)).toBeTruthy();
});

test('the Crystalline Phylactery offers basic jewels alone', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve(
                new Response(
                    JSON.stringify({
                        results: ['Ruby', 'Time-Lost Ruby'].map((name) =>
                            baseReference(
                                name,
                                {
                                    itemClass: 'Jewel',
                                    inventoryType: 'passivejewels',
                                },
                                name === 'Ruby'
                                    ? 'Metadata/Items/Jewels/JewelStr'
                                    : 'Metadata/Items/Jewels/JewelRadiusStr',
                            ),
                        ),
                    }),
                ),
            ),
        ),
    );
    await renderEditor({}, 703);

    fireEvent.change(screen.getByPlaceholderText('Find a jewel…'), {
        target: { value: 'ruby' },
    });

    const refusal = 'Does not fit this socket';

    expect(
        (await screen.findByRole('button', { name: /^Ruby/ })).textContent,
    ).not.toContain(refusal);
    expect(
        screen.getByRole('button', { name: /Time-Lost/ }).textContent,
    ).toContain(refusal);
});

test('clearing gives back every passive, with its jewels, and the quest rewards', async () => {
    const onAllocationChange = vi.fn();
    const onQuestRewardsChange = vi.fn();
    render(
        <PlannerTree
            editable
            build={build}
            allocation={{ ...allocation, allocated: [700, 701] }}
            onAllocationChange={onAllocationChange}
            questRewards={[40]}
            onQuestRewardsChange={onQuestRewardsChange}
        />,
    );
    await scrollIntoView();

    act(() => latestPassiveTreeViewProps.onClearBuild?.());
    expect(onAllocationChange.mock.calls[0][0]).toMatchObject({
        allocated: [],
        weaponSets: {},
        jewels: {},
    });
    expect(onQuestRewardsChange).toHaveBeenCalledExactlyOnceWith([]);
});
