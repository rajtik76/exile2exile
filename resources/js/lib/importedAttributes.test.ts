import { expect, test } from 'vitest';
import { isSameGear, withoutAttributes } from '@/lib/importedAttributes';
import type { ItemPlan, PlanGroup } from '@/types/planner';

const item = (values: Partial<ItemPlan>): ItemPlan =>
    ({ name: '', priority: null, sockets: [], ...values }) as ItemPlan;

test('only the order to get the items in leaves the gear the same', () => {
    const before = { helmet: item({ name: 'A' }), boots: item({ name: 'B' }) };

    expect(
        isSameGear(before, {
            boots: item({ name: 'B', priority: 1 }),
            helmet: item({ name: 'A' }),
        }),
    ).toBe(true);
    expect(isSameGear(before, { helmet: item({ name: 'A' }) })).toBe(false);
    expect(
        isSameGear(before, {
            ...before,
            boots: item({ name: 'B', sockets: [{ type: 'rune', id: 'R' }] }),
        }),
    ).toBe(false);
});

test('takes the attributes alone out of the gems', () => {
    const gems = { groups: [], characterLevel: 90 } as unknown as PlanGroup;

    expect(withoutAttributes(gems)).toBe(gems);
    expect(
        withoutAttributes({ ...gems, attributes: { str: 1, dex: 2, int: 3 } }),
    ).toEqual({ ...gems, attributes: undefined });
});
