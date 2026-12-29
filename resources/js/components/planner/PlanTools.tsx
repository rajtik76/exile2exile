import { useState } from 'react';
import type { ReactNode } from 'react';
import DeleteForm, { useDeleteForm } from '@/components/DeleteForm';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';
import { clearDraft, draftKeyFor } from '@/lib/planner';
import planner from '@/routes/planner';

const TOOL =
    'cursor-pointer text-bone transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300';

/** The quiet row under a build's header. */
export const TOOLS_CLASS = 'mt-[18px] font-display text-[17px] leading-tight';

/**
 * What an author may still want of a saved build, in a row under its main buttons: its
 * public link, its export, its token and its end.
 */
export default function PlanTools({
    slug,
    token,
    children,
}: {
    slug: string;
    token: string;
    /** Another tool, beside the link. */
    children?: ReactNode;
}) {
    const [isDeleting, setIsDeleting] = useDeleteForm();
    const [isTokenShown, setIsTokenShown] = useState(false);
    const link = useAbsoluteUrl(planner.show.url({ plan: slug }));
    const [linkState, copyLink] = useCopy(link);
    const [tokenState, copyToken] = useCopy(token);

    return (
        <div className={TOOLS_CLASS}>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="button" onClick={copyLink} className={TOOL}>
                    {linkState === 'copied'
                        ? 'Link copied'
                        : linkState === 'failed'
                          ? 'Copy failed'
                          : 'Copy link'}
                </button>
                <Rule />
                {children && (
                    <>
                        {children}
                        <Rule />
                    </>
                )}
                <button
                    type="button"
                    aria-expanded={isTokenShown}
                    onClick={() => setIsTokenShown((shown) => !shown)}
                    className={TOOL}
                >
                    {isTokenShown ? 'Hide token' : 'Show token'}
                </button>
                <Rule />
                <button
                    type="button"
                    onClick={() => setIsDeleting(true)}
                    className="cursor-pointer text-blood-lit transition-colors duration-[120ms] outline-none hover:text-[#ffab9f] focus-visible:text-[#ffab9f]"
                >
                    Delete build
                </button>
            </div>
            {isTokenShown && (
                <p className="mt-3 flex flex-wrap items-baseline gap-x-4 gap-y-1 lg:max-w-[min(640px,48vw)]">
                    <span className="min-w-0 [overflow-wrap:anywhere] text-paper">
                        {token}
                    </span>
                    <button
                        type="button"
                        aria-label="Copy edit token"
                        onClick={copyToken}
                        className="cursor-pointer text-ember-400 transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300"
                    >
                        {tokenState === 'copied'
                            ? 'Copied'
                            : tokenState === 'failed'
                              ? 'Copy failed'
                              : 'Copy'}
                    </button>
                </p>
            )}
            {isDeleting && (
                <DeleteForm
                    noun="build"
                    destroyUrl={planner.destroy.url({ plan: slug })}
                    // The dead build must not come back from the local draft.
                    onDeleted={() => clearDraft(draftKeyFor(slug))}
                    onClose={() => setIsDeleting(false)}
                />
            )}
        </div>
    );
}

function Rule() {
    return <span aria-hidden className="h-[18px] w-px bg-pewter-700" />;
}
