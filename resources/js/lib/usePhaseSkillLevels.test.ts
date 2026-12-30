import { renderHook } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import type * as Fixture from '@/components/build/itemTooltipData.fixture';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import { emptySection } from '@/lib/planner';
import { usePhaseSkillLevels } from '@/lib/usePhaseSkillLevels';
import type { ItemPlan, PlanSection } from '@/types/planner';

const requested = vi.hoisted(() => vi.fn());

vi.mock('@/lib/tooltipData', async () => {
    const fixture = await vi.importActual<typeof Fixture>(
        '@/components/build/itemTooltipData.fixture',
    );

    return {
        useTooltipData: (enabled: boolean) => {
            requested(enabled);

            return enabled ? fixture.ITEM_TOOLTIP_DATA : null;
        },
        useStatDescriptions: () => fixture.NO_STAT_DESCRIPTIONS,
        useQualityTypes: () => null,
    };
});

const withLine = (text: string): ItemPlan => ({
    ...emptyItem(),
    rarity: 'rare',
    stats: [
        {
            modId: null,
            text,
            name: null,
            type: null,
            family: null,
            tier: null,
            rolls: null,
            values: [],
        },
    ],
});

const section = (level?: number): PlanSection => ({
    ...emptySection(),
    items: {
        notes: '',
        entries: [],
        slots: {
            amulet: withLine('+3 to Level of all Spell Skills'),
            ring1: withLine('+40 to maximum Life'),
            weapon1: withLine('+5 to Level of all Cold Spell Skills'),
            weapon1swap: withLine('+7 to Level of all Attack Skills'),
        },
    },
    gems: {
        notes: '',
        entries: [],
        groups: [{ id: 'g', gems: [{ type: 'gem', id: 'Comet', level }] }],
    },
});

const levels = (phase: PlanSection) =>
    renderHook(() => usePhaseSkillLevels(phase, {}, {}, [], 1)).result.current;

test('reads the levels off the lines the items show', () => {
    expect(levels(section(20))).toEqual([
        { levels: 3, of: 'Spell' },
        { levels: 5, of: 'Cold Spell' },
    ]);
});

test('an item with a rune, an enchantment and a jewel the data lacks still adds its levels', () => {
    const phase = section(20);
    const { amulet } = phase.items.slots ?? {};

    phase.items.slots = {
        amulet: {
            ...amulet,
            sockets: [{ type: 'rune', id: 'Gone' }],
            enchants: [{ id: 'Gone', values: [1] }],
            jewels: [
                {
                    base: { type: 'base', id: 'Gone' },
                    rarity: 'normal',
                    stats: [],
                },
            ],
        },
    };

    expect(levels(phase)).toEqual([{ levels: 3, of: 'Spell' }]);
});

test('loads no data for a phase whose gems have no level', () => {
    requested.mockClear();

    expect(levels(section())).toEqual([]);
    expect(requested).not.toHaveBeenCalledWith(true);
});
