import ManageForm, { useManageForm } from '@/components/ManageForm';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';
import { clearDraft, draftKeyFor } from '@/lib/planner';
import planner from '@/routes/planner';

const TOOL =
    'cursor-pointer text-bone transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300';

/**
 * What an author may still want of a saved build, in a row under its main buttons: its
 * public link, and its links, token and end in a form.
 */
export default function PlanTools({
    slug,
    token,
}: {
    slug: string;
    token: string;
}) {
    const [isManaging, setIsManaging] = useManageForm();
    const publicUrl = planner.show.url({ plan: slug });
    const [linkState, copyLink] = useCopy(useAbsoluteUrl(publicUrl));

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
                    onClick={() => setIsManaging(true)}
                    className={TOOL}
                >
                    Manage build
                </button>
            </div>
            {isManaging && (
                <ManageForm
                    noun="build"
                    publicUrl={publicUrl}
                    editUrl={planner.edit.url({ plan: slug })}
                    token={token}
                    onClose={() => setIsManaging(false)}
                    destroyUrl={planner.destroy.url({ plan: slug })}
                    // The dead build must not come back from the local draft.
                    onDeleted={() => clearDraft(draftKeyFor(slug))}
                />
            )}
        </div>
    );
}

function Rule() {
    return <span aria-hidden className="h-[18px] w-px bg-pewter-700" />;
}
