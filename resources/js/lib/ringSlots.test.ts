import type { TreeData } from '@poe2-toolkit/tree-core';
import { expect, test } from 'vitest';
import { hasThirdRingSlot } from '@/lib/ringSlots';

const data = {
    nodes: {
        34785: { name: 'Unfurled Finger', stats: ['+1 Ring Slot'] },
        800: { name: 'Plain', stats: ['+5 to Strength'] },
    },
} as unknown as TreeData;

test('a third ring slot follows the node that grants it', () => {
    expect(hasThirdRingSlot(data, [800, 34785])).toBe(true);
    expect(hasThirdRingSlot(data, [800])).toBe(false);
});
