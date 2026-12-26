import BuildLinks from '@/components/BuildLinks';
import { clearDraft, draftKeyFor } from '@/lib/planner';
import planner from '@/routes/planner';

/**
 * The {@link BuildLinks} of a saved plan. A successful delete also discards the
 * local editor draft, so the dead build cannot resurface from localStorage.
 */
export default function SharePanel({
    publicUrl,
    editUrl,
    editToken,
    slug,
}: {
    publicUrl: string;
    editUrl: string | null;
    editToken: string | null;
    slug: string | null;
}) {
    return (
        <div className="dialog mb-8 bg-ink pt-2 shadow-none">
            <BuildLinks
                publicUrl={publicUrl}
                editUrl={editUrl}
                editToken={editToken}
                destroyUrl={slug ? planner.destroy.url({ plan: slug }) : null}
                onDeleted={() => slug && clearDraft(draftKeyFor(slug))}
            />
        </div>
    );
}
