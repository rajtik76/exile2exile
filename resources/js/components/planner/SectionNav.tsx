import { Filter, Gem, ScrollText, Shield, Waypoints } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { createPortal } from 'react-dom';
import { ICON_STROKE } from '@/components/passive-tree/chrome';
import { useHydrated } from '@/hooks/use-hydrated';
import { usePageSections } from '@/hooks/use-page-sections';
import type { PageSection } from '@/lib/pageSections';
import { cn } from '@/lib/utils';

const SECTIONS: Record<
    PageSection,
    { label: string; short: string; icon: LucideIcon }
> = {
    name: { label: 'Build', short: 'Build', icon: ScrollText },
    filter: { label: 'Loot filter', short: 'Filter', icon: Filter },
    items: { label: 'Items', short: 'Items', icon: Shield },
    gems: { label: 'Skills', short: 'Skills', icon: Gem },
    tree: { label: 'Passive tree', short: 'Tree', icon: Waypoints },
};

/**
 * The way around a long build: its sections at the left edge of the window, with the one
 * being read lit. Their names stand beside the icons where the window is wider than the
 * page, else they show on the one pointed at. A narrow window has them in a bar along its
 * bottom.
 *
 * Rendered straight into `<body>`, as the page's own layers would hide it under the footer.
 * Dialogs and the phase switcher open over it.
 */
export default function SectionNav({ sections }: { sections: PageSection[] }) {
    const isHydrated = useHydrated();
    const [current, goTo] = usePageSections(sections);

    if (!isHydrated) {
        return null;
    }

    return createPortal(
        <>
            {/* What the bar covers at the end of the page. */}
            <div aria-hidden className="section-bar-room lg:hidden" />
            <nav
                aria-label="Sections of the build"
                className="fixed inset-x-0 bottom-0 z-[38] flex section-bar font-display lg:inset-x-auto lg:top-1/2 lg:bottom-auto lg:left-0 lg:-translate-y-1/2 lg:flex-col"
            >
                <span
                    aria-hidden
                    className="absolute inset-x-0 top-0 h-0.5 rule-pewter lg:hidden"
                />
                {sections.map((section) => (
                    <SectionButton
                        key={section}
                        section={section}
                        isCurrent={section === current}
                        onGo={() => goTo(section)}
                    />
                ))}
            </nav>
        </>,
        document.body,
    );
}

function SectionButton({
    section,
    isCurrent,
    onGo,
}: {
    section: PageSection;
    isCurrent: boolean;
    onGo: () => void;
}) {
    const { label, short, icon: Icon } = SECTIONS[section];

    return (
        <button
            type="button"
            aria-label={label}
            aria-current={isCurrent ? 'true' : undefined}
            onClick={onGo}
            className={cn(
                'group/section relative flex min-w-0 flex-1 cursor-pointer flex-col items-center justify-center gap-[3px] text-pewter-300 transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300',
                'lg:h-[46px] lg:w-12 lg:flex-none lg:flex-row min-[109.375rem]:w-auto min-[109.375rem]:justify-start min-[109.375rem]:gap-3 min-[109.375rem]:pr-[22px] min-[109.375rem]:pl-[26px]',
                isCurrent &&
                    'text-ember-400 hover:text-ember-400 focus-visible:text-ember-400 lg:bg-linear-to-r lg:from-[#4a2c12b0] lg:to-transparent',
            )}
        >
            {isCurrent && (
                <span
                    aria-hidden
                    className="absolute inset-x-[22%] top-0 h-0.5 bg-ember-400 shadow-[0_0_10px_#ff7a1a] lg:inset-x-auto lg:inset-y-1.5 lg:left-0 lg:h-auto lg:w-0.5"
                />
            )}
            <Icon
                aria-hidden
                className="size-[21px] shrink-0"
                strokeWidth={ICON_STROKE}
            />
            <span
                aria-hidden
                className={cn(
                    'text-[14px] leading-none lg:hidden',
                    !isCurrent && 'text-bone',
                )}
            >
                {short}
            </span>
            <span
                aria-hidden
                className={cn(
                    'hidden text-[18px] whitespace-nowrap min-[109.375rem]:inline',
                    !isCurrent &&
                        'text-bone group-hover/section:text-ember-300',
                )}
            >
                {label}
            </span>
            <span
                aria-hidden
                className="sheet pointer-events-none absolute top-1.5 left-[52px] hidden px-3.5 py-[5px] text-[17px] leading-snug whitespace-nowrap text-paper lg:max-[109.375rem]:group-hover/section:block lg:max-[109.375rem]:group-focus-visible/section:block"
            >
                {label}
            </span>
        </button>
    );
}
