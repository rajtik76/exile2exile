import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import type { PlanReference } from '@/lib/planReferences';
import ReferenceTooltip, { toolkitTooltip } from './ReferenceTooltip';

let coarsePointer = false;

vi.mock('@/hooks/use-coarse-pointer', () => ({
    useCoarsePointer: () => coarsePointer,
}));

vi.mock('@/lib/tooltipData', async () => ({
    useTooltipData: () => DATA,
    tooltipArtUrl: (reference: string) => reference,
}));

vi.mock('@/components/planner/NotableTreeMap', () => ({
    default: () => null,
}));

beforeEach(() => {
    coarsePointer = false;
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
    strings: {},
} as unknown as TooltipData;

function reference(overrides: Partial<PlanReference>): PlanReference {
    return { type: 'notable', id: 'X', name: 'X', ...overrides };
}

test('draws a notable reference from the node the server passes, keyword links, flavour and anointments included', () => {
    const tooltip = toolkitTooltip(
        reference({
            node: {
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
        reference({ node: { name: 'K', stats: [], isKeystone: true } }),
        DATA,
    );

    expect(tooltip?.frame).toBe('keystone');
});

test('leaves items, runes and a reference without its toolkit data to the app', () => {
    expect(toolkitTooltip(reference({ type: 'rune' }), DATA)).toBeNull();
    expect(toolkitTooltip(reference({ type: 'gem' }), DATA)).toBeNull();
    expect(toolkitTooltip(reference({ type: 'notable' }), DATA)).toBeNull();
});

const NOTABLE = reference({
    name: 'Gathering Winds',
    node: {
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
