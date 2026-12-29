import { usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import CloseButton from '@/components/planner/ui/CloseButton';
import { Modal } from '@/components/planner/ui/Overlay';
import Button from '@/components/ui/button';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';

const ACTION =
    'cursor-pointer text-ember-400 transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300';

/**
 * Hands the author the links and the token of a build, once: right after its first save,
 * which the server flashes. Only an answer closes it, not a click beside it or Escape, as
 * the token is the only key to the build.
 */
export default function SavedBuild({
    publicUrl,
    editUrl,
    token,
}: {
    publicUrl: string;
    editUrl: string;
    token: string;
}) {
    const id = useId();
    const { flash } = usePage();
    const [isClosed, setIsClosed] = useState(false);
    const [isShown, setIsShown] = useState(false);
    const publicLink = useAbsoluteUrl(publicUrl);
    const editLink = useAbsoluteUrl(editUrl);
    const close = () => setIsClosed(true);

    if (flash?.planCreated !== true || isClosed) {
        return null;
    }

    return (
        <Modal onClose={() => undefined} className="my-auto max-w-[900px]">
            <div
                role="dialog"
                aria-modal
                aria-labelledby={id}
                className="px-5 pt-7 pb-7 font-display sm:px-8"
            >
                <div className="flex items-center gap-4">
                    <h2
                        id={id}
                        className="text-[26px] leading-[1.1] text-[#fbe6cb] sm:text-[30px]"
                    >
                        Your build is saved
                    </h2>
                    <span
                        aria-hidden
                        className="h-px min-w-4 flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                    />
                    <CloseButton label="Close" onClick={close} />
                </div>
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
                <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-4">
                    <p className="min-w-0 flex-1 basis-64 text-[17px] leading-snug text-slate">
                        The token is the only key to edit this build. Save it
                        somewhere safe and keep it private.
                    </p>
                    <Button
                        variant="primary"
                        size="tall"
                        className="max-sm:w-full"
                        onClick={close}
                    >
                        Got it
                    </Button>
                </div>
            </div>
        </Modal>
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
    children?: React.ReactNode;
}) {
    const [state, copy] = useCopy(value);

    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-pewter-900 py-3 text-[18px]">
            <span className="w-full font-label text-[16px] tracking-[0.16em] text-[#f0d9b8] lowercase sm:w-[76px]">
                {label}
            </span>
            <span className="min-w-0 flex-1 truncate text-paper">{shown}</span>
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
