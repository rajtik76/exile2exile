import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { expect, test } from 'vitest';
import type { PlanReference } from '@/lib/planReferences';
import { notableTooltipNode } from './ReferenceTooltip';

const HEADER = { left: 'L', middle: 'M', right: 'R' };

const DATA = {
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
    },
    anointments: { Ire: { name: 'Diluted Liquid Ire', icon: 'Ire.dds' } },
} as unknown as TooltipData;

function reference(overrides: Partial<PlanReference>): PlanReference {
    return { type: 'notable', id: 'X', name: 'X', ...overrides };
}

test.each([
    ['Notable Passive', 'notable'],
    ['Ascendancy Notable', 'notable'],
    ['Keystone', 'keystone'],
])('a %s reference draws the %s header', (category, frame) => {
    const tooltip = buildTooltip(
        { kind: 'node', node: notableTooltipNode(reference({ category })) },
        DATA,
    );

    expect(tooltip.frame).toBe(frame);
});

test('a notable reference keeps its keyword links, flavour and anointment items', () => {
    const tooltip = buildTooltip(
        {
            kind: 'node',
            node: notableTooltipNode(
                reference({
                    name: 'Gathering Winds',
                    category: 'Notable Passive',
                    tooltip: 'Gain Tailwind on Skill use',
                    statsMarkup: ['Gain [Tailwind] on Skill use'],
                    flavour: 'Swift.',
                    recipe: ['Ire'],
                }),
            ),
        },
        DATA,
    );

    expect(tooltip.sections[0][0].map((span) => span.keyword)).toContain(
        'Tailwind',
    );
    expect(tooltip.sections[1][0][0].text).toBe('Swift.');
    expect(tooltip.anointment.map((item) => item.name)).toEqual([
        'Diluted Liquid Ire',
    ]);
});
