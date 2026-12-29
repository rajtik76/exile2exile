import { expect, test } from 'vitest';
import { firstLine } from '@/lib/shortText';

test('the first line of a note reads as plain text', () => {
    expect(firstLine('## Cap **fire** with {{rune:R1|Iron Rune}}\nThen.')).toBe(
        'Cap fire with Iron Rune',
    );
    expect(firstLine('  ')).toBe('');
});
