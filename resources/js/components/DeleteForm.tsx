import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import TokenField from '@/components/TokenField';
import Button from '@/components/ui/button';
import { FormError, FormModal, FormText } from '@/components/ui/FormSheet';
import { useDeleteBuild } from '@/hooks/use-delete-build';

/**
 * Whether the delete form is open. A failed delete redirects back with a token error;
 * after a full page reload the form has to reopen itself, or nobody would read it.
 */
export function useDeleteForm() {
    const pageErrors = usePage().props.errors as
        Record<string, string> | undefined;

    return useState(() => Boolean(pageErrors?.token));
}

/** Deletes a saved build or tree, by its re-typed token. */
export default function DeleteForm({
    noun,
    destroyUrl,
    onDeleted,
    onClose,
}: {
    noun: 'build' | 'tree';
    destroyUrl: string;
    onDeleted?: () => void;
    onClose: () => void;
}) {
    const { token, setToken, error, isReady, isDeleting, submit } =
        useDeleteBuild(noun, destroyUrl, onDeleted);

    return (
        <FormModal
            role="alertdialog"
            title={`Delete this ${noun}?`}
            onClose={onClose}
            footer={
                <>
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
                </>
            }
        >
            <FormText>
                The {noun} and its public page disappear right away. There is no
                undo. Paste the edit token to confirm.
            </FormText>
            <TokenField
                value={token}
                onChange={setToken}
                onSubmit={submit}
                invalid={Boolean(error)}
            />
            {error && <FormError>{error}</FormError>}
        </FormModal>
    );
}
