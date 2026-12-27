import { expect, it } from 'vitest';
import { uniqueJewelLimits } from './jewel-limits.mjs';

const words = [{ Text2: 'Grand Spectrum' }, { Text2: 'Megalomaniac' }];

it('names each limited jewel as the game shows it', () => {
    expect(
        uniqueJewelLimits(
            [
                { JewelName: 1, Limit: 1 },
                { JewelName: 0, Limit: 3 },
            ],
            words,
        ),
    ).toEqual({ Megalomaniac: 1, 'Grand Spectrum': 3 });
});

it('fails on a limit whose name the data lacks', () => {
    expect(() => uniqueJewelLimits([{ JewelName: 9, Limit: 1 }], words)).toThrow('names no word');
});
