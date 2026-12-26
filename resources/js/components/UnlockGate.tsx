import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { LABEL } from '@/components/passive-tree/chrome';

/**
 * The gate in front of a saved tree's or build's editor: its secret edit token
 * is entered here, in a POST form, and verified server-side - so it never
 * travels in a URL (and its logs, history or referrers). On success the session
 * is unlocked and the editor opens.
 */
export default function UnlockGate({
    eyebrow,
    emblem = null,
    action,
    onUnlocked,
    backLink = null,
    children,
}: {
    eyebrow: string;
    /** Picture beside the heading, e.g. the class portrait. */
    emblem?: ReactNode;
    /** URL the token is posted to. */
    action: string;
    onUnlocked: () => void;
    backLink?: ReactNode;
    /** What is locked and which token opens it. */
    children: ReactNode;
}) {
    const form = useForm({ token: '' });
    const error = form.errors.token;

    function submit(event: React.FormEvent): void {
        event.preventDefault();
        form.post(action, { preserveScroll: true, onSuccess: onUnlocked });
    }

    return (
        <div className="mx-auto max-w-xl px-4 pt-[clamp(3rem,14vh,9rem)] pb-28 font-display">
            <div className="dialog bg-ink px-5 py-6 sm:px-8 sm:py-8">
                <header className="flex items-center gap-4">
                    {emblem}
                    <div className="min-w-0">
                        <p className={LABEL}>{eyebrow}</p>
                        <h1 className="mt-0.5 text-[34px] leading-[1.15] text-paper">
                            Unlock to edit
                        </h1>
                    </div>
                </header>

                <p className="mt-4 text-lg text-bone">{children}</p>

                <form onSubmit={submit} className="mt-5">
                    <div
                        className={`field-line ${error ? 'field-line-bad' : ''}`}
                    >
                        <input
                            autoFocus
                            type="password"
                            name="token"
                            autoComplete="off"
                            value={form.data.token}
                            onChange={(event) =>
                                form.setData('token', event.target.value)
                            }
                            placeholder="Paste your edit token…"
                            aria-label="Edit token"
                            aria-invalid={error ? true : undefined}
                        />
                    </div>

                    {error && (
                        <p className="mt-2 text-base text-blood-lit">{error}</p>
                    )}

                    <div className="mt-6 flex items-center gap-5">
                        <button
                            type="submit"
                            disabled={
                                form.processing || form.data.token.trim() === ''
                            }
                            className="btn btn-copper btn-display"
                        >
                            {form.processing ? 'Unlocking…' : 'Unlock'}
                        </button>
                        {backLink}
                    </div>
                </form>
            </div>
        </div>
    );
}
