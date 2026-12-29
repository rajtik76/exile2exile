import { usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import CloseButton from '@/components/planner/ui/CloseButton';
import { Modal } from '@/components/planner/ui/Overlay';
import TokenField from '@/components/TokenField';
import Button from '@/components/ui/button';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';
import { useDeleteBuild } from '@/hooks/use-delete-build';
import { clearDraft, draftKeyFor } from '@/lib/planner';
import planner from '@/routes/planner';

const TOOL =
    'cursor-pointer text-bone transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300';

/**
 * What an author may still want of a saved build, in a row under its main buttons: its
 * public link, its token and its end.
 */
export default function PlanTools({
    slug,
    token,
}: {
    slug: string;
    token: string;
}) {
    // A failed delete redirects back with a token error; after a full page reload the
    // dialog has to reopen itself, or nobody would read it.
    const pageErrors = usePage().props.errors as Record<string, string>;
    const [isDeleting, setIsDeleting] = useState(() =>
        Boolean(pageErrors?.token),
    );
    const [isTokenShown, setIsTokenShown] = useState(false);
    const link = useAbsoluteUrl(planner.show.url({ plan: slug }));
    const [linkState, copyLink] = useCopy(link);
    const [tokenState, copyToken] = useCopy(token);

    return (
        <div className="mt-[18px] font-display text-[17px] leading-tight">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="button" onClick={copyLink} className={TOOL}>
                    {linkState === 'copied'
                        ? 'Link copied'
                        : linkState === 'failed'
                          ? 'Copy failed'
                          : 'Copy link'}
                </button>
                <Rule />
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
                <DeleteDialog
                    slug={slug}
                    onClose={() => setIsDeleting(false)}
                />
            )}
        </div>
    );
}

function Rule() {
    return <span aria-hidden className="h-[18px] w-px bg-pewter-700" />;
}

/** A successful delete also drops the local draft, so the dead build cannot come back from it. */
function DeleteDialog({
    slug,
    onClose,
}: {
    slug: string;
    onClose: () => void;
}) {
    const id = useId();
    const { token, setToken, error, isReady, isDeleting, submit } =
        useDeleteBuild(planner.destroy.url({ plan: slug }), () =>
            clearDraft(draftKeyFor(slug)),
        );

    return (
        <Modal onClose={onClose} className="my-auto max-w-[560px]">
            <div
                role="alertdialog"
                aria-modal
                aria-labelledby={`${id}-title`}
                aria-describedby={`${id}-text`}
                className="px-5 py-7 font-display text-[18px] leading-snug sm:px-8"
            >
                <div className="flex items-start gap-4">
                    <h2
                        id={`${id}-title`}
                        className="flex-1 text-[26px] leading-[1.1] text-[#fbe6cb] sm:text-[30px]"
                    >
                        Delete this build?
                    </h2>
                    <CloseButton label="Close" onClick={onClose} />
                </div>
                <p id={`${id}-text`} className="mt-3 mb-5 text-[#d9cdbd]">
                    The build and its public page disappear right away. There is
                    no undo. Paste the edit token to confirm.
                </p>
                <TokenField
                    value={token}
                    onChange={setToken}
                    onSubmit={submit}
                    invalid={Boolean(error)}
                />
                {error && (
                    <p role="alert" className="mt-2 text-[17px] text-blood-lit">
                        {error}
                    </p>
                )}
                <div className="mt-6 flex items-center gap-7">
                    <Button
                        variant="destroy"
                        size="tall"
                        disabled={!isReady}
                        onClick={submit}
                    >
                        {isDeleting ? 'Deleting…' : 'Delete for good'}
                    </Button>
                    <Button size="tall" className="px-1" onClick={onClose}>
                        Cancel
                    </Button>
                </div>
            </div>
        </Modal>
    );
}
