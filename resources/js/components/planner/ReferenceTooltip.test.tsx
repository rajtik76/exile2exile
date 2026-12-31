import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import type { PlanReference } from '@/lib/planReferences';
import ReferenceTooltip, { toolkitTooltip } from './ReferenceTooltip';

let coarsePointer = false;
let tooltipData: TooltipData | null = null;

vi.mock('@/hooks/use-coarse-pointer', () => ({
    useCoarsePointer: () => coarsePointer,
}));

vi.mock('@/lib/tooltipData', async () => ({
    useTooltipData: () => tooltipData,
    tooltipArtUrl: (reference: string) => reference,
}));

vi.mock('@/components/planner/NotableTreeMap', () => ({
    default: ({ skill }: { skill?: number }) => (
        <div data-testid="tree-map">{skill}</div>
    ),
}));

beforeEach(() => {
    coarsePointer = false;
    tooltipData = DATA;
});

const HEADER = { left: 'L', middle: 'M', right: 'R' };

const DATA: TooltipData = {
    colours: {},
    keywords: { Tailwind: { term: 'Tailwind', definition: 'Faster.' } },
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
    anointments: { Ire: { name: 'Diluted Liquid Ire', icon: 'Ire.dds' } },
    images: {},
    strings: {
        Level: 'Level',
        ItemRequirementsLabel: 'Requires: ',
        ItemDisplayStackSize: 'Stack Size',
        JewelItemLimit: 'Limited to',
        ItemDescriptionSoulCore: 'Place into an Augment Socket.',
        SoulCoreCannotBeRemoved: 'Socket-bound',
        ItemDisplayShamanOnly: 'Bonded:',
    },
    frames: {
        Normal: {
            header: HEADER,
            headerDouble: HEADER,
            doubleLine: false,
            separator: 'S',
            colour: '#c8c8c8',
        },
        Currency: {
            header: HEADER,
            headerDouble: HEADER,
            doubleLine: false,
            separator: 'S',
            colour: '#aa9e82',
        },
    },
} as unknown as TooltipData;

function reference(overrides: Partial<PlanReference>): PlanReference {
    return { type: 'notable', id: 'X', name: 'X', ...overrides };
}

test('draws a notable reference from the node the server passes, keyword links, flavour and anointments included', () => {
    const tooltip = toolkitTooltip(
        reference({
            node: {
                skill: 1,
                name: 'Gathering Winds',
                stats: ['Gain Tailwind on Skill use'],
                statsMarkup: ['Gain [Tailwind] on Skill use'],
                flavourText: 'Swift.',
                recipe: ['Ire'],
                isNotable: true,
            },
        }),
        DATA,
    );

    expect(tooltip?.frame).toBe('notable');
    expect(tooltip?.sections[0][0].map((span) => span.keyword)).toContain(
        'Tailwind',
    );
    expect(tooltip?.anointment.map((item) => item.name)).toEqual([
        'Diluted Liquid Ire',
    ]);
});

test('a keystone node draws the keystone header', () => {
    const tooltip = toolkitTooltip(
        reference({
            node: { skill: 1, name: 'K', stats: [], isKeystone: true },
        }),
        DATA,
    );

    expect(tooltip?.frame).toBe('keystone');
});

const RUNE = reference({
    type: 'rune',
    name: 'Lesser Desert Rune',
    augment: {
        name: 'Lesser Desert Rune',
        levelRequirement: null,
        effects: ['Armour: +10% to Fire Resistance'],
        bonded: ['Armour: +20 to maximum Life'],
        type: 'Rune',
        limit: null,
        stackSize: 10,
        description: null,
        flavourText: null,
        socketBound: false,
    },
});

/** Every line of a tooltip as plain text. */
function lines(tooltip: ReturnType<typeof toolkitTooltip>): string[] {
    return (tooltip?.sections ?? []).flatMap((section) =>
        section.map((line) => line.map((span) => span.text).join('')),
    );
}

test('draws a rune from its augment entry with its bonded effects', () => {
    const text = lines(toolkitTooltip(RUNE, DATA));

    expect(text).toContain('Stack Size: 1/10');
    expect(text).toContain('Bonded: Armour: +20 to maximum Life');
});

test('draws a socketed rune as an item shows it: no stack size, no bonded effects', () => {
    const text = lines(toolkitTooltip(RUNE, DATA, true));

    expect(text).toContain('Armour: +10% to Fire Resistance');
    expect(text).not.toContain('Stack Size: 1/10');
    expect(text).not.toContain('Bonded: Armour: +20 to maximum Life');
});

test('builds none for a reference without its toolkit data', () => {
    expect(toolkitTooltip(reference({ type: 'rune' }), DATA)).toBeNull();
    expect(toolkitTooltip(reference({ type: 'gem' }), DATA)).toBeNull();
    expect(toolkitTooltip(reference({ type: 'notable' }), DATA)).toBeNull();
});

const NOTABLE = reference({
    name: 'Gathering Winds',
    node: {
        skill: 1,
        name: 'Gathering Winds',
        stats: ['Gain Tailwind'],
        isNotable: true,
    },
});

/** The card the trigger's tooltip renders into (portalled to the body). */
function card(): HTMLElement | null {
    const title = screen.queryByText('Gathering Winds', {
        selector: '.poe2-tooltip__title *',
    });

    return (title?.closest('.fixed') as HTMLElement | null) ?? null;
}

test('Alt holds the tooltip after the pointer leaves the trigger and lets the pointer onto it', () => {
    render(
        <ReferenceTooltip reference={NOTABLE}>
            <span>chip</span>
        </ReferenceTooltip>,
    );

    const trigger = screen.getByText('chip').parentElement!;

    fireEvent.mouseEnter(trigger, { clientX: 10, clientY: 10 });
    expect(card()?.className).toContain('pointer-events-none');

    fireEvent.keyDown(window, { key: 'Alt' });
    fireEvent.mouseLeave(trigger);

    expect(card()?.className).toContain('pointer-events-auto');

    fireEvent.keyUp(window, { key: 'Alt' });

    expect(card()).toBeNull();
});

test('a click inside the tooltip, its pin included, never reaches a clickable host', () => {
    const hostClick = vi.fn();

    render(
        <div onClick={hostClick}>
            <ReferenceTooltip reference={NOTABLE}>
                <span>chip</span>
            </ReferenceTooltip>
        </div>,
    );

    fireEvent.mouseEnter(screen.getByText('chip').parentElement!, {
        clientX: 10,
        clientY: 10,
    });
    fireEvent.click(screen.getByRole('button', { name: 'Pin' }));

    expect(hostClick).not.toHaveBeenCalled();

    fireEvent.click(screen.getByText('chip'));

    expect(hostClick).toHaveBeenCalledTimes(1);
});

test('a tap pins the tooltip on a touch screen until a tap outside it', () => {
    coarsePointer = true;

    render(
        <>
            <ReferenceTooltip reference={NOTABLE}>
                <span>chip</span>
            </ReferenceTooltip>
            <button type="button">elsewhere</button>
        </>,
    );

    const trigger = screen.getByText('chip').parentElement!;

    fireEvent.focus(trigger);
    fireEvent.click(trigger);
    fireEvent.blur(trigger);

    expect(card()?.className).toContain('pointer-events-auto');

    // A tap on the tooltip (a tab, a link) reaches the trigger through React's
    // portal bubbling; it must not count as a second tap on the trigger.
    fireEvent.pointerDown(card()!);
    fireEvent.click(card()!);
    expect(card()).not.toBeNull();

    fireEvent.pointerDown(screen.getByText('elsewhere'));
    expect(card()).toBeNull();
});

test('a second tap on the trigger closes the pinned tooltip', () => {
    coarsePointer = true;

    render(
        <ReferenceTooltip reference={NOTABLE}>
            <span>chip</span>
        </ReferenceTooltip>,
    );

    const trigger = screen.getByText('chip').parentElement!;

    fireEvent.focus(trigger);
    fireEvent.click(trigger);
    fireEvent.click(trigger);

    expect(card()).toBeNull();
});

test('shows nothing before the tooltip data is in, and one the toolkit cannot build in the same frame', () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {});
    tooltipData = null;

    const { rerender } = render(
        <ReferenceTooltip reference={NOTABLE}>
            <span>chip</span>
        </ReferenceTooltip>,
    );

    fireEvent.mouseEnter(screen.getByText('chip').parentElement!, {
        clientX: 10,
        clientY: 10,
    });

    expect(screen.queryByText('Gathering Winds')).toBeNull();

    // A gem whose data lacks what tooltip-core reads (an older era's) throws.
    tooltipData = DATA;
    rerender(
        <ReferenceTooltip
            reference={reference({
                type: 'gem',
                name: 'Old Gem',
                tooltip: 'Strikes twice',
                gem: { name: 'Old Gem' } as never,
            })}
        >
            <span>chip</span>
        </ReferenceTooltip>,
    );

    const tooltip = document.querySelector('.game-tooltip');

    expect(tooltip?.textContent).toContain('Old Gem');
    expect(tooltip?.textContent).toContain('Strikes twice');
    expect(error).toHaveBeenCalled();
    error.mockRestore();
});

test('Alt holds only the tooltip that was open when it went down', () => {
    render(
        <>
            <ReferenceTooltip reference={NOTABLE}>
                <span>first</span>
            </ReferenceTooltip>
            <ReferenceTooltip
                reference={reference({
                    name: 'Other',
                    node: {
                        skill: 1,
                        name: 'Other',
                        stats: [],
                        isNotable: true,
                    },
                })}
            >
                <span>second</span>
            </ReferenceTooltip>
        </>,
    );

    const first = screen.getByText('first').parentElement!;
    const second = screen.getByText('second').parentElement!;

    fireEvent.mouseEnter(first, { clientX: 10, clientY: 10 });
    fireEvent.keyDown(window, { key: 'Alt' });
    fireEvent.mouseLeave(first);

    // The pointer crosses the second chip on its way to the held tooltip.
    fireEvent.mouseEnter(second, { clientX: 30, clientY: 30 });
    fireEvent.mouseLeave(second);

    expect(card()).not.toBeNull();
    expect(
        screen.queryByText('Other', { selector: '.poe2-tooltip__title *' }),
    ).toBeNull();
});

test('draws a base reference as its item, its implicits from their mods', () => {
    const tooltip = toolkitTooltip(
        reference({
            type: 'base',
            name: 'Ruby Ring',
            item: {
                name: 'Ruby Ring',
                rarity: 'normal',
                classLabel: 'Ring',
                req: { str: 0, dex: 0, int: 0 },
                armour: null,
                weapon: null,
                spirit: 0,
                dropLevel: 8,
                flavourText: null,
                implicits: ['FireResistImplicitRing1'],
            },
            implicitMods: {
                FireResistImplicitRing1: {
                    name: null,
                    generationType: 'Unique',
                    level: 1,
                    stats: ['+(20-30)% to Fire Resistance'],
                    rolls: [
                        {
                            stat: 'base_fire_damage_resistance_%',
                            min: 20,
                            max: 30,
                        },
                    ],
                },
            },
        }),
        DATA,
    );

    expect(tooltip?.frame).toBe('item');
    expect(lines(tooltip)).toContain('+(20-30)% to Fire Resistance');
});

test('points the tree map at the node a notable sits on, not at its name', () => {
    render(
        <ReferenceTooltip
            reference={reference({
                name: 'Raw Destruction',
                category: 'Notable',
                skill: 51184,
            })}
        >
            <span>chip</span>
        </ReferenceTooltip>,
    );

    fireEvent.mouseMove(screen.getByText('chip'), { clientX: 5, clientY: 5 });

    expect(screen.getByTestId('tree-map').textContent).toBe('51184');
});
