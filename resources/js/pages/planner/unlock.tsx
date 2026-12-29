import { Head } from '@inertiajs/react';
import UnlockGate from '@/components/UnlockGate';
import { track } from '@/lib/analytics';
import planner from '@/routes/planner';

/** The {@link UnlockGate} of a build plan. */
export default function PlannerUnlock({
    slug,
    title,
    className = null,
    ascendId = null,
}: {
    slug: string;
    title: string;
    className?: string | null;
    ascendId?: string | null;
}) {
    return (
        <>
            <Head title={`Unlock - ${title}`} />
            <UnlockGate
                className={className}
                ascendancy={ascendId}
                action={planner.unlock.url({ plan: slug })}
                onUnlocked={() => track('plan-unlock')}
                backUrl={planner.show.url({ plan: slug })}
                backLabel="Back to the build"
            >
                “{title || 'Untitled build'}” is edit-protected. Paste the edit
                token you saved when you created it.
            </UnlockGate>
        </>
    );
}
