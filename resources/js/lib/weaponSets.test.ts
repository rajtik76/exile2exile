import { act, renderHook } from '@testing-library/react';
import { expect, test } from 'vitest';
import {
    isWeaponSetFixed,
    namedWeaponSet,
    useWeaponSet,
    withWeaponSetToggled,
} from '@/lib/weaponSets';
import type { GemGroup, ItemPlan } from '@/types/planner';

const item = {} as ItemPlan;
const group = (values: Partial<GemGroup> = {}): GemGroup => ({
    id: 'g',
    gems: [],
    ...values,
});

test('shows the first set with a weapon until one is picked', () => {
    const { result, rerender } = renderHook(
        ({ slots }) => useWeaponSet(slots),
        {
            initialProps: {
                slots: { weapon1set3: item } as Record<string, ItemPlan>,
            },
        },
    );

    expect(result.current).toMatchObject({ sets: [1, 2, 3], active: 3 });

    act(() => result.current.select(3));
    // Another phase has no third set.
    rerender({ slots: { weapon1swap: item } });
    expect(result.current).toMatchObject({ sets: [1, 2], active: 2 });

    act(() => result.current.select(1));
    expect(result.current.active).toBe(1);
});

test('a skill names the shown set where it is used with it, else its own', () => {
    expect(namedWeaponSet(group(), 2)).toBe(2);
    expect(namedWeaponSet(group({ weaponSets: [1, 3] }), 2)).toBe(1);
    expect(namedWeaponSet(group({ weaponSets: [2] }), 2)).toBe(2);
});

test('a skill keeps one of the sets the phase has', () => {
    const first = withWeaponSetToggled(group(), 2, [1, 2]);

    expect(first.weaponSets).toEqual([1, 3]);
    // The third is not there to use it with.
    expect(withWeaponSetToggled(first, 1, [1, 2])).toBe(first);
    expect(withWeaponSetToggled(first, 2, [1, 2]).weaponSets).toBeUndefined();
});

test("only a weapon's skill has its set fixed", () => {
    const from = (source: GemGroup['source']) =>
        isWeaponSetFixed(group({ source }));

    expect(from({ type: 'item', slot: 'weapon2swap' })).toBe(true);
    expect(from({ type: 'attack', slot: 'weapon1' })).toBe(true);
    expect(from({ type: 'item', slot: 'amulet' })).toBe(false);
    expect(from({ type: 'tree', node: 1 })).toBe(false);
    expect(from(undefined)).toBe(false);
});
