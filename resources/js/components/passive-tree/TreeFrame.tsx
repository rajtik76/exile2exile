import type { TreeViewControls } from '@poe2-toolkit/tree-react';
import { Search } from 'lucide-react';
import { useRef } from 'react';
import type { ComponentProps, ReactNode, RefObject } from 'react';
import { flushSync } from 'react-dom';
import { opticalIndent } from '@/lib/opticalIndent';
import { cn } from '@/lib/utils';
import { ICON_STROKE, ROUND_BUTTON } from './chrome';
import { SearchBox, TreeTools } from './treeControls';

/**
 * What every passive tree on the site stands in: the canvas with its name and search over
 * the top, the round buttons at its side and the dock along the bottom, in the page or over
 * the whole window. What a click on the tree does is the caller's.
 *
 * All of it is sized by the frame's own width (`.tree-body` in app.css), not the window's:
 * the build planner embeds the tree in a column.
 */
export default function TreeFrame({
    dock,
    isCrowded = false,
    title,
    fullscreen,
    onFullscreen,
    controls,
    searchOpen,
    onSearchOpen,
    search,
    clear,
    actions,
    banner,
    stage,
    children,
}: {
    /** What the tree is made of: the points around the class, or the trees of the Atlas. */
    dock: { kind: 'points' | 'trees'; content: ReactNode };
    /** More points than a phone has room for at their full size. */
    isCrowded?: boolean;
    /** The name of the tree, with a line under it; not in fullscreen. */
    title?: {
        name: string;
        /** The colour of the name, the plain one without it. */
        tint?: string;
        note?: string | null;
        noteTint?: string;
        isHeading?: boolean;
    };
    fullscreen: boolean;
    onFullscreen: (next: boolean) => void;
    controls: RefObject<TreeViewControls | null>;
    /** Whether a phone shows the search it folds behind a button. */
    searchOpen: boolean;
    onSearchOpen: (next: boolean) => void;
    search?: ComponentProps<typeof SearchBox>;
    /** Gives back every point; absent while there is none. */
    clear?: { label: string; onClear: () => void };
    /** What the page itself offers, beside the search; not in fullscreen. */
    actions?: ReactNode;
    /** What the page has to say, over everything; not in fullscreen. */
    banner?: ReactNode;
    /** The element the tree and its tooltips are placed in. */
    stage: Pick<ComponentProps<'div'>, 'ref' | 'onPointerMove' | 'onPointerUp'>;
    children: ReactNode;
}) {
    const searchRef = useRef<HTMLDivElement>(null);
    const Name = title?.isHeading ? 'h1' : 'p';

    return (
        <div
            className={cn(
                'tree-frame overflow-clip',
                // Over the whole window it goes above the planner's sticky phase switcher
                // (z-41). In the page every caller sizes its own box; isolated, or its
                // layers would go over the tooltips of the sections around it.
                fullscreen
                    ? 'fixed inset-0 z-[120] bg-black'
                    : 'relative isolate h-full bg-void',
            )}
        >
            <div
                className="tree-body relative flex h-full flex-col"
                data-dock={dock.kind}
                data-crowded={isCrowded || undefined}
            >
                <div
                    {...stage}
                    className="absolute inset-x-0 top-0 bottom-(--tree-end)"
                >
                    {children}
                </div>

                <div
                    className={cn(
                        'pointer-events-none absolute inset-x-0 top-0 z-10',
                        title && !fullscreen && 'tree-head-shade',
                    )}
                >
                    {!fullscreen && banner && (
                        <div className="pointer-events-auto">{banner}</div>
                    )}
                    <div className="flex items-start justify-end gap-2.5 px-(--tree-edge) pt-(--tree-top) @[36rem]/tree:gap-8">
                        {title && !fullscreen && (
                            <div
                                className={cn(
                                    'mr-auto min-w-0 font-display text-[#fbe6cb] [text-shadow:0_2px_16px_#05080c,0_0_4px_#05080c]',
                                    searchOpen && 'hidden @[36rem]/tree:block',
                                )}
                            >
                                <Name
                                    className="text-[32px] leading-none text-balance @[36rem]/tree:text-[42px] @[70rem]/tree:text-[54px]"
                                    style={{
                                        color: title.tint,
                                        textIndent: opticalIndent(title.name),
                                    }}
                                >
                                    {title.name}
                                </Name>
                                {title.note && (
                                    <p
                                        className="mt-2 text-[17px] leading-tight @[36rem]/tree:text-[20px]"
                                        style={{
                                            color: title.noteTint,
                                            textIndent: opticalIndent(
                                                title.note,
                                            ),
                                        }}
                                    >
                                        {title.note}
                                    </p>
                                )}
                            </div>
                        )}
                        <div
                            className={cn(
                                'pointer-events-auto flex shrink-0 items-center gap-2.5 @[36rem]/tree:gap-3.5',
                                actions &&
                                    '@[36rem]/tree:flex-col-reverse @[36rem]/tree:items-end @[86rem]/tree:flex-row @[86rem]/tree:items-center',
                                searchOpen &&
                                    'min-w-0 flex-1 @[36rem]/tree:flex-none',
                            )}
                        >
                            {search && (
                                <>
                                    <div
                                        ref={searchRef}
                                        className={cn(
                                            'min-w-0 flex-1 @[36rem]/tree:block @[36rem]/tree:flex-none',
                                            !searchOpen && 'hidden',
                                        )}
                                    >
                                        <SearchBox {...search} />
                                    </div>
                                    <button
                                        type="button"
                                        aria-label="Search the tree"
                                        aria-expanded={searchOpen}
                                        onClick={() => {
                                            // Drawn at once: a phone opens its keyboard only for
                                            // a focus within the tap itself.
                                            flushSync(() =>
                                                onSearchOpen(!searchOpen),
                                            );

                                            if (!searchOpen) {
                                                searchRef.current
                                                    ?.querySelector('input')
                                                    ?.focus();
                                            }
                                        }}
                                        className={cn(
                                            ROUND_BUTTON,
                                            '@[36rem]/tree:hidden',
                                            // Folded, it still marks nodes.
                                            (searchOpen || search.value) &&
                                                'border-ember-400 text-ember-300',
                                        )}
                                    >
                                        <Search
                                            size={19}
                                            strokeWidth={ICON_STROKE}
                                            aria-hidden
                                        />
                                    </button>
                                </>
                            )}
                            {actions && !fullscreen && (
                                <div className="flex items-center gap-2.5 sm:gap-3.5">
                                    {actions}
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                <div className="tree-dock">
                    <div className="pointer-events-auto absolute right-(--tree-edge) bottom-(--tree-tools)">
                        <TreeTools
                            clear={clear}
                            onZoomIn={() => controls.current?.zoomIn()}
                            onZoomOut={() => controls.current?.zoomOut()}
                            fullscreen={fullscreen}
                            onToggleFullscreen={() => onFullscreen(!fullscreen)}
                        />
                    </div>
                    {dock.content}
                </div>
            </div>
        </div>
    );
}
