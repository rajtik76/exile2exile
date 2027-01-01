import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import Button from '@/components/ui/button';
import { FormModal } from '@/components/ui/FormSheet';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';
import { dropSavedDraft } from '@/lib/savedDraft';

const ACTION =
    'cursor-pointer text-ember-400 transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300';

export interface SavedLinksProps {
    noun: 'build' | 'tree';
    publicUrl: string;
    editUrl: string;
    token: string;
}

/**
 * Hands the author the links and the token of a build or a tree by itself once: right
 * after its first save, which the server flashes.
 */
export default function SavedLinks(props: SavedLinksProps) {
    const { flash } = usePage();
    const isFirstSave = flash?.firstSave === true;
    const [wasFirstSave, setWasFirstSave] = useState(isFirstSave);
    const [isOpen, setIsOpen] = useState(isFirstSave);

    // The flash only opens it: the next response of the server, such as the poll of the
    // patch status, comes without one, and the author may not have the token yet.
    if (isFirstSave !== wasFirstSave) {
        setWasFirstSave(isFirstSave);

        if (isFirstSave) {
            setIsOpen(true);
        }
    }

    useEffect(() => {
        if (isFirstSave) {
            dropSavedDraft();
        }
    }, [isFirstSave]);

    if (!isOpen) {
        return null;
    }

    return (
        <LinksForm
            {...props}
            title={`Your ${props.noun} is saved`}
            onClose={() => setIsOpen(false)}
        />
    );
}

/**
 * The links and the token. Only an answer closes it, not a click beside it or Escape, as
 * the token is the only key to what was saved.
 */
export function LinksForm({
    noun,
    title,
    publicUrl,
    editUrl,
    token,
    onClose,
    after,
}: SavedLinksProps & {
    title: string;
    onClose: () => void;
    /** What comes under all the rest. */
    after?: ReactNode;
}) {
    const [isShown, setIsShown] = useState(false);
    const publicLink = useAbsoluteUrl(publicUrl);
    const editLink = useAbsoluteUrl(editUrl);

    return (
        <FormModal
            title={title}
            onClose={onClose}
            mustAnswer
            after={after}
            footer={
                <>
                    <p className="min-w-0 flex-1 basis-64 text-[17px] leading-[1.35] text-slate">
                        The token is the only key to edit this {noun}. Save it
                        somewhere safe and keep it private.
                    </p>
                    <Button
                        variant="primary"
                        size="tall"
                        className="max-sm:w-full"
                        onClick={onClose}
                    >
                        Got it
                    </Button>
                </>
            }
        >
            <div className="mt-2">
                <Row label="Public" value={publicLink} copies="public link" />
                <Row label="Edit" value={editLink} copies="edit link" />
                <Row
                    label="Token"
                    value={token}
                    shown={isShown ? token : '•'.repeat(24)}
                    copies="edit token"
                >
                    <button
                        type="button"
                        onClick={() => setIsShown((shown) => !shown)}
                        className={ACTION}
                    >
                        {isShown ? 'Hide' : 'Show'}
                    </button>
                </Row>
            </div>
        </FormModal>
    );
}

function Row({
    label,
    value,
    shown = value,
    copies,
    children,
}: {
    label: string;
    value: string;
    /** What stands for the value, where it is not to be read over a shoulder. */
    shown?: string;
    /** What the button copies, for a screen reader. */
    copies: string;
    children?: ReactNode;
}) {
    const [state, copy] = useCopy(value);

    return (
        <div className="flex items-center gap-3.5 border-b border-pewter-900 py-3">
            <span className="w-[62px] shrink-0 font-label text-[16px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase sm:w-[72px]">
                {label}
            </span>
            {/* The address without what every one starts with. */}
            <span className="min-w-0 flex-1 truncate text-paper">
                {shown.replace(/^https?:\/\//, '')}
            </span>
            {children}
            <button
                type="button"
                aria-label={`Copy ${copies}`}
                onClick={copy}
                className={ACTION}
            >
                {state === 'copied'
                    ? 'Copied'
                    : state === 'failed'
                      ? 'Copy failed'
                      : 'Copy'}
            </button>
        </div>
    );
}
