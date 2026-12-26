import BuildLinks from '@/components/BuildLinks';
import {
    ClearGlyph,
    FIELD_ICON_BUTTON,
} from '@/components/passive-tree/chrome';
import shared from '@/routes/shared';

/**
 * The {@link BuildLinks} of a saved tree, floating under the planner bar on the
 * edit page.
 */
export default function TreeSharePanel({
    slug,
    editToken,
    onClose,
}: {
    slug: string;
    editToken: string;
    onClose: () => void;
}) {
    return (
        <div className="dialog absolute top-full right-[6%] left-[6%] z-30 mt-2 flex max-h-[calc(100dvh-160px)] flex-col bg-ink font-ui min-[821px]:right-[min(3.4%,76px)] sm:left-auto sm:w-[36rem] sm:max-w-[calc(100%-3rem)]">
            {/* The pewter rule sits on the dialog's border, so the scrolling
                box is this inner one - a scroller would clip the rule. */}
            <div className="min-h-0 overflow-y-auto">
                <div className="flex items-center px-5 pt-4 pb-1">
                    <h2 className="mr-auto font-display text-[26px] leading-tight text-paper">
                        Build links
                    </h2>
                    <button
                        type="button"
                        onClick={onClose}
                        title="Close"
                        aria-label="Close build links"
                        className={FIELD_ICON_BUTTON}
                    >
                        <ClearGlyph />
                    </button>
                </div>

                <BuildLinks
                    publicUrl={shared.show.url({ sharedTree: slug })}
                    editUrl={shared.edit.url({ sharedTree: slug })}
                    editToken={editToken}
                    destroyUrl={shared.destroy.url({ sharedTree: slug })}
                />
            </div>
        </div>
    );
}
