import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import { jewelAsItem } from '@/components/planner/equipment/itemEdits';
import SlotEditor from '@/components/planner/equipment/SlotEditor';
import { ModsProvider } from '@/components/planner/ModsContext';
import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import { EQUIPMENT_SLOTS, JEWEL_SLOT } from '@/types/planner';
import type { ItemPlan } from '@/types/planner';

/** A corruption's mod that goes on the items of a tag. */
const corruption = vi.hoisted(() => (line: string, tag: string) => ({
    name: null,
    generationType: 'Corrupted',
    domain: 'Item',
    group: null,
    tier: null,
    level: 1,
    stats: [line],
    rolls: [{ stat: 'stat', min: 20, max: 30 }],
    spawnWeights: [
        { tag, weight: 1 },
        ...(tag === 'default' ? [] : [{ tag: 'default', weight: 0 }]),
    ],
}));

vi.mock('@/lib/tooltipData', async (original) => ({
    ...(await original<object>()),
    loadCorruptions: () =>
        Promise.resolve({
            CorruptionLife: corruption('+(20-30) to maximum Life', 'default'),
            CorruptionBootsOnly: corruption('+(5-9)% Boot Speed', 'boots'),
        }),
    loadInstilledPassives: () =>
        Promise.resolve([{ skill: 11184, name: 'Beef', stats: ['Beefy'] }]),
    useBones: () => null,
    useQualityTypes: () => ({
        JewelleryQualityMana: {
            name: 'Quality (Mana Modifiers)',
            catalyst: 'Neural Catalyst',
            // A body armour takes none in the game: the editor asks the data alone.
            itemClasses: ['Body Armour'],
            tags: ['mana'],
            implicits: true,
            explicits: true,
        },
    }),
}));

const fetchReferences = vi.hoisted(() => vi.fn());

vi.mock('@/lib/resolveReferences', () => ({ fetchReferences }));

const slot = EQUIPMENT_SLOTS.find((s) => s.key === 'body')!;

const VEST = baseReference('Strider Vest', {
    itemClass: 'Body Armour',
    inventoryType: 'BodyArmour',
    modDomain: 'Item',
}).item!;

const lifeMod = (id: string, min: number, max: number) => ({
    [id]: {
        name: null,
        generationType: 'Unique',
        level: 1,
        stats: [`+(${min}-${max}) to maximum Life`],
        rolls: [{ stat: 'base_maximum_life', min, max }],
    },
});

const references: ReferenceMap = {
    [refKey('unique', 'Constricting Command')]: {
        type: 'unique',
        id: 'Constricting Command',
        name: 'Constricting Command',
        category: 'Unique Body Armour',
        implicits: [],
        baseType: 'Strider Vest',
        item: VEST,
        baseItems: { 'Strider Vest': VEST },
        uniqueItem: null,
        definition: {
            unique: 'Constricting Command',
            base: 'Strider Vest',
            explicits: [{ id: 'UniqueIncreasedLife1' }],
        },
        uniqueMods: lifeMod('UniqueIncreasedLife1', 80, 120),
    },
    [refKey('unique', 'Guiding Palm')]: {
        type: 'unique',
        id: 'Guiding Palm',
        name: 'Guiding Palm',
        category: 'Unique Body Armour',
        implicits: [],
        baseType: 'Strider Vest',
        item: VEST,
        baseItems: { 'Strider Vest': VEST },
        uniqueItem: null,
        definition: {
            unique: 'Guiding Palm',
            base: 'Strider Vest',
            explicits: [
                { id: 'UniqueLifeFire1', when: { variant: ['1'] } },
                { id: 'UniqueLifeCold1', when: { variant: ['2'] } },
            ],
            choices: [
                {
                    id: 'variant',
                    label: 'Variant',
                    options: [
                        { id: '1', label: 'Fire' },
                        { id: '2', label: 'Cold' },
                    ],
                },
            ],
        },
        uniqueMods: {
            ...lifeMod('UniqueLifeFire1', 1, 20),
            ...lifeMod('UniqueLifeCold1', 30, 40),
        },
    },
    [refKey('enchant', 'GrantedPassive')]: {
        type: 'enchant',
        id: 'GrantedPassive',
        name: '',
        enchant: {
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: [],
            rolls: [{ stat: 'mod_granted_passive_hash', min: 0, max: 0 }],
        },
    },
    [refKey('passive', '11184')]: {
        type: 'passive',
        id: '11184',
        name: 'Beef',
    },
    [refKey('base', 'Strider Vest')]: {
        type: 'base',
        id: 'Strider Vest',
        name: 'Strider Vest',
        category: 'Body Armour',
        implicits: [],
        armour: {
            armour: 0,
            evasion: 366,
            energyShield: 0,
            ward: 0,
            block: 0,
        },
    },
    [refKey('base', 'Makeshift Crossbow')]: {
        type: 'base',
        id: 'Makeshift Crossbow',
        name: 'Makeshift Crossbow',
        category: 'Crossbow',
        implicits: [],
        weapon: {
            damageMin: 7,
            damageMax: 12,
            critical: 500,
            attackTime: 625,
            rangeMax: 120,
            reloadTime: 800,
        },
        spirit: 0,
        item: {
            name: 'Test Weapon',
            rarity: 'normal',
            req: { str: 0, dex: 0, int: 0 },
            armour: null,
            weapon: {
                damageMin: 7,
                damageMax: 12,
                critical: 500,
                attackTime: 625,
                reloadTime: 800,
            },
            spirit: 0,
            dropLevel: 1,
            flavourText: null,
        },
    },
};

/** A base only ever normal, with one implicit that rolls: a Transcendent limb. */
const LIMB = baseReference('Sturdy Leg', {
    itemClass: 'IncursionLeg',
    inventoryType: 'IncursionLeg',
    rarities: [],
    maxQuality: 0,
    qualityCap: 0,
    maxSockets: 0,
    socketCap: 0,
});
references[refKey('base', 'Sturdy Leg')] = {
    ...LIMB,
    implicits: ['(15-25)% increased Stun Threshold'],
    item: { ...LIMB.item!, implicits: ['IncursionLeg3'] },
    implicitMods: {
        IncursionLeg3: {
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: ['(15-25)% increased Stun Threshold'],
            rolls: [{ stat: 'stun_threshold_+%', min: 15, max: 25 }],
        },
    },
};

function itemWith(overrides: Partial<ItemPlan> = {}): ItemPlan {
    return {
        rarity: 'unique',
        base: { type: 'unique', id: 'Constricting Command' },
        name: '',
        corrupted: false,
        itemLevel: null,
        props: { quality: 0, armour: 0, evasion: 0, energyShield: 0, block: 0 },
        stats: [],
        uniqueMods: [{ id: 'UniqueIncreasedLife1', values: [100] }],
        sockets: [],
        priority: null,
        ...overrides,
    };
}

function renderEditor(
    item: ItemPlan,
    handlers: {
        onChange?: (item: ItemPlan) => void;
        onClear?: () => void;
        onClose?: () => void;
    } = {},
) {
    return render(
        <ReferencesProvider map={references}>
            <ModsProvider map={{}}>
                <SlotEditor
                    slot={slot}
                    item={item}
                    onChange={handlers.onChange ?? vi.fn()}
                    onClear={handlers.onClear ?? vi.fn()}
                    onClose={handlers.onClose ?? vi.fn()}
                />
            </ModsProvider>
        </ReferencesProvider>,
    );
}

test('Done is enabled and the lock fieldsets are open while every value is valid', () => {
    renderEditor(itemWith());

    expect(screen.getByText('Done').closest('button')?.disabled).toBe(false);

    // Modal portals its content to document.body, not the render container - query
    // there for anything outside the returned `container`.
    for (const fieldset of document.querySelectorAll('fieldset')) {
        expect(fieldset.disabled).toBe(false);
    }
});

test('an invalid unique-mod value disables Done and locks both fieldsets', () => {
    renderEditor(itemWith());

    const input = screen.getByTitle('Valid range: 80-120') as HTMLInputElement;
    fireEvent.change(input, { target: { value: '9' } });
    fireEvent.blur(input);

    expect(screen.getByText('Done').closest('button')?.disabled).toBe(true);

    // jsdom doesn't implement the fieldset-disables-descendants cascade (real browsers
    // do - see the comment on SlotEditor's fieldsets), so this asserts the fieldsets'
    // own `disabled` state - the thing that actually locks Corrupted/Change/sockets/etc.
    const fieldsets = document.querySelectorAll('fieldset');
    expect(fieldsets.length).toBe(2);

    for (const fieldset of fieldsets) {
        expect(fieldset.disabled).toBe(true);
    }

    // The field the author is actively trying to fix must never itself be inside a
    // locked fieldset - that would trap them with no way to correct it.
    expect(input.closest('fieldset')).toBeNull();
    expect(input.disabled).toBe(false);
});

test('Clear slot always works, even with an invalid value pending', () => {
    const onClear = vi.fn();
    renderEditor(itemWith(), { onClear });

    const input = screen.getByTitle('Valid range: 80-120') as HTMLInputElement;
    fireEvent.change(input, { target: { value: '9' } });

    fireEvent.click(screen.getByText('Clear slot'));

    expect(onClear).toHaveBeenCalled();
});

test('closing (✕) with an invalid value on an already-configured item just closes, does not clear', () => {
    const onClose = vi.fn();
    const onClear = vi.fn();
    renderEditor(itemWith(), { onClose, onClear });

    const input = screen.getByTitle('Valid range: 80-120') as HTMLInputElement;
    fireEvent.change(input, { target: { value: '9' } });

    fireEvent.click(screen.getByTitle('Close editor'));

    expect(onClose).toHaveBeenCalled();
    expect(onClear).not.toHaveBeenCalled();
});

test('closing (✕) with an invalid value on a freshly opened empty slot clears instead', () => {
    const onClose = vi.fn();
    const onClear = vi.fn();

    // No base picked yet when this editor session first mounted - `openedEmpty` captures
    // that once, at mount, and keeps it even as `item` is later updated by the parent
    // (exactly what pickBase() does: it flows a new item back down as a prop, it never
    // remounts the editor) - so re-rendering with a base now set must still count as
    // "opened empty" for the purposes of what closing does next.
    const { rerender } = renderEditor(
        itemWith({ base: null, uniqueMods: [] }),
        {
            onClose,
            onClear,
        },
    );

    rerender(
        <ReferencesProvider map={references}>
            <ModsProvider map={{}}>
                <SlotEditor
                    slot={slot}
                    item={itemWith({ uniqueMods: [] })}
                    onChange={vi.fn()}
                    onClear={onClear}
                    onClose={onClose}
                />
            </ModsProvider>
        </ReferencesProvider>,
    );

    const input = screen.getByTitle('Valid range: 80-120') as HTMLInputElement;
    fireEvent.change(input, { target: { value: '9' } });
    fireEvent.blur(input);
    fireEvent.click(screen.getByTitle('Close editor'));

    expect(onClear).toHaveBeenCalled();
    expect(onClose).not.toHaveBeenCalled();
});

test('the editor offers the quality, not the defences the tooltip computes', () => {
    renderEditor(
        itemWith({
            rarity: 'normal',
            base: { type: 'base', id: 'Strider Vest' },
            uniqueMods: [],
        }),
    );

    expect(screen.getByText('Quality')).toBeTruthy();
    expect(screen.queryByText('Evasion')).toBeNull();
    expect(screen.queryByText('Armour')).toBeNull();
    expect(screen.queryByText('Energy Shield')).toBeNull();
});

test('a weapon base shows its derived weapon-stat lines, read-only', () => {
    renderEditor(
        itemWith({
            rarity: 'normal',
            base: { type: 'base', id: 'Makeshift Crossbow' },
            uniqueMods: [],
        }),
    );

    expect(screen.getByText('Physical Damage')).toBeTruthy();
    expect(screen.getByText('7-12')).toBeTruthy();
    expect(screen.getByText('Critical Hit Chance')).toBeTruthy();
    expect(screen.getByText('5.00%')).toBeTruthy();
    expect(screen.getByText('Reload Time')).toBeTruthy();
    expect(screen.getByText('0.80 sec')).toBeTruthy();
});

test('a non-weapon base shows no weapon-stat section', () => {
    renderEditor(
        itemWith({
            rarity: 'normal',
            base: { type: 'base', id: 'Strider Vest' },
            uniqueMods: [],
        }),
    );

    expect(screen.queryByText('Physical Damage')).toBeNull();
    expect(screen.queryByText('Critical Hit Chance')).toBeNull();
});

test('the Item level field commits a clamped item level, and clearing it unsets it', () => {
    const onChange = vi.fn();
    renderEditor(itemWith(), { onChange });

    const input = screen
        .getByText('Item level')
        .closest('label')!
        .querySelector('input') as HTMLInputElement;

    fireEvent.change(input, { target: { value: '82' } });
    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ itemLevel: 82 }),
    );

    // Above the cap the committed value clamps to 100.
    fireEvent.change(input, { target: { value: '250' } });
    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ itemLevel: 100 }),
    );
});

test('clearing the Item level field stores null, not 0', () => {
    const onChange = vi.fn();
    renderEditor(itemWith({ itemLevel: 82 }), { onChange });

    const input = screen
        .getByText('Item level')
        .closest('label')!
        .querySelector('input') as HTMLInputElement;

    fireEvent.change(input, { target: { value: '' } });
    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ itemLevel: null }),
    );
});

afterEach(() => vi.unstubAllGlobals());

test('switching to a pure-evasion base clears a stale Armour value the old base had, immediately - not just at save time', async () => {
    // A defence value the new base doesn't have would otherwise survive as a stale,
    // now-hidden number (propFields gates its input out, so there'd be no way to fix
    // it in the editor) until the next save silently clamps it server-side - pickBase
    // must clear it itself, the moment the base changes, so the editor never shows a
    // wrong value even transiently.
    vi.stubGlobal(
        'fetch',
        vi.fn(() =>
            Promise.resolve({
                ok: true,
                json: () =>
                    Promise.resolve({
                        results: [
                            {
                                type: 'base',
                                id: 'Strider Vest',
                                name: 'Strider Vest',
                                category: 'Body Armour',
                                implicits: [],
                                armour: {
                                    armour: 0,
                                    evasion: 366,
                                    energyShield: 0,
                                    ward: 0,
                                    block: 0,
                                },
                            },
                        ],
                    }),
            } as Response),
        ),
    );

    const onChange = vi.fn();

    renderEditor(
        itemWith({
            rarity: 'normal',
            base: { type: 'base', id: 'Some Hybrid Base' },
            uniqueMods: [],
            props: {
                quality: 0,
                armour: 40,
                evasion: 10,
                energyShield: 0,
                block: 0,
            },
        }),
        { onChange },
    );

    fireEvent.click(screen.getByText('Change'));
    fireEvent.change(screen.getByPlaceholderText(/find a/i), {
        target: { value: 'Strider' },
    });

    const option = await screen.findByText('Strider Vest');
    fireEvent.click(option);

    await waitFor(() => expect(onChange).toHaveBeenCalled());

    const committed = onChange.mock.calls.at(-1)![0] as ItemPlan;

    expect(committed.props).toEqual({
        quality: 0,
        armour: 0,
        evasion: 10,
        energyShield: 0,
        block: 0,
    });
});

test("a unique with choices shows its picked option's mods and switches on a new pick", () => {
    const onChange = vi.fn();

    renderEditor(
        itemWith({
            base: { type: 'unique', id: 'Guiding Palm' },
            picks: { variant: '1' },
            uniqueMods: [{ id: 'UniqueLifeFire1', values: [20] }],
        }),
        { onChange },
    );

    expect(screen.getByTitle('Valid range: 1-20')).toBeTruthy();
    expect(screen.queryByTitle('Valid range: 30-40')).toBeNull();

    fireEvent.change(screen.getByLabelText('Variant'), {
        target: { value: '2' },
    });

    expect(onChange).toHaveBeenCalledWith(
        expect.objectContaining({ picks: { variant: '2' }, uniqueMods: [] }),
    );
});

test('a typed value is stored raw against its mod', () => {
    const onChange = vi.fn();

    renderEditor(itemWith(), { onChange });

    const input = screen.getByTitle('Valid range: 80-120') as HTMLInputElement;

    fireEvent.change(input, { target: { value: '95' } });
    fireEvent.blur(input);

    expect(onChange).toHaveBeenCalledWith(
        expect.objectContaining({
            uniqueMods: [{ id: 'UniqueIncreasedLife1', values: [95] }],
        }),
    );
});

test('Sanctified is offered on a rare item only', () => {
    const vest = { type: 'base' as const, id: 'Strider Vest' };
    const { unmount } = renderEditor(
        itemWith({ rarity: 'rare', base: vest, uniqueMods: [] }),
    );

    expect(screen.queryByText('Sanctified')).not.toBeNull();
    unmount();

    const magic = renderEditor(
        itemWith({ rarity: 'magic', base: vest, uniqueMods: [] }),
    );

    expect(screen.queryByText('Sanctified')).toBeNull();
    magic.unmount();

    renderEditor(itemWith());

    expect(screen.queryByText('Sanctified')).toBeNull();
    expect(screen.queryByText('Corrupted')).not.toBeNull();
});

test('Corrupted is not offered on a base that cannot be, unless it is set', () => {
    const key = refKey('base', 'Makeshift Crossbow');
    const original = references[key];

    references[key] = {
        ...original,
        item: { ...original.item!, canBeCorrupted: false },
    };

    try {
        const crossbow = itemWith({
            rarity: 'rare',
            base: { type: 'base', id: 'Makeshift Crossbow' },
            uniqueMods: [],
        });
        const { unmount } = renderEditor(crossbow);

        expect(screen.queryByText('Corrupted')).toBeNull();
        unmount();
        renderEditor({ ...crossbow, corrupted: true });

        expect(screen.queryByText('Corrupted')).not.toBeNull();
    } finally {
        references[key] = original;
    }
});

test('Twice Corrupted is offered on a corrupted item only, and goes with the corruption', () => {
    const onChange = vi.fn();
    const { unmount } = renderEditor(itemWith(), { onChange });

    expect(screen.queryByText('Twice Corrupted')).toBeNull();
    unmount();

    renderEditor(itemWith({ corrupted: true, twiceCorrupted: true }), {
        onChange,
    });
    fireEvent.click(screen.getByText('Twice Corrupted'));
    expect(onChange.mock.lastCall?.[0]).toMatchObject({ corrupted: true });
    expect(onChange.mock.lastCall?.[0].twiceCorrupted).toBeUndefined();

    fireEvent.click(screen.getByText('Corrupted'));
    expect(onChange.mock.lastCall?.[0].corrupted).toBe(false);
    expect(onChange.mock.lastCall?.[0].twiceCorrupted).toBeUndefined();
});

test('Foil is offered on a unique only, Mirrored on any item', () => {
    const onChange = vi.fn();
    const { unmount } = renderEditor(itemWith(), { onChange });

    fireEvent.click(screen.getByText('Foil'));
    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ foil: true }),
    );
    fireEvent.click(screen.getByText('Mirrored'));
    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ mirrored: true }),
    );
    unmount();

    renderEditor(
        itemWith({
            rarity: 'rare',
            base: { type: 'base', id: 'Strider Vest' },
            uniqueMods: [],
        }),
    );
    expect(screen.queryByText('Foil')).toBeNull();
});

test('a picked catalyst brings its quality with it', () => {
    const onChange = vi.fn();
    renderEditor(itemWith(), { onChange });

    fireEvent.change(screen.getByLabelText('Catalyst'), {
        target: { value: 'JewelleryQualityMana' },
    });

    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
            qualityType: 'JewelleryQualityMana',
            props: expect.objectContaining({ quality: 20 }),
        }),
    );
});

test('an instilled notable shows by its name and can be taken off', () => {
    const onChange = vi.fn();
    renderEditor(
        itemWith({ enchants: [{ id: 'GrantedPassive', values: [11184] }] }),
        { onChange },
    );

    expect(screen.getByText('Allocates Beef')).toBeTruthy();
    fireEvent.click(screen.getByTitle('Remove enchantment'));
    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ enchants: [] }),
    );
});

test('a corrupted item is offered the corruptions that go on it, and no passive it cannot be instilled with', async () => {
    const onChange = vi.fn();
    renderEditor(itemWith({ corrupted: true }), { onChange });

    fireEvent.click(screen.getByText('Add enchantment'));
    fireEvent.click(await screen.findByText('+(20-30) to maximum Life'));

    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
            enchants: [{ id: 'CorruptionLife', values: [20] }],
        }),
    );
    expect(screen.queryByText('+(5-9)% Boot Speed')).toBeNull();
    expect(screen.queryByText('Allocates Beef')).toBeNull();
});

test('an item that is neither corrupted nor instilled takes no enchantment', () => {
    renderEditor(itemWith());

    expect(screen.queryByText('Add enchantment')).toBeNull();
});

test('an emptied quality field, on the way to another number, keeps the catalyst', () => {
    const onChange = vi.fn();
    renderEditor(
        itemWith({
            qualityType: 'JewelleryQualityMana',
            props: {
                quality: 20,
                armour: 0,
                evasion: 0,
                energyShield: 0,
                block: 0,
            },
        }),
        { onChange },
    );

    fireEvent.change(screen.getByLabelText('Quality'), {
        target: { value: '' },
    });

    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ qualityType: 'JewelleryQualityMana' }),
    );
});

test('a jewel in a socket can be corrupted', () => {
    const onChange = vi.fn();
    const ruby = {
        base: { type: 'base' as const, id: 'Ruby' },
        rarity: 'normal' as const,
        stats: [],
    };

    render(
        <ReferencesProvider
            map={{
                [refKey('base', 'Ruby')]: {
                    type: 'base',
                    id: 'Ruby',
                    name: 'Ruby',
                },
            }}
        >
            <ModsProvider map={{}}>
                <SlotEditor
                    slot={JEWEL_SLOT}
                    item={jewelAsItem(ruby)}
                    onChange={onChange}
                    onClear={() => {}}
                    onClose={() => {}}
                />
            </ModsProvider>
        </ReferencesProvider>,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Corrupted' }));

    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({ corrupted: true }),
    );
});

test('a modifier can be marked as fractured', () => {
    const onChange = vi.fn();
    renderEditor(
        itemWith({
            rarity: 'rare',
            base: { type: 'base', id: 'Strider Vest' },
            uniqueMods: [],
            stats: [
                {
                    modId: null,
                    text: 'A line',
                    name: null,
                    type: null,
                    family: null,
                    tier: null,
                    rolls: null,
                    values: [],
                },
            ],
        }),
        { onChange },
    );

    fireEvent.click(screen.getByRole('button', { name: 'Fractured' }));

    expect(onChange.mock.calls[0][0].stats[0]).toMatchObject({
        text: 'A line',
        fractured: true,
    });
});

test('a limb has the value of its implicit to give, and nothing it cannot have', () => {
    const onChange = vi.fn();

    renderEditor(
        itemWith({
            rarity: 'normal',
            base: { type: 'base', id: 'Sturdy Leg' },
            uniqueMods: [],
        }),
        { onChange },
    );

    for (const absent of ['Rare', 'Quality', 'Name', 'Mirrored']) {
        expect(screen.queryByText(absent)).toBeNull();
    }

    expect(screen.queryByText('Add modifier')).toBeNull();
    expect(screen.getByText('Done').closest('button')?.disabled).toBe(false);

    const input = screen.getByTitle('Valid range: 15-25');

    // Never in what a bad value locks: it could not be put right.
    expect(input.closest('fieldset')).toBeNull();

    fireEvent.change(input, { target: { value: '18' } });
    fireEvent.blur(input);

    expect(onChange).toHaveBeenLastCalledWith(
        expect.objectContaining({
            implicits: [{ id: 'IncursionLeg3', values: [18] }],
        }),
    );
});

test('a picked base variant goes on the item as it is once it is loaded', async () => {
    const variants = [
        { id: 'Ring A', label: 'Fire' },
        { id: 'Ring B', label: 'Cold' },
    ];
    const ring = (id: string) => ({
        ...baseReference(id, { itemClass: 'Ring', inventoryType: 'Ring' }),
        variants,
    });
    let load: (loaded: ReferenceMap | null) => void = () => {};
    fetchReferences.mockImplementation(
        () => new Promise((resolve) => (load = resolve)),
    );
    const onChange = vi.fn();
    const item = itemWith({
        rarity: 'rare',
        base: { type: 'base', id: 'Ring A' },
        uniqueMods: [],
    });
    const editor = (current: ItemPlan) => (
        <ReferencesProvider
            map={{ ...references, [refKey('base', 'Ring A')]: ring('Ring A') }}
        >
            <ModsProvider map={{}}>
                <SlotEditor
                    slot={slot}
                    item={current}
                    onChange={onChange}
                    onClear={vi.fn()}
                    onClose={vi.fn()}
                />
            </ModsProvider>
        </ReferencesProvider>
    );
    const { rerender } = render(editor(item));
    const select = screen.getByLabelText<HTMLSelectElement>('Base variant');

    fireEvent.change(select, { target: { value: 'Ring B' } });
    expect(select.disabled).toBe(true);

    rerender(editor({ ...item, name: 'Edited meanwhile' }));
    load({ [refKey('base', 'Ring B')]: ring('Ring B') });

    await waitFor(() =>
        expect(onChange).toHaveBeenCalledWith(
            expect.objectContaining({
                name: 'Edited meanwhile',
                base: { type: 'base', id: 'Ring B' },
            }),
        ),
    );
    expect(select.disabled).toBe(false);
});
