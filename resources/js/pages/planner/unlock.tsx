import { Head } from '@inertiajs/react';
import UnlockGate from '@/components/UnlockGate';
import { track } from '@/lib/analytics';
import planner from '@/routes/planner';

/** The {@link UnlockGate} of a build plan. */
export default function PlannerUnlock({
    slug,
    title,
}: {
    slug: string;
    title: string;
}) {
    return (
        <>
            <Head title={`Unlock - ${title}`} />
            <UnlockGate
                eyebrow="Build planner"
                action={planner.unlock.url({ plan: slug })}
                onUnlocked={() => track('plan-unlock')}
            >
                “{title || 'Untitled build'}” is edit-protected. Paste the edit
                token you saved when you created it.
            </UnlockGate>
        </>
    );
}
