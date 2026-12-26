import { Head } from '@inertiajs/react';
import { Medallion } from '@/components/passive-tree/chrome';
import { buttonClass } from '@/components/ui/button';
import UnlockGate from '@/components/UnlockGate';
import { track } from '@/lib/analytics';
import shared from '@/routes/shared';

/** The {@link UnlockGate} of a saved passive tree. */
export default function TreeUnlock({
    slug,
    className,
}: {
    slug: string;
    className: string;
}) {
    return (
        <>
            <Head title="Unlock to edit" />
            <UnlockGate
                eyebrow="Passive tree"
                emblem={<Medallion className={className} size={64} />}
                action={shared.unlock.url({ sharedTree: slug })}
                onUnlocked={() => track('tree-unlock')}
                backLink={
                    <a
                        href={shared.show.url({ sharedTree: slug })}
                        className={buttonClass()}
                    >
                        Back to the build
                    </a>
                }
            >
                This {className} tree is edit-protected. Paste the edit token
                you saved when you created it.
            </UnlockGate>
        </>
    );
}
