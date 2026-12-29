import { useCallback, useEffect, useRef, useState } from 'react';
import {
    OPEN_SECTION,
    SECTION_TOP,
    sectionId,
    sectionInView,
} from '@/lib/pageSections';
import type { PageSection } from '@/lib/pageSections';

/** What tells that the reader scrolls by hand and no longer goes where they jumped. */
const BY_HAND = ['wheel', 'touchmove', 'keydown', 'pointerdown'] as const;

/** How often a jump is set right while the parts it passes draw and grow. */
const MAX_CORRECTIONS = 3;

/** Where the section starts, from the top of the window; null for one not on the page. */
function topOf(section: PageSection): number | null {
    // The name goes with the whole top of the page.
    if (section === 'name') {
        return -window.scrollY;
    }

    return (
        document.getElementById(sectionId(section))?.getBoundingClientRect()
            .top ?? null
    );
}

function scrollTo(section: PageSection, behavior: ScrollBehavior): void {
    const top =
        section === 'name'
            ? 0
            : window.scrollY + (topOf(section) ?? 0) - SECTION_TOP;

    window.scrollTo({ top, behavior });
}

/** Whether the page has nothing more under the window. */
function isAtEnd(): boolean {
    return (
        window.scrollY > 0 &&
        window.scrollY + window.innerHeight >=
            document.documentElement.scrollHeight - 2
    );
}

function isInPlace(section: PageSection): boolean {
    return section === 'name'
        ? window.scrollY === 0
        : Math.abs((topOf(section) ?? SECTION_TOP) - SECTION_TOP) <= 4;
}

/** The section of a long page being read, and the way to any other. */
export function usePageSections(
    sections: PageSection[],
): [PageSection | null, (section: PageSection) => void] {
    const [current, setCurrent] = useState<PageSection | null>(null);
    // Where the reader jumped: lit until the page moves on, whatever is passed on the way.
    const target = useRef<PageSection | null>(null);
    // The page is still on its way there: only then is its course set right.
    const isArriving = useRef(false);
    const corrections = useRef(0);
    const names = sections.join(' ');

    useEffect(() => {
        const listed = names.split(' ') as PageSection[];
        let frame = 0;

        const update = () => {
            frame = 0;

            setCurrent(
                target.current ?? sectionInView(listed, topOf, isAtEnd()),
            );
        };
        const schedule = () => {
            frame ||= requestAnimationFrame(update);
        };
        const release = () => {
            target.current = null;
            isArriving.current = false;
            schedule();
        };
        const onScroll = () => {
            if (isArriving.current) {
                schedule();
            } else {
                release();
            }
        };
        const settle = () => {
            const section = target.current;

            if (section === null || !isArriving.current) {
                return;
            }

            if (
                isInPlace(section) ||
                isAtEnd() ||
                corrections.current >= MAX_CORRECTIONS
            ) {
                isArriving.current = false;

                return;
            }

            corrections.current += 1;
            scrollTo(section, 'auto');
        };

        schedule();
        window.addEventListener('scroll', onScroll, { passive: true });
        window.addEventListener('scrollend', settle);
        BY_HAND.forEach((event) =>
            window.addEventListener(event, release, { passive: true }),
        );

        // Another phase, or a part drawn late, moves the sections without a scroll.
        const observer =
            typeof ResizeObserver === 'undefined'
                ? null
                : new ResizeObserver(schedule);
        observer?.observe(document.body);

        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('scroll', onScroll);
            window.removeEventListener('scrollend', settle);
            BY_HAND.forEach((event) =>
                window.removeEventListener(event, release),
            );
            observer?.disconnect();
        };
    }, [names]);

    const goTo = useCallback((section: PageSection): void => {
        const isStill = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        target.current = section;
        corrections.current = 0;
        isArriving.current = true;
        setCurrent(section);
        document
            .getElementById(sectionId(section))
            ?.dispatchEvent(new CustomEvent(OPEN_SECTION));
        // Once a folded section has opened: near the end of the page it makes the room.
        requestAnimationFrame(() => {
            isArriving.current = !isInPlace(section);
            scrollTo(section, isStill ? 'auto' : 'smooth');
        });
    }, []);

    return [current, goTo];
}
