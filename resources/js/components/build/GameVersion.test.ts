import { expect, test } from 'vitest';
import { gameVersionLabel } from '@/components/build/GameVersion';

test('labels a version with its name when it has one', () => {
    expect(
        gameVersionLabel({ era: '0.5', name: 'Return of the Ancients' }),
    ).toBe('PoE2 0.5 · Return of the Ancients');
    expect(gameVersionLabel({ era: '0.4', name: null })).toBe('PoE2 0.4');
    expect(gameVersionLabel({ era: null, name: null })).toBeNull();
});
