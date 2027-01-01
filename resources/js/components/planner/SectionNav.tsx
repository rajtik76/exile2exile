import { Filter, Gem, ScrollText, Shield, Waypoints } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { createPortal } from 'react-dom';
import { ICON_STROKE } from '@/components/passive-tree/chrome';
import TooltipSizePicker from '@/components/planner/TooltipSizePicker';
import { useHydrated } from '@/hooks/use-hydrated';
import { usePageSections } from '@/hooks/use-page-sections';
import type { PageSection } from '@/lib/pageSections';
import { cn } from '@/lib/utils';

const ITEM =
    'relative flex min-w-0 cursor-pointer flex-col items-center justify-center gap-[3px] text-[14px] leading-none text-bone transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300 lg:h-[66px] lg:w-[60px] lg:gap-1.5 lg:text-[15px] lg:text-paper';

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
 * being read lit, and the size of the tooltips under them. A narrow window has the sections
 * in a bar along its bottom.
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
                className="fixed inset-x-0 bottom-0 z-[38] flex section-bar font-display lg:inset-x-auto lg:top-1/2 lg:bottom-auto lg:left-4 lg:-translate-y-1/2 lg:flex-col"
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
                <TooltipSizePicker className={ITEM} />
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
                ITEM,
                'flex-1 lg:flex-none',
                isCurrent &&
                    'text-ember-400 hover:text-ember-400 focus-visible:text-ember-400 lg:text-ember-400',
            )}
        >
            {isCurrent && (
                <span
                    aria-hidden
                    className="absolute inset-x-[22%] top-0 h-0.5 bg-ember-400 shadow-[0_0_10px_#ff7a1a] lg:inset-x-0.5 lg:top-auto lg:bottom-[3px] lg:bg-transparent lg:bg-linear-to-r lg:from-transparent lg:via-ember-500 lg:to-transparent lg:shadow-[0_0_12px_#ff7a1a80]"
                />
            )}
            <Icon
                aria-hidden
                className={cn(
                    'size-[21px] shrink-0 lg:size-6',
                    !isCurrent && 'text-pewter-300 lg:text-[#e2c9a6]',
                )}
                strokeWidth={ICON_STROKE}
            />
            <span aria-hidden>{short}</span>
        </button>
    );
}
