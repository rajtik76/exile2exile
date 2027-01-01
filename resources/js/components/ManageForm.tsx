import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import DeleteSection from '@/components/DeleteSection';
import { LinksForm } from '@/components/SavedLinks';
import type { SavedLinksProps } from '@/components/SavedLinks';

/**
 * Whether the form is open. A refused delete redirects back with a token error; after a
 * full page reload the form has to reopen itself, or nobody would read it.
 */
export function useManageForm() {
    const pageErrors = usePage().props.errors as
        Record<string, string> | undefined;

    return useState(() => Boolean(pageErrors?.token));
}

/** What an author may still want of a saved build or tree: its links, its token and its end. */
export default function ManageForm({
    onClose,
    destroyUrl,
    onDeleted,
    ...links
}: SavedLinksProps & {
    onClose: () => void;
    destroyUrl: string;
    onDeleted?: () => void;
}) {
    return (
        <LinksForm
            {...links}
            title={`Manage ${links.noun}`}
            onClose={onClose}
            after={
                <DeleteSection
                    noun={links.noun}
                    destroyUrl={destroyUrl}
                    token={links.token}
                    onDeleted={onDeleted}
                />
            }
        />
    );
}
