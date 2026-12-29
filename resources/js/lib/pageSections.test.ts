import { expect, test } from 'vitest';
import { sectionInView } from '@/lib/pageSections';
import type { PageSection } from '@/lib/pageSections';

const SECTIONS: PageSection[] = ['name', 'items', 'gems', 'tree'];
const at =
    (tops: Partial<Record<PageSection, number>>) =>
    (section: PageSection): number | null =>
        tops[section] ?? null;

test('the section being read is the last one that has come up', () => {
    const inView = (tops: Partial<Record<PageSection, number>>) =>
        sectionInView(SECTIONS, at(tops), false);

    expect(inView({ name: 0, items: 600, gems: 1400, tree: 2200 })).toBe(
        'name',
    );
    expect(inView({ name: -544, items: 56, gems: 856, tree: 1656 })).toBe(
        'items',
    );
    expect(inView({ name: -1500, items: -900, gems: 100, tree: 900 })).toBe(
        'gems',
    );
});

test('at the end of the page it is the last one, however short', () => {
    expect(
        sectionInView(
            SECTIONS,
            at({ name: -1500, items: -900, gems: -100, tree: 500 }),
            true,
        ),
    ).toBe('tree');
});

test('a section missing from the page is never the one', () => {
    expect(sectionInView(SECTIONS, at({ name: -100, tree: 900 }), false)).toBe(
        'name',
    );
    expect(sectionInView(SECTIONS, at({}), false)).toBeNull();
});
