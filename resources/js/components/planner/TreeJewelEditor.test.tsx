import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { ModsProvider } from '@/components/planner/ModsContext';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import TreeJewelEditor from '@/components/planner/TreeJewelEditor';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { TREE_JEWEL_SLOT } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

vi.mock('@/lib/tooltipData', () => ({
    tooltipArtUrl: (reference: string) => reference,
    useTooltipData: () => null,
    useStatDescriptions: () => null,
    useBones: () => null,
    useQualityTypes: () => null,
}));

const RUBY = baseReference('Ruby', {
    itemClass: 'Jewel',
    inventoryType: 'passivejewels',
    modDomain: 'Atlas',
});

/** A unique with one rolled mod. */
const RED = {
    type: 'unique',
    id: 'Red Nightmare',
    name: 'Red Nightmare',
    baseType: 'Ruby',
    baseItems: { Ruby: RUBY.item },
    uniqueMods: {
        Red1: {
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: ['(5-10)% increased Fire Damage'],
            rolls: [{ stat: 'fire', min: 5, max: 10 }],
        },
    },
    definition: {
        unique: 'Red Nightmare',
        base: 'Ruby',
        explicits: [{ id: 'Red1' }],
    },
} as unknown as PlanReference;

const TEXT_JEWEL: TreeJewel = {
    name: 'Old Heart',
    rarity: 'RARE',
    baseType: 'Ruby',
    mods: ['A line'],
};

function renderEditor(jewel: TreeJewel | undefined, map: ReferenceMap) {
    const onSave = vi.fn();
    const onClose = vi.fn();

    render(
        <ReferencesProvider map={map}>
            <ModsProvider map={{}}>
                <TreeJewelEditor
                    jewel={jewel}
                    others={[]}
                    slot={TREE_JEWEL_SLOT}
                    onSave={onSave}
                    onClose={onClose}
                />
            </ModsProvider>
        </ReferencesProvider>,
    );

    return { onSave, onClose };
}

test('leaving a pick with an invalid value keeps the jewel the socket held', async () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve(new Response(JSON.stringify({ results: [RED] }))),
        ),
    );
    const { onSave, onClose } = renderEditor(TEXT_JEWEL, {
        [refKey('unique', 'Red Nightmare')]: RED,
    });

    fireEvent.change(screen.getByPlaceholderText(/base or unique/), {
        target: { value: 'red' },
    });
    fireEvent.click(
        await screen.findByRole('button', { name: /Red Nightmare/ }),
    );
    fireEvent.change(screen.getByTitle('Valid range: 5-10'), {
        target: { value: '99' },
    });
    fireEvent.click(screen.getByTitle('Close editor'));

    expect(onClose).toHaveBeenCalled();
    expect(onSave).not.toHaveBeenCalled();
    vi.unstubAllGlobals();
});

test('an edit made before the jewel data loads is not stored', () => {
    const { onSave, onClose } = renderEditor(
        {
            ...TEXT_JEWEL,
            item: {
                ...emptyItem(),
                rarity: 'rare',
                base: { type: 'base', id: 'Ruby' },
            },
        },
        {},
    );

    fireEvent.click(screen.getByRole('button', { name: 'Corrupted' }));

    expect(screen.getByRole('alert').textContent).toContain(
        'has not loaded yet',
    );
    expect(
        screen.getByRole<HTMLButtonElement>('button', { name: 'Done' })
            .disabled,
    ).toBe(true);

    fireEvent.click(screen.getByTitle('Close editor'));

    expect(onClose).toHaveBeenCalled();
    expect(onSave).not.toHaveBeenCalled();
});
