import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { LABEL } from '@/components/passive-tree/chrome';
import Button from '@/components/ui/button';
import { TextField } from '@/components/ui/field';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';

/**
 * Everything minted once a tree or a build is saved, as a keyring of ledger
 * rows: the public read link (safe to share), the edit page link (lands on the
 * unlock form) and the secret edit token, masked until revealed. The footer is
 * the danger zone: deleting asks for the token to be re-typed, and the DELETE
 * request body is the only place the secret ever travels - never a URL, so it
 * cannot reach logs, history or referrers.
 */
export default function BuildLinks({
    publicUrl,
    editUrl,
    editToken,
    destroyUrl,
    onDeleted,
}: {
    publicUrl: string;
    editUrl: string | null;
    editToken: string | null;
    /** Where the DELETE goes; without it the danger zone is left out. */
    destroyUrl: string | null;
    onDeleted?: () => void;
}) {
    // A failed delete redirects back with a token error; when that lands after a
    // full page reload this component remounts, so the danger confirm must reopen
    // itself - otherwise the feedback would be invisible.
    const pageErrors = usePage().props.errors as Record<string, string>;
    const [deleting, setDeleting] = useState(() => Boolean(pageErrors?.token));

    return (
        <>
            <div className="px-5 pb-2">
                <LinkRow
                    label="Public"
                    url={publicUrl}
                    copyLabel="Copy public link"
                    divider={editUrl !== null || editToken !== null}
                />
                {editUrl && (
                    <LinkRow
                        label="Edit"
                        url={editUrl}
                        copyLabel="Copy edit link"
                        divider={editToken !== null}
                    />
                )}
                {editToken && (
                    <Row label="Token">
                        <TokenValue token={editToken} />
                        <CopyButton text={editToken} label="Copy edit token" />
                        <p className="w-full font-display text-base text-mist">
                            The only key to edit this build - save it somewhere
                            safe and keep it private.
                        </p>
                    </Row>
                )}
            </div>

            {destroyUrl && editToken && (
                <div className="border-t border-pewter-900 px-5 py-3.5">
                    {deleting ? (
                        <DeleteConfirm
                            destroyUrl={destroyUrl}
                            onDeleted={onDeleted}
                            onCancel={() => setDeleting(false)}
                        />
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p className="font-display text-base text-bone">
                                Danger zone - deleting is permanent.
                            </p>
                            <Button
                                variant="danger"
                                onClick={() => setDeleting(true)}
                            >
                                Delete build
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </>
    );
}

/** A saved address with its copy action, shown and copied as an absolute URL. */
function LinkRow({
    label,
    url,
    copyLabel,
    divider,
}: {
    label: string;
    url: string;
    copyLabel: string;
    divider: boolean;
}) {
    const resolved = useAbsoluteUrl(url);

    return (
        <Row label={label} divider={divider}>
            <a
                href={url}
                className="min-w-0 flex-1 truncate font-display text-lg text-paper transition-colors duration-[120ms] hover:text-ember-300"
            >
                {resolved}
            </a>
            <CopyButton text={resolved} label={copyLabel} />
        </Row>
    );
}

/**
 * One ledger row: a small-caps label and its value + action. On a phone the
 * label takes the full first line and the value wraps beneath it; from `sm`
 * up they sit side by side.
 */
function Row({
    label,
    divider = false,
    children,
}: {
    label: string;
    divider?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div
            className={`flex flex-wrap items-center gap-x-3 gap-y-1.5 py-3 ${divider ? 'border-b border-pewter-900' : ''}`}
        >
            <span className={`w-full shrink-0 sm:w-16 ${LABEL}`}>{label}</span>
            {children}
        </div>
    );
}

const COPY_VARIANT = {
    idle: 'ghost',
    copied: 'done',
    failed: 'danger',
} as const;

/**
 * Copy with unmissable feedback: the button flips to "Copied ✓" for a moment (or
 * reports the rare failure), with a hidden-textarea fallback for contexts where
 * the async clipboard API is unavailable.
 */
function CopyButton({
    text,
    label,
}: {
    text: string;
    /** Accessible name naming WHAT is copied - the visible text stays "Copy". */
    label: string;
}) {
    const [state, setState] = useState<'idle' | 'copied' | 'failed'>('idle');

    function flash(next: 'copied' | 'failed'): void {
        setState(next);
        window.setTimeout(() => setState('idle'), 1800);
    }

    function fallbackCopy(): void {
        const area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();

        try {
            flash(document.execCommand('copy') ? 'copied' : 'failed');
        } catch {
            flash('failed');
        } finally {
            area.remove();
        }
    }

    function copy(): void {
        if (!navigator.clipboard?.writeText) {
            fallbackCopy();

            return;
        }

        navigator.clipboard
            .writeText(text)
            .then(() => flash('copied'))
            .catch(fallbackCopy);
    }

    return (
        <Button
            variant={COPY_VARIANT[state]}
            onClick={copy}
            title="Copy to clipboard"
            aria-label={label}
            // Fixed width, "Copy failed" (its longest label) sized with room to
            // spare: the label swaps on click, and a resizing button mid-click
            // reads as layout jitter to a human and as an unstable click target
            // to Playwright, which can then redispatch the click as a retry.
            className="min-w-[6.5rem] justify-end"
        >
            {state === 'copied'
                ? 'Copied ✓'
                : state === 'failed'
                  ? 'Copy failed'
                  : 'Copy'}
        </Button>
    );
}

/** The token, masked until the author asks for it - shoulder-surf safe by default. */
function TokenValue({ token }: { token: string }) {
    const [shown, setShown] = useState(false);

    return (
        <button
            type="button"
            onClick={() => setShown((value) => !value)}
            title={shown ? 'Hide token' : 'Reveal token'}
            className="min-w-0 flex-1 cursor-pointer truncate text-left font-display text-lg text-paper transition-colors duration-[120ms] hover:text-ember-300"
        >
            {shown ? token : '•'.repeat(24) + '  (click to reveal)'}
        </button>
    );
}

/**
 * The delete confirmation. The token is re-typed here and travels only in the
 * DELETE request body; a native confirm is the final stop on top of it. NOT a
 * <form>: the whole build editor already is one, and the browser drops a nested
 * form (its submit would save instead of delete).
 */
function DeleteConfirm({
    destroyUrl,
    onDeleted,
    onCancel,
}: {
    destroyUrl: string;
    onDeleted?: () => void;
    onCancel: () => void;
}) {
    const form = useForm({ token: '' });
    const [shown, setShown] = useState(false);
    // After a full reload the fresh form has no errors yet - fall back to the
    // page-level error the failed delete flashed.
    const pageErrors = usePage().props.errors as Record<string, string>;
    const error = form.errors.token ?? pageErrors?.token;

    const ready = !form.processing && form.data.token.trim() !== '';

    function submit(): void {
        // A last native stop on top of the re-typed token: deleting is irreversible.
        if (
            !window.confirm(
                'Really delete this build for good? There is no undo.',
            )
        ) {
            return;
        }

        form.delete(destroyUrl, {
            preserveScroll: true,
            onSuccess: onDeleted,
        });
    }

    return (
        <div className="flex flex-col gap-2 font-display text-base">
            <p className="text-xl text-blood-lit">
                Delete this build permanently?
            </p>
            <p className="text-bone">
                The build, its public page and its edit access disappear
                immediately. <strong>There is no undo</strong> - nobody can
                bring it back, not even with the token. Paste the edit token to
                confirm.
            </p>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                <TextField
                    className="min-w-40 flex-1 basis-full sm:basis-0"
                    invalid={Boolean(error)}
                    autoFocus
                    type={shown ? 'text' : 'password'}
                    autoComplete="off"
                    value={form.data.token}
                    onChange={(event) =>
                        form.setData('token', event.target.value)
                    }
                    onKeyDown={(event) => {
                        // Never the surrounding editor's submit.
                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (ready) {
                                submit();
                            }
                        }
                    }}
                    placeholder="Edit token…"
                    aria-label="Edit token"
                >
                    <button
                        type="button"
                        onClick={() => setShown((value) => !value)}
                        className="cursor-pointer text-mist transition-colors duration-[120ms] hover:text-paper"
                    >
                        {shown ? 'Hide' : 'Show'}
                    </button>
                </TextField>
                <Button variant="destroy" onClick={submit} disabled={!ready}>
                    {form.processing ? 'Deleting…' : 'Delete for good'}
                </Button>
                <Button onClick={onCancel}>Cancel</Button>
            </div>
            {error && <p className="text-blood-lit">{error}</p>}
        </div>
    );
}
