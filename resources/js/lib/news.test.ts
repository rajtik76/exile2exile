import { expect, test } from 'vitest';
import { NEWS } from '@/lib/news';

// The first entry is the one marked new and announced.
test('the news run from the newest, each under its own anchor', () => {
    const dates = NEWS.map((entry) => entry.date);

    expect(dates).toEqual([...dates].sort().reverse());
    expect(new Set(NEWS.map((entry) => entry.id)).size).toBe(NEWS.length);
});
