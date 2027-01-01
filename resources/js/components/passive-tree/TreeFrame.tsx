import type { TreeViewControls } from '@poe2-toolkit/tree-react';
import type { ComponentProps, ReactNode, RefObject } from 'react';
import { cn } from '@/lib/utils';
import { BAR_GUTTER, Divider } from './chrome';
import {
    ClearBuildButton,
    SearchBox,
    ToolsToggle,
    ZoomBar,
} from './treeControls';

/**
 * How the strip stands to the tree. `overlay`: over the top of the canvas, which goes on
 * behind it. `rows`: above the canvas, for a tree that has to be seen whole, and with
 * gauges so wide that a tablet gives them a row of their own and a phone leaves them out.
 *
 * Both answer to the strip's own width, not the window's: the build planner embeds the
 * tree in a column.
 */
type Layout = 'overlay' | 'rows';

const STRIP: Record<Layout, { bar: string; notched: string }> = {
    overlay: {
        bar: 'min-h-12 justify-end gap-x-3 gap-y-1 py-1.5 @4xl:min-h-[76px] @4xl:flex-nowrap @4xl:gap-x-5 @4xl:py-0',
        notched: 'pt-9 pb-2.5 @4xl:min-h-[100px] @4xl:pt-6',
    },
    rows: {
        bar: 'min-h-12 gap-x-3 gap-y-1.5 py-1.5 @[40rem]:gap-x-5 @[40rem]:pt-3 @[40rem]:pb-1 @[85rem]:min-h-[76px] @[85rem]:flex-nowrap @[85rem]:py-0',
        // Only a phone has the notch over this strip.
        notched: 'max-sm:pt-9 max-sm:pb-2.5',
    },
};

/**
 * What every passive tree on the site stands in: the tool strip with its search, gauges
 * and buttons, and the canvas, in the page or over the whole window. What a click on the
 * tree does is the caller's.
 */
export default function TreeFrame({
    layout = 'overlay',
    fullscreen,
    onFullscreen,
    controls,
    toolsOpen,
    onToolsOpen,
    search,
    gauges,
    clear,
    actions,
    banner,
    notched = false,
    stage,
    children,
}: {
    layout?: Layout;
    fullscreen: boolean;
    onFullscreen: (next: boolean) => void;
    controls: RefObject<TreeViewControls | null>;
    /** Whether a narrow strip shows what it folds behind its Tools button. */
    toolsOpen: boolean;
    onToolsOpen: (next: boolean) => void;
    search?: ComponentProps<typeof SearchBox>;
    /** The points, by what they are spent on. */
    gauges?: ReactNode;
    /** Gives back every point; absent while there is none. */
    clear?: { label: string; onClear: () => void };
    /** What the page itself offers, at the end of the strip; not in fullscreen. */
    actions?: ReactNode;
    /** What the page has to say, under the strip; not in fullscreen. */
    banner?: ReactNode;
    /** Leaves room at the top of the strip for the page's {@link Notch}. */
    notched?: boolean;
    /** The element the tree and its tooltips are placed in. */
    stage: Pick<ComponentProps<'div'>, 'ref' | 'onPointerMove' | 'onPointerUp'>;
    children: ReactNode;
}) {
    const isOverlay = layout === 'overlay';

    const strip = (
        <div
            className={cn(
                '@container z-10',
                isOverlay ? 'absolute inset-x-0 top-0' : 'relative',
            )}
        >
            <div
                className={cn(
                    'tool-strip relative flex flex-wrap items-center',
                    STRIP[layout].bar,
                    BAR_GUTTER,
                    notched && !fullscreen && STRIP[layout].notched,
                )}
            >
                {search && (
                    <div
                        className={cn(
                            'min-w-0 flex-1',
                            isOverlay
                                ? '@4xl:flex'
                                : '@[40rem]:flex @[40rem]:max-w-96',
                            toolsOpen ? 'flex' : 'hidden',
                        )}
                    >
                        <SearchBox {...search} />
                    </div>
                )}
                {(search || gauges) && (
                    <div
                        className={cn(
                            'flex items-center',
                            isOverlay
                                ? [
                                      '@4xl:order-none @4xl:mr-0 @4xl:w-auto',
                                      toolsOpen
                                          ? 'order-last w-full'
                                          : 'mr-auto',
                                  ]
                                : 'mr-auto @[40rem]:order-last @[40rem]:w-full @[85rem]:order-none @[85rem]:mr-0 @[85rem]:ml-auto @[85rem]:w-auto',
                        )}
                    >
                        <ToolsToggle
                            className={
                                isOverlay ? '@4xl:hidden' : '@[40rem]:hidden'
                            }
                            open={toolsOpen}
                            searching={Boolean(search?.value)}
                            onToggle={() => onToolsOpen(!toolsOpen)}
                        />
                        <div
                            className={cn(
                                'flex-1 justify-center',
                                isOverlay
                                    ? [
                                          '@4xl:flex',
                                          toolsOpen ? 'flex' : 'hidden',
                                      ]
                                    : 'hidden @[40rem]:flex',
                            )}
                        >
                            {gauges}
                        </div>
                    </div>
                )}
                {gauges && (
                    <Divider
                        className={cn(
                            'hidden',
                            isOverlay ? '@4xl:block' : '@[85rem]:block',
                        )}
                    />
                )}
                <div
                    className={
                        isOverlay
                            ? 'contents'
                            : 'ml-auto flex shrink-0 items-center @[85rem]:ml-0'
                    }
                >
                    {clear && (
                        <ClearBuildButton {...clear} iconOnly={!isOverlay} />
                    )}
                    <ZoomBar
                        onZoomIn={() => controls.current?.zoomIn()}
                        onZoomOut={() => controls.current?.zoomOut()}
                        fullscreen={fullscreen}
                        onToggleFullscreen={() => onFullscreen(!fullscreen)}
                    />
                </div>
                {actions && !fullscreen && (
                    <div className="order-last flex w-full items-center gap-2.5 @4xl:w-auto @4xl:gap-3">
                        {actions}
                    </div>
                )}
            </div>
            {!fullscreen && banner}
        </div>
    );

    return (
        <div
            {...(isOverlay ? stage : {})}
            className={cn(
                'overflow-hidden',
                // Over the whole window it goes above the planner's sticky phase switcher
                // (z-41). In the page every caller sizes its own box; isolated, or the
                // strip's layer would go over the tooltips of the sections around it.
                fullscreen
                    ? 'fixed inset-0 z-[120] bg-black'
                    : 'relative isolate h-full bg-void',
                !isOverlay && 'flex flex-col',
            )}
        >
            {strip}
            {isOverlay ? (
                children
            ) : (
                <div
                    {...stage}
                    className="relative min-h-0 flex-1 overflow-hidden"
                >
                    {children}
                </div>
            )}
        </div>
    );
}
