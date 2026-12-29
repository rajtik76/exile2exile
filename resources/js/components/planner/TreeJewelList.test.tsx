import type { TreeData } from '@poe2-toolkit/tree-core';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { ModsProvider } from '@/components/planner/ModsContext';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { emptyAllocation } from '@/lib/planner';
import { refKey } from '@/lib/planReferences';
import type { TreeAllocation, TreeJewel } from '@/types/tree';
import TreeJewelList from './TreeJewelList';

let coarsePointer = false;
let isTreeLoaded = true;

vi.mock('@/hooks/use-coarse-pointer', () => ({
    useCoarsePointer: () => coarsePointer,
}));

vi.mock('@/components/LazyMount', () => ({
    default: ({ children }: { children: React.ReactNode }) => children,
}));

const TREE = {
    nodes: {
        700: {
            skill: 700,
            name: 'Jewel Socket',
            stats: [],
            isJewelSocket: true,
        },
        702: {
            skill: 702,
            name: 'Sinister Jewel Socket',
            stats: [],
            isJewelSocket: true,
            noRadius: true,
        },
    },
    classes: [],
} as unknown as TreeData;

vi.mock('@/lib/useTreeData', () => ({
    useTreeData: () => ({
        data: isTreeLoaded ? TREE : null,
        resources: null,
        error: null,
    }),
}));

vi.mock('@/components/planner/NotableTreeMap', () => ({
    default: ({ skill }: { skill?: number }) => (
        <div data-testid="tree-map">{skill}</div>
    ),
}));

vi.mock('@/lib/tooltipData', async () => {
    const fixture = await import('@/components/build/itemTooltipData.fixture');
    const header = { left: 'L', middle: 'M', right: 'R' };
    const data = {
        ...fixture.ITEM_TOOLTIP_DATA,
        strings: {
            ...fixture.ITEM_TOOLTIP_DATA.strings,
            ItemDescriptionPassiveJewel: 'Place into a Jewel Socket.',
        },
        art: {
            ...fixture.ITEM_TOOLTIP_DATA.art,
            passive: {
                headers: {
                    normal: header,
                    notable: header,
                    keystone: header,
                    jewel: header,
                },
            },
        },
    };

    return {
        tooltipArtUrl: (reference: string) => reference,
        useTooltipData: () => data,
        useStatDescriptions: () => fixture.NO_STAT_DESCRIPTIONS,
        useBones: () => null,
        useModLadders: () => null,
        useQualityTypes: () => null,
        useGemScalings: () => null,
    };
});

function jewel(name: string): TreeJewel {
    return {
        name,
        rarity: 'RARE',
        baseType: 'Ruby',
        icon: `/${name}.webp`,
        mods: ['8% increased Fire Damage'],
        item: {
            ...emptyItem(),
            rarity: 'rare',
            base: { type: 'base', id: 'Ruby' },
        },
    } as TreeJewel;
}

function allocation(
    allocated: number[],
    jewels: TreeAllocation['jewels'],
): TreeAllocation {
    return { ...emptyAllocation(), allocated, jewels };
}

function renderList(
    tree: TreeAllocation,
    onChange?: (jewels: TreeAllocation['jewels']) => void,
) {
    return render(
        <ReferencesProvider
            map={{
                [refKey('base', 'Ruby')]: baseReference('Ruby', {
                    itemClass: 'Jewel',
                    inventoryType: 'passivejewels',
                }),
            }}
        >
            <ModsProvider map={{}}>
                <TreeJewelList allocation={tree} onChange={onChange} />
            </ModsProvider>
        </ReferencesProvider>,
    );
}

beforeEach(() => {
    coarsePointer = false;
    isTreeLoaded = true;
});

test('lists the jewels of allocated sockets alone', () => {
    renderList(
        allocation([700], { 700: jewel('Rift Prism'), 701: jewel('Idle Eye') }),
    );

    expect(screen.getByText('Rift Prism')).toBeTruthy();
    expect(screen.queryByText('Idle Eye')).toBeNull();
});

test('a finished build without jewels has no list, its editor says how to fill it', () => {
    const tree = allocation([700], { 701: jewel('Idle Eye') });
    const { container, unmount } = renderList(tree);

    expect(container.textContent).toBe('');
    unmount();

    renderList(tree, vi.fn());
    expect(screen.getByText(/Put a jewel in/)).toBeTruthy();
});

test('an icon shows the jewel and its place on the tree', () => {
    renderList(allocation([700], { 700: jewel('Rift Prism') }));

    fireEvent.mouseEnter(screen.getByText('Rift Prism'));

    // In its row and in the tooltip.
    expect(screen.getAllByText('Rift Prism')).toHaveLength(2);
    expect(screen.getByText('Ruby')).toBeTruthy();
    expect(screen.getByText('% increased Fire Damage')).toBeTruthy();
    expect(screen.getByTestId('tree-map').textContent).toBe('700');
});

test('a hidden Sinister socket has no place to show', () => {
    renderList(allocation([702], { 702: jewel('Rift Prism') }));

    fireEvent.mouseEnter(screen.getByText('Rift Prism'));

    expect(screen.getAllByText('Rift Prism')).toHaveLength(2);
    expect(screen.queryByTestId('tree-map')).toBeNull();
});

test('a click on a jewel edits it in its socket', async () => {
    const onChange = vi.fn();

    renderList(
        allocation([700, 702], {
            700: jewel('Rift Prism'),
            702: jewel('Dire Eye'),
        }),
        onChange,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Change Rift Prism' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Corrupted' }));
    fireEvent.click(screen.getByRole('button', { name: 'Done' }));

    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange.mock.calls[0][0]).toMatchObject({
        700: { item: { corrupted: true } },
        702: { name: 'Dire Eye' },
    });
});

test('a click on a finished build edits nothing', () => {
    renderList(allocation([700], { 700: jewel('Rift Prism') }));

    fireEvent.click(screen.getByText('Rift Prism'));

    expect(screen.queryByRole('button')).toBeNull();
});

test('without the tree data the jewels show, but cannot be edited', () => {
    isTreeLoaded = false;
    renderList(allocation([700], { 700: jewel('Rift Prism') }), vi.fn());

    expect(screen.getByText('Rift Prism')).toBeTruthy();
    expect(screen.queryByRole('button')).toBeNull();
});

test('a tap opens the tooltip, which offers the editor', async () => {
    coarsePointer = true;
    renderList(allocation([700], { 700: jewel('Rift Prism') }), vi.fn());

    const icon = screen.getByRole('button', { name: 'Change Rift Prism' });

    fireEvent.mouseEnter(icon);
    fireEvent.click(icon);
    expect(screen.getByRole('button', { name: 'Change jewel' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Done' })).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Change jewel' }));

    expect(await screen.findByRole('button', { name: 'Done' })).toBeTruthy();
    expect(screen.queryByText('Tree location')).toBeNull();
});

test("a jewel's tooltip is its item's own", async () => {
    renderList(allocation([700], { 700: jewel('Rift Prism') }));

    fireEvent.mouseMove(screen.getByText('Rift Prism'));

    // A line only the game's tooltip of the item has.
    expect(await screen.findByText('Place into a Jewel Socket.')).toBeTruthy();
});

test('a jewel known by its text alone shows its lines', () => {
    renderList(
        allocation([700], { 700: { ...jewel('Rift Prism'), item: undefined } }),
    );
    fireEvent.mouseMove(screen.getByText('Rift Prism'));

    expect(screen.getByText('% increased Fire Damage')).toBeTruthy();
});
