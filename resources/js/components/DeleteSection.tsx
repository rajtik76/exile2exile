import { useState } from 'react';
import Button from '@/components/ui/button';
import { TextField } from '@/components/ui/field';
import { FormError } from '@/components/ui/FormSheet';
import { useDeleteBuild } from '@/hooks/use-delete-build';

const CONFIRMATION = 'DELETE';

/**
 * Deletes a saved build or tree, under the rest of its form: a word that unfolds the
 * warning and a field for the confirmation. Only a click on the button deletes, never Enter.
 */
export default function DeleteSection({
    noun,
    destroyUrl,
    token,
    onDeleted,
}: {
    noun: 'build' | 'tree';
    destroyUrl: string;
    token: string;
    onDeleted?: () => void;
}) {
    const { error, isDeleting, submit } = useDeleteBuild(
        noun,
        destroyUrl,
        token,
        onDeleted,
    );
    // A refused delete opens again after a reload, or nobody would read why.
    const [isOpen, setIsOpen] = useState(Boolean(error));
    const [typed, setTyped] = useState('');

    const cancel = () => {
        setIsOpen(false);
        setTyped('');
    };

    return (
        <div className="mt-4 border-t border-pewter-900 pt-4">
            {isOpen ? (
                <>
                    <p className="text-[#d9cdbd]">
                        The {noun} and its public page disappear right away.
                        There is no undo.
                    </p>
                    <TextField
                        autoFocus
                        autoComplete="off"
                        className="mt-3"
                        value={typed}
                        onChange={(event) => setTyped(event.target.value)}
                        onKeyDown={(event) => {
                            // Nor the surrounding editor's submit.
                            if (event.key === 'Enter') {
                                event.preventDefault();
                            }
                        }}
                        placeholder={`Type ${CONFIRMATION} to confirm`}
                        aria-label={`Type ${CONFIRMATION} to confirm`}
                    />
                    {error && <FormError>{error}</FormError>}
                    <div className="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3">
                        <Button
                            variant="destroy"
                            size="tall"
                            disabled={typed !== CONFIRMATION || isDeleting}
                            onClick={submit}
                        >
                            {isDeleting ? 'Deleting…' : 'Delete for good'}
                        </Button>
                        <Button size="tall" className="px-1" onClick={cancel}>
                            Cancel
                        </Button>
                    </div>
                </>
            ) : (
                <button
                    type="button"
                    onClick={() => setIsOpen(true)}
                    className="cursor-pointer text-blood-lit transition-colors duration-[120ms] outline-none hover:text-[#ffab9f] focus-visible:text-[#ffab9f]"
                >
                    Delete {noun}
                </button>
            )}
        </div>
    );
}
