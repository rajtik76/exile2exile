import { expect, test } from 'vitest';
import type { PlanReference } from '@/lib/planReferences';
import type { ItemSlot } from '@/types/planner';
import { gemValues, limitsOf, withGemValues } from './gemValues';

const reference = (gem: object) =>
    ({ type: 'gem', id: 'Arc', name: 'Arc', gem }) as unknown as PlanReference;
const ARC = reference({ type: 'active', maxLevel: 20, maxQuality: 20 });
const slot: ItemSlot = { type: 'gem', id: 'Arc' };

test('only the values given are read, a quality of 0 among them', () => {
    expect(gemValues(slot)).toEqual({});
    expect(gemValues({ ...slot, quality: 0 })).toEqual({ quality: 0 });
    expect(gemValues({ ...slot, level: 20, levelFromCorruption: 1 })).toEqual({
        level: 20,
    });
});

test('a gem is held to what it can have, corrupted or not', () => {
    expect(withGemValues(slot, { level: 30, quality: 40 }, ARC)).toEqual({
        ...slot,
        level: 20,
        quality: 20,
    });

    const corrupted = withGemValues(
        slot,
        { level: 20, quality: 23, corrupted: true, levelFromCorruption: 1 },
        ARC,
    );
    expect(corrupted).toEqual({
        ...slot,
        level: 20,
        quality: 23,
        corrupted: true,
        levelFromCorruption: 1,
    });
    // No longer corrupted: neither the quality past the maximum nor the level stays.
    expect(
        withGemValues(slot, { ...corrupted, corrupted: undefined }, ARC),
    ).toEqual({ ...slot, level: 20, quality: 20 });
});

test('corruption takes no level from a gem without one, nor below 1', () => {
    const change = { corrupted: true, levelFromCorruption: -1 };

    expect(withGemValues(slot, change, ARC)).toEqual({
        ...slot,
        corrupted: true,
    });
    expect(withGemValues(slot, { ...change, level: 1 }, ARC)).toEqual({
        ...slot,
        level: 1,
        corrupted: true,
    });
});

test('a gem of one level alone takes no other', () => {
    const fixed = reference({
        type: 'active',
        minLevel: 20,
        maxLevel: 20,
        maxQuality: 20,
    });

    expect(withGemValues(slot, { level: 3 }, fixed).level).toBe(20);
    // Corrupted it takes more quality, no other level.
    expect(
        withGemValues(
            slot,
            {
                level: 20,
                quality: 23,
                corrupted: true,
                levelFromCorruption: 1,
            },
            fixed,
        ),
    ).toEqual({ ...slot, level: 20, quality: 23, corrupted: true });
});

test('data that does not say how far a gem goes gives no limits', () => {
    expect(limitsOf(undefined)).toBeNull();
    expect(limitsOf(reference({ type: 'active' }))).toBeNull();
});
