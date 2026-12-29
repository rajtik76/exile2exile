import type { SectionKey } from '@/types/planner';

/** The parts of a build's page that its navigator jumps to. */
export type PageSection = 'name' | 'filter' | SectionKey;

/** Asks a folded section to open, on its element. */
export const OPEN_SECTION = 'section:open';

/** How far under the top of the window a section stops, clear of the phase switcher. */
export const SECTION_TOP = 64;

/** How much further down a section may start and still be the one being read. */
const READING_LINE = SECTION_TOP + 120;

export const sectionId = (section: PageSection): string => `section-${section}`;

/**
 * The section being read: the last one that starts above the reading line, or the last of
 * all at the end of the page, where a short one never gets that high.
 */
export function sectionInView(
    sections: PageSection[],
    topOf: (section: PageSection) => number | null,
    isAtEnd: boolean,
): PageSection | null {
    const present = sections.filter((section) => topOf(section) !== null);

    if (isAtEnd) {
        return present.at(-1) ?? null;
    }

    return (
        present.findLast((section) => topOf(section)! <= READING_LINE) ??
        present[0] ??
        null
    );
}
