import type { BuildAllocation } from '@poe2-toolkit/tree-core';
import {
    act,
    fireEvent,
    render,
    screen,
    waitFor,
} from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import type { JewelEditing } from '@/components/passive-tree/PassiveTreeView';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { refKey } from '@/lib/planReferences';

/**
 * The /tree page edits the jewels of its tree with the build planner's editor: it holds no
 * plan, so it asks for what its jewels name itself.
 */

let canvas: {
    allocation?: BuildAllocation | null;
    jewelEditing?: JewelEditing;
} = {};

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<object>()),
    Head: () => null,
    usePage: () => ({ props: {} }),
}));
vi.mock('@/components/LazyMount', () => ({
    default: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/components/passive-tree/PlannerControls', () => ({
    PlannerControls: () => null,
}));
vi.mock('@/components/passive-tree/PassiveTreeView', () => ({
    default: (props: typeof canvas) => {
        canvas = props;

        return null;
    },
}));
vi.mock('@/lib/useTreeData', () => ({ useTreeData: () => ({ data: TREE }) }));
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

const TREE = {
    classes: [
        { id: 1, name: 'Witch', ascendancies: [{ id: 'Lich', name: 'Lich' }] },
    ],
    nodes: { 700: { skill: 700, isJewelSocket: true } },
};

const RUBY = baseReference('Ruby', {
    itemClass: 'Jewel',
    inventoryType: 'passivejewels',
    modDomain: 'Atlas',
});

const { default: Tree } = await import('./tree');

const answers = vi.fn((url: string) =>
    url.includes('references')
        ? { references: { [refKey('base', 'Ruby')]: RUBY } }
        : { mods: {} },
);

beforeEach(() => {
    canvas = {};
    window.localStorage.clear();
    answers.mockClear();
    vi.stubGlobal(
        'fetch',
        vi.fn((url: string) =>
            Promise.resolve(new Response(JSON.stringify(answers(url)))),
        ),
    );
});

afterEach(() => vi.unstubAllGlobals());

test('a saved jewel is opened with the data it names and its edit goes back to the tree', async () => {
    render(
        <Tree
            mode="edit"
            slug="abc"
            initialBuild={{
                className: 'Witch',
                ascendId: null,
                allocated: [700],
                attributeChoices: {},
                weaponSets: {},
                treeVersion: null,
                jewels: {
                    700: {
                        name: 'Ruby',
                        rarity: 'MAGIC',
                        base: 'Ruby',
                        baseType: 'Ruby',
                        mods: [],
                        item: {
                            ...emptyItem(),
                            rarity: 'magic',
                            base: { type: 'base', id: 'Ruby' },
                        },
                    },
                },
            }}
        />,
    );

    await waitFor(() => expect(answers).toHaveBeenCalledTimes(1));
    expect(
        JSON.parse(vi.mocked(fetch).mock.calls[0][1]?.body as string),
    ).toEqual({ refs: [{ type: 'base', id: 'Ruby' }] });

    act(() => canvas.jewelEditing?.onEdit(700));
    fireEvent.click(await screen.findByRole('button', { name: 'Corrupted' }));
    await waitFor(() =>
        expect(
            screen.getByRole<HTMLButtonElement>('button', { name: 'Done' })
                .disabled,
        ).toBe(false),
    );
    fireEvent.click(screen.getByRole('button', { name: 'Done' }));

    expect(canvas.allocation?.jewels?.[700]).toMatchObject({
        name: 'Ruby',
        item: { corrupted: true },
    });

    act(() => canvas.jewelEditing?.onRemove(700));
    expect(canvas.allocation?.jewels).toEqual({});
});

test('a tree without made jewels asks for nothing', () => {
    render(<Tree />);

    expect(fetch).not.toHaveBeenCalled();
});
