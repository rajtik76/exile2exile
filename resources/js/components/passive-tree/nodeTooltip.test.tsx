import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import type { JewelInfo, TreeNode } from '@poe2-toolkit/tree-core';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { NodeTooltip } from './nodeTooltip';
import type { PassiveInput } from './nodeTooltip';

const NODE = {
    skill: 101,
    name: 'Heavy Buffer',
    stats: ['10% increased Armour', '+20 to Strength'],
    flavourText: 'Stand fast.',
} as unknown as TreeNode;

const HEADER = { left: 'L', middle: 'M', right: 'R' };

const TOOLTIP_DATA: TooltipData = {
    colours: {
        skillpopuptitle: '#f9e6ca',
        magic: '#8888ff',
        unique: '#af6025',
    },
    keywords: {
        Jewel: { term: 'Jewel', definition: 'A socketable item.' },
        Hit: { term: 'Hit', definition: 'Direct damage.' },
    },
    art: {
        passive: {
            headers: {
                normal: HEADER,
                notable: HEADER,
                keystone: HEADER,
                jewel: HEADER,
            },
        },
        pin: { pin: 'P', close: 'C', background: 'B' },
    },
    anointments: {
        Ire: {
            name: 'Diluted Liquid Ire',
            icon: 'Art/2DItems/Currency/DistilledEmotions/DilutedDistilledIre.dds',
        },
    },
} as unknown as TooltipData;

const passiveOf = (node: TreeNode): PassiveInput => ({
    kind: 'node',
    id: node.skill,
    tree: { nodes: { [node.skill]: node } },
});

const POINTER = { x: 40, y: 40 };

test('renders the node title, stat lines and flavour text', function () {
    render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated={false}
        />,
    );

    expect(screen.getByText('Heavy Buffer')).toBeTruthy();
    expect(screen.getByText('10% increased Armour')).toBeTruthy();
    expect(screen.getByText('Stand fast.')).toBeTruthy();
    expect(screen.queryByText('Allocated')).toBeNull();
});

test('marks an allocated node', function () {
    render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
        />,
    );

    expect(screen.getByText('Allocated')).toBeTruthy();
});

test('only a picker tooltip takes the pointer', function () {
    const { container, rerender } = render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
        />,
    );

    expect(container.firstElementChild?.className).toContain(
        'pointer-events-none',
    );

    rerender(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
            anchor={{ x: 100, y: 100 }}
            pick={{
                kind: 'attribute',
                onPick: vi.fn(),
                onClear: vi.fn(),
            }}
        />,
    );

    expect(container.firstElementChild?.className).toContain(
        'pointer-events-auto',
    );
});

test('a held tooltip takes the pointer and pins from its corner button', function () {
    const toggle = vi.fn();
    const { container } = render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated={false}
            pin={{
                frozen: true,
                pinned: false,
                held: true,
                toggle,
                unpin: vi.fn(),
            }}
        />,
    );

    expect(container.firstElementChild?.className).toContain(
        'pointer-events-auto',
    );

    fireEvent.click(screen.getByRole('button'));
    expect(toggle).toHaveBeenCalledTimes(1);
});

test("a tap tooltip's links open their popups and only its button edits the build", function () {
    const onAction = vi.fn();

    render(
        <NodeTooltip
            passive={passiveOf({
                skill: 9,
                name: 'Jewel Socket',
                nameMarkup: '[Jewel] Socket',
                stats: ['Hits deal more'],
                statsMarkup: ['[Hit|Hits] deal more'],
            } as unknown as TreeNode)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated={false}
            anchor={{ x: 100, y: 100 }}
            tapped
            action={{ label: 'Allocate', onAction }}
        />,
    );

    // A tap focuses the link (jsdom's click alone does not), which opens it.
    const jewelLink = screen.getByText('Jewel');

    fireEvent.focus(jewelLink.closest('.poe2-tooltip__keyword')!);
    fireEvent.click(jewelLink);
    expect(screen.getByText('A socketable item.')).toBeTruthy();

    fireEvent.click(screen.getByText('Socket'));
    fireEvent.click(screen.getByText('deal more'));
    expect(onAction).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Allocate' }));
    expect(onAction).toHaveBeenCalledTimes(1);
});

test('without tooltip data a picker still shows', function () {
    const onClear = vi.fn();

    render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={null}
            pointer={POINTER}
            stage={null}
            allocated
            anchor={{ x: 100, y: 100 }}
            pick={{ kind: 'attribute', onPick: vi.fn(), onClear }}
        />,
    );

    expect(screen.queryByText('Heavy Buffer')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Clear path' }));
    expect(onClear).toHaveBeenCalledTimes(1);
});

test('the attribute picker offers every choice and clears the path', function () {
    const onPick = vi.fn();
    const onClear = vi.fn();

    render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
            anchor={{ x: 100, y: 100 }}
            pick={{ kind: 'attribute', value: 'dex', onPick, onClear }}
        />,
    );

    // All four choices plus the clear-path action; "Allocated" yields to the picker.
    for (const name of ['Any', 'Strength', 'Dexterity', 'Intelligence']) {
        expect(screen.getByRole('button', { name })).toBeTruthy();
    }

    expect(screen.queryByText('Allocated')).toBeNull();
    expect(
        screen
            .getByRole('button', { name: 'Dexterity' })
            .getAttribute('aria-pressed'),
    ).toBe('true');
    expect(
        screen
            .getByRole('button', { name: 'Any' })
            .getAttribute('aria-pressed'),
    ).toBe('false');

    fireEvent.click(screen.getByRole('button', { name: 'Strength' }));
    expect(onPick).toHaveBeenCalledWith('str');

    fireEvent.click(screen.getByRole('button', { name: 'Clear path' }));
    expect(onClear).toHaveBeenCalledTimes(1);
});

test('the attribute picker offers what a passive opens, in place of the attribute', function () {
    const onPickOpened = vi.fn();

    render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
            anchor={{ x: 100, y: 100 }}
            pick={{
                kind: 'attribute',
                opened: [
                    { id: 46793, name: 'Damage' },
                    { id: 44242, name: 'Defences' },
                ],
                openedValue: 44242,
                onPick: vi.fn(),
                onPickOpened,
                onClear: vi.fn(),
            }}
        />,
    );

    const pressed = screen
        .getAllByRole('button', { pressed: true })
        .map((button) => button.getAttribute('aria-label'));

    expect(pressed).toEqual(['Defences']);

    fireEvent.click(screen.getByRole('button', { name: 'Damage' }));
    expect(onPickOpened).toHaveBeenCalledWith(46793);
});

test('a variant picker lists every effect, marks the current one and picks by effect id', function () {
    const onPick = vi.fn();

    render(
        <NodeTooltip
            passive={passiveOf(NODE)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
            anchor={{ x: 100, y: 100 }}
            pick={{
                kind: 'variant',
                options: [
                    { id: 12795, name: 'Path of the Sorceress' },
                    { id: 57253, name: 'Path of the Warrior' },
                ],
                value: 57253,
                onPick,
                onClear: vi.fn(),
            }}
        />,
    );

    expect(
        screen
            .getByRole('button', { name: 'Path of the Warrior' })
            .getAttribute('aria-pressed'),
    ).toBe('true');

    fireEvent.click(
        screen.getByRole('button', { name: 'Path of the Sorceress' }),
    );
    expect(onPick).toHaveBeenCalledWith(12795);
});

test('a socketed jewel shows its name, base and mod lines', function () {
    const jewel: JewelInfo = {
        name: 'Rift Prism',
        baseType: 'Ruby Jewel',
        rarity: 'RARE',
        icon: null,
        mods: ['8% increased Fire Damage'],
    } as unknown as JewelInfo;

    render(
        <NodeTooltip
            passive={passiveOf({
                skill: 9,
                name: 'Jewel Socket',
                stats: [],
            } as unknown as TreeNode)}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated
            jewel={jewel}
        />,
    );

    expect(screen.getByText('Rift Prism')).toBeTruthy();
    expect(screen.getByText('Ruby Jewel')).toBeTruthy();
    expect(screen.getByText('% increased Fire Damage')).toBeTruthy();
});

test("shows a notable's anointment items as icons named on hover", function () {
    render(
        <NodeTooltip
            passive={passiveOf({ ...NODE, recipe: ['Ire'] })}
            tooltipData={TOOLTIP_DATA}
            pointer={POINTER}
            stage={null}
            allocated={false}
        />,
    );

    const icon = screen.getByTitle('Diluted Liquid Ire');

    expect(icon.getAttribute('src')).toContain(
        '/icons/poe2/Art/2DItems/Currency/DistilledEmotions/DilutedDistilledIre.png',
    );
    expect(screen.queryByText(/Anointment/)).toBeNull();
});
