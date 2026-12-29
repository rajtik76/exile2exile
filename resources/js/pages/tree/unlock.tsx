import { Head } from '@inertiajs/react';
import UnlockGate from '@/components/UnlockGate';
import { track } from '@/lib/analytics';
import { findAscendancy, useClassCatalog } from '@/lib/classCatalog';
import shared from '@/routes/shared';

/** The {@link UnlockGate} of a saved passive tree. */
export default function TreeUnlock({
    slug,
    className,
    ascendId = null,
}: {
    slug: string;
    className: string;
    ascendId?: string | null;
}) {
    const { classes } = useClassCatalog();
    const name =
        findAscendancy(classes ?? [], className, ascendId)?.name ?? className;

    return (
        <>
            <Head title="Unlock to edit" />
            <UnlockGate
                className={className}
                ascendancy={ascendId}
                action={shared.unlock.url({ sharedTree: slug })}
                onUnlocked={() => track('tree-unlock')}
                backUrl={shared.show.url({ sharedTree: slug })}
                backLabel="Back to the tree"
            >
                This {name} tree is edit-protected. Paste the edit token you
                saved when you created it.
            </UnlockGate>
        </>
    );
}
