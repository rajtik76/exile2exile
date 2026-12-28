import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import {
    baseReference,
    PAPERDOLL_LAYOUT,
} from '@/components/planner/paperdollLayout.fixture';
import PlannerEquipment from '@/components/planner/PlannerEquipment';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

/** What the panel's load gives: the fixture, unless a test makes it fail. */
const paperdollLayout = vi.hoisted(() =>
    vi.fn<() => { data: unknown; failed: boolean }>(),
);

vi.mock('@/lib/tooltipData', async () => {
    const fixture = await import('@/components/build/itemTooltipData.fixture');

    return {
        useTooltipData: () => fixture.ITEM_TOOLTIP_DATA,
        useStatDescriptions: () => fixture.NO_STAT_DESCRIPTIONS,
        useModLadders: () => null,
        useBones: () => null,
        useQualityTypes: () => null,
        usePaperdollLayout: () => paperdollLayout(),
        tooltipArtUrl: (reference: string) => reference,
    };
});

beforeEach(() => {
    paperdollLayout.mockReturnValue({
        data: PAPERDOLL_LAYOUT,
        failed: false,
    });
});

const references: ReferenceMap = Object.fromEntries(
    [
        baseReference('Test Cuirass', {
            itemClass: 'Body Armour',
            inventoryType: 'BodyArmour',
            classFlags: ['ARMOUR'],
            maxSockets: 2,
            socketCap: 4,
            height: 3,
        }),
        baseReference('Test Maul', {
            itemClass: 'Two Hand Mace',
            inventoryType: 'Weapon',
            classFlags: ['WEAPON'],
            twoHanded: true,
            height: 4,
        }),
        baseReference('Test Sword', {
            itemClass: 'One Hand Sword',
            inventoryType: 'Weapon',
            classFlags: ['WEAPON', 'ONE_HAND'],
            height: 3,
        }),
        baseReference('Test Shield', {
            itemClass: 'Shield',
            inventoryType: 'Offhand',
            classFlags: ['ARMOUR'],
            height: 3,
        }),
        baseReference('Test Quiver', {
            itemClass: 'Quiver',
            inventoryType: 'Offhand',
            classFlags: [],
            height: 3,
        }),
        baseReference('Test Ring', {
            itemClass: 'Ring',
            inventoryType: 'Ring',
            classFlags: ['JEWELLERY'],
            width: 1,
            height: 1,
            maxSockets: 0,
            socketCap: 0,
        }),
        baseReference('Test Charm', {
            itemClass: 'UtilityFlask',
            inventoryType: 'Flask',
            classFlags: ['FLASK'],
            width: 1,
            height: 1,
            rarities: ['normal', 'magic', 'unique'],
        }),
    ].map((reference) => [refKey('base', reference.id), reference]),
);

/** A planned item of a base above, rare by default. */
function item(base: string, overrides: Partial<ItemPlan> = {}): ItemPlan {
    return {
        rarity: 'rare',
        base: { type: 'base', id: base },
        name: '',
        corrupted: false,
        itemLevel: null,
        props: { quality: 0, armour: 0, evasion: 0, energyShield: 0, block: 0 },
        stats: [],
        uniqueMods: [],
        sockets: [],
        priority: null,
        ...overrides,
    };
}

function doll(
    props: Partial<React.ComponentProps<typeof PlannerEquipment>> = {},
) {
    return render(
        <ReferencesProvider map={references}>
            <PlannerEquipment editable={false} slots={{}} {...props} />
        </ReferencesProvider>,
    );
}

test('a planned item is drawn in its slot with its art', () => {
    const { container } = doll({ slots: { body: item('Test Cuirass') } });

    const body = container.querySelector('[data-slot="BodyArmour1"]');

    expect(body?.querySelector('img')?.getAttribute('src')).toBe(
        '/icons/poe2/Test Cuirass.png',
    );
    expect(screen.getByRole('button', { name: 'Test Cuirass' })).toBeTruthy();
});

test('an empty slot opens its editor', () => {
    doll({ editable: true, onChange: () => {} });

    fireEvent.click(screen.getByRole('button', { name: 'Helm1' }));

    expect(screen.getByRole('heading', { name: 'Helmet' })).toBeTruthy();
});

test('a read-only doll offers no empty slot to fill', () => {
    doll();

    expect(screen.queryByRole('button', { name: 'Helm1' })).toBeNull();
});

test('an off-hand beside a two-handed weapon is not drawn, and the doll says why', () => {
    doll({
        slots: { weapon1: item('Test Maul'), weapon2: item('Test Shield') },
    });

    expect(screen.queryByRole('button', { name: 'Test Shield' })).toBeNull();
    expect(
        screen.getByText(/the main hand holds a two-handed weapon/),
    ).toBeTruthy();
});

test("Giant's Blood lets an off-hand beside a two-handed mace", () => {
    doll({
        slots: { weapon1: item('Test Maul'), weapon2: item('Test Shield') },
        offHandRules: ['giantsBlood'],
    });

    expect(screen.getByRole('button', { name: 'Test Shield' })).toBeTruthy();
});

test('a blocked off-hand slot opens no editor', () => {
    doll({
        editable: true,
        onChange: () => {},
        slots: { weapon1: item('Test Maul') },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Offhand1' }));

    expect(screen.queryByRole('heading', { name: 'Off-hand' })).toBeNull();
});

test('a charm no slot is open for is listed as not shown', () => {
    doll({ slots: { charm1: item('Test Charm', { rarity: 'magic' }) } });

    expect(screen.queryByRole('button', { name: 'Test Charm' })).toBeNull();
    expect(
        screen.getByText(/nothing equipped or allocated opens this charm slot/),
    ).toBeTruthy();
});

test("the tree's charm slot takes a charm without a belt", () => {
    doll({
        slots: { charm1: item('Test Charm', { rarity: 'magic' }) },
        charmSlots: 1,
    });

    expect(screen.getByRole('button', { name: 'Test Charm' })).toBeTruthy();
});

test('a weapon set tab shows that set in the weapon slots', () => {
    doll({
        slots: {
            weapon1: item('Test Maul'),
            weapon1swap: item('Test Sword'),
        },
    });

    expect(screen.queryByRole('button', { name: 'Test Sword' })).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Weapon set 2' }));

    expect(screen.getByRole('button', { name: 'Test Sword' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Test Maul' })).toBeNull();
});

test('the third weapon set is offered once the tree grants it, or while it holds an item', () => {
    const { unmount } = doll();

    expect(screen.queryByRole('button', { name: 'Weapon set 3' })).toBeNull();
    unmount();

    doll({ thirdWeaponSet: true });
    expect(screen.getByRole('button', { name: 'Weapon set 3' })).toBeTruthy();
});

test('a planned third-set weapon keeps its set without the tree grant', () => {
    doll({ slots: { weapon1set3: item('Test Sword') } });

    fireEvent.click(screen.getByRole('button', { name: 'Weapon set 3' }));

    expect(screen.getByRole('button', { name: 'Test Sword' })).toBeTruthy();
});

test('the third ring slot shows once the tree grants it, or while it holds a ring', () => {
    const { container, unmount } = doll();

    expect(container.querySelector('[data-slot="Ring3"]')).toBeNull();
    unmount();

    const granted = doll({ thirdRing: true });
    expect(granted.container.querySelector('[data-slot="Ring3"]')).toBeTruthy();
    granted.unmount();

    doll({ slots: { ring3: item('Test Ring') } });
    expect(screen.getByRole('button', { name: 'Test Ring' })).toBeTruthy();
});

test('a chase-order item hovered highlights its slot on the doll', () => {
    const { container } = doll({
        slots: { body: item('Test Cuirass', { priority: 1 }) },
    });

    expect(container.querySelector('.poe2-paperdoll-highlight')).toBeNull();

    fireEvent.mouseEnter(
        screen
            .getByText('Chase order')
            .nextElementSibling!.querySelector('div')!,
    );

    expect(container.querySelector('.poe2-paperdoll-highlight')).toBeTruthy();
});

test("an item's clear button empties its slot", () => {
    const onChange = vi.fn();

    doll({
        editable: true,
        onChange,
        slots: { body: item('Test Cuirass'), helmet: item('Test Cuirass') },
    });

    fireEvent.click(screen.getAllByTitle('Clear slot')[0]);

    expect(onChange).toHaveBeenCalledTimes(1);
    expect(Object.keys(onChange.mock.calls[0][0])).toHaveLength(1);
});

test('the editor refuses to close on an illegal item', () => {
    doll({
        editable: true,
        onChange: () => {},
        // An uncorrupted body armour takes its two sockets and an Exceptional base's one.
        slots: {
            body: item('Test Cuirass', {
                sockets: Array.from({ length: 5 }, () => null),
            }),
        },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Test Cuirass' }));

    expect(
        screen.getByText('This item holds at most 3 rune sockets.'),
    ).toBeTruthy();

    const done = screen.getByText('Done').closest('button');
    expect(done?.disabled).toBe(true);
});

test('the editor closes on a legal item', () => {
    doll({
        editable: true,
        onChange: () => {},
        slots: { body: item('Test Cuirass') },
    });

    fireEvent.click(screen.getByRole('button', { name: 'Test Cuirass' }));
    expect(screen.getByText('Properties')).toBeTruthy();

    fireEvent.click(screen.getByText('Done'));
    expect(screen.queryByText('Properties')).toBeNull();
});

test('a unique whose base is not known yet is listed as not shown', () => {
    render(
        <ReferencesProvider
            map={{
                ...references,
                [refKey('unique', 'Windripper')]: {
                    type: 'unique',
                    id: 'Windripper',
                    name: 'Windripper',
                    baseType: null,
                },
            }}
        >
            <PlannerEquipment
                editable={false}
                slots={{
                    weapon1: item('Test Sword', {
                        rarity: 'unique',
                        base: { type: 'unique', id: 'Windripper' },
                    }),
                }}
            />
        </ReferencesProvider>,
    );

    expect(
        screen.getByText('Weapon is not shown: its base is not known yet.'),
    ).toBeTruthy();
});

test('a panel that cannot load says so instead of loading for ever', () => {
    paperdollLayout.mockReturnValue({ data: null, failed: true });

    doll({ slots: { body: item('Test Cuirass') } });

    expect(screen.getByRole('alert').textContent).toContain(
        'The equipment panel could not load.',
    );
});

test("an off-hand the main hand's weapon does not take is listed as not shown", () => {
    doll({
        slots: { weapon1: item('Test Sword'), weapon2: item('Test Quiver') },
    });

    expect(screen.queryByRole('button', { name: 'Test Quiver' })).toBeNull();
    expect(
        screen.getByText(/it does not go beside the main hand's weapon/),
    ).toBeTruthy();
});

test('an item that cannot be drawn leaves the others on the doll', () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() => Promise.resolve(new Response())),
    );
    vi.spyOn(console, 'error').mockImplementation(() => {});

    const { container } = doll({
        slots: {
            body: item('Test Cuirass'),
            ring1: item('Test Ring', {
                stats: null as unknown as ItemPlan['stats'],
            }),
        },
    });

    expect(
        container.querySelector('[data-slot="BodyArmour1"] img'),
    ).toBeTruthy();
    expect(container.querySelector('[data-slot="Ring1"] img')).toBeNull();
    expect(
        screen.getByText(/is not shown: it could not be drawn/),
    ).toBeTruthy();
    expect(fetch).toHaveBeenCalledTimes(1);

    vi.restoreAllMocks();
    vi.unstubAllGlobals();
});
