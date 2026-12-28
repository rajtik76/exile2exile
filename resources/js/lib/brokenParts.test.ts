import { afterEach, expect, test, vi } from 'vitest';
import { attempt, withoutBroken } from '@/lib/brokenParts';

afterEach(() => vi.restoreAllMocks());

/** Draws the keys not left out as one word, failing with those of `bad`. */
function drawing(keys: string[], bad: (kept: string[]) => boolean) {
    return vi.fn((leftOut: ReadonlySet<string>): string => {
        const kept = keys.filter((key) => !leftOut.has(key));

        if (bad(kept)) {
            throw new Error(`cannot draw ${kept.join('')}`);
        }

        return kept.join('');
    });
}

test('parts that draw together are drawn once', () => {
    const keys = ['a', 'b', 'c'];
    const draw = drawing(keys, () => false);

    const { drawn, broken } = withoutBroken(keys, draw);

    expect(drawn).toBe('abc');
    expect(broken.size).toBe(0);
    expect(draw).toHaveBeenCalledTimes(1);
});

test('every part that fails is left out, with its error', () => {
    const keys = ['a', 'b', 'c', 'd'];
    const { drawn, broken } = withoutBroken(
        keys,
        drawing(keys, (kept) => kept.includes('b') || kept.includes('d')),
    );

    expect(drawn).toBe('ac');
    expect([...broken.keys()]).toEqual(['b', 'd']);
    expect(broken.get('b')).toEqual(new Error('cannot draw ab'));
});

test('two parts that fail only together cost the later one', () => {
    const keys = ['a', 'b', 'c'];
    const { drawn, broken } = withoutBroken(
        keys,
        drawing(keys, (kept) => kept.includes('a') && kept.includes('c')),
    );

    expect(drawn).toBe('ab');
    expect([...broken.keys()]).toEqual(['c']);
});

test('what fails without any part is not hidden', () => {
    expect(() =>
        withoutBroken(
            ['a'],
            drawing(['a'], () => true),
        ),
    ).toThrow('cannot draw');
});

test('a failed computation gives its fallback', () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});

    expect(attempt(() => 1, 2)).toBe(1);
    expect(
        attempt(() => {
            throw new Error('no');
        }, 2),
    ).toBe(2);
});
