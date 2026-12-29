import type { ReactNode } from 'react';
import Button from '@/components/ui/button';
import { TextField } from '@/components/ui/field';
import { FormError, FormModal, FormText } from '@/components/ui/FormSheet';
import { looksImportable } from '@/lib/pobCode';

/** Asks for a Path of Building code or link, for a build as for a tree. */
export default function ImportForm({
    code,
    onCode,
    error,
    isBusy,
    onSubmit,
    onClose,
    children,
}: {
    code: string;
    onCode: (code: string) => void;
    error: string | null;
    isBusy: boolean;
    onSubmit: () => void;
    onClose: () => void;
    /** What the import does to what is open. */
    children?: ReactNode;
}) {
    const isReady = !isBusy && looksImportable(code);

    return (
        <FormModal
            title="Import from Path of Building"
            onClose={onClose}
            footer={
                <>
                    <Button
                        variant="primary"
                        size="tall"
                        onClick={onSubmit}
                        disabled={!isReady}
                    >
                        {isBusy ? 'Importing…' : 'Import build'}
                    </Button>
                    <Button size="tall" className="px-1" onClick={onClose}>
                        Cancel
                    </Button>
                </>
            }
        >
            <FormText>
                Paste a PoB export code or a pobb.in link. {children}
            </FormText>
            <TextField
                autoFocus
                name="code"
                value={code}
                invalid={error !== null}
                onChange={(event) => onCode(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        // Never the surrounding editor's submit.
                        event.preventDefault();

                        if (isReady) {
                            onSubmit();
                        }
                    }
                }}
                placeholder="Code or link…"
                aria-label="Path of Building code or pobb.in link"
                autoComplete="off"
                spellCheck={false}
            />
            {error && <FormError>{error}</FormError>}
        </FormModal>
    );
}
