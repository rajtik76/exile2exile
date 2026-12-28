import { useEffect, useRef, useState } from 'react';
import { Panel } from '@/components/planner/ui/Panel';
import Button from '@/components/ui/button';
import { TextArea } from '@/components/ui/field';
import { track } from '@/lib/analytics';
import { xsrfToken } from '@/lib/csrf';
import { isPobbinLink, looksImportable } from '@/lib/pobCode';
import planner from '@/routes/planner';
import type { ImportReport, PlanData } from '@/types/planner';

/**
 * Seed a fresh plan from a Path of Building export. Paste a PoB export code or a
 * pobb.in link and the server decodes it into a plan - class, ascendancy, passive
 * tree, gems and equipment - which is loaded straight into the editor. Nothing is
 * saved: the import is throwaway until the author chooses to save the plan, so it
 * never leaves a stray build in the database. It sits above the class gallery so a
 * build can start from an import or from scratch. Rendered inside a modal opened from
 * the class gallery.
 *
 * Only the button-gating shape check runs here; the server is the authority on whether
 * a code actually decodes (and whether a pobb.in link resolves), surfacing its verdict
 * as the field error.
 */
export default function PobImportPanel({
    onImported,
    onClose,
    initialCode = '',
    replacesDraft = false,
}: {
    /** A code brought from the landing page; imported right away unless it would replace a draft. */
    initialCode?: string;
    /** Whether an unsaved build is open, which an import would overwrite. */
    replacesDraft?: boolean;
    onImported: (
        title: string,
        plan: PlanData,
        report: ImportReport,
        /**
         * The imported build's ascendancy display name, resolved server-side: the
         * mapped plan stores GGG's internal id, which the editor cannot name without
         * the passive tree it deliberately does not load up front.
         */
        ascendancyName: string | null,
    ) => void;
    onClose: () => void;
}) {
    const [code, setCode] = useState(initialCode);
    const [error, setError] = useState<string | null>(null);
    const [importing, setImporting] = useState(false);

    // Closing the panel drops the import, so a late answer cannot replace what the
    // author has started since.
    const request = useRef<AbortController | null>(null);

    async function submit(): Promise<void> {
        const controller = new AbortController();
        const { signal } = controller;
        request.current = controller;

        setImporting(true);
        setError(null);

        const source = isPobbinLink(code) ? 'pobbin' : 'code';
        const report = (result: string): void =>
            track('pob-import', { source, result });

        try {
            const response = await fetch(planner.import.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
                signal,
                body: JSON.stringify({ code }),
            });

            if (response.status === 422) {
                report('invalid');

                const body = await response.json().catch(() => ({}));

                setError(
                    body.errors?.code?.[0] ??
                        'This build could not be imported.',
                );

                return;
            }

            if (!response.ok) {
                report('error');
                setError('This build could not be imported.');

                return;
            }

            const body = (await response.json()) as {
                title: string;
                plan: PlanData;
                dropped?: ImportReport['dropped'];
                leftOut?: string[];
                ascendancyName?: string | null;
            };

            if (signal.aborted) {
                return;
            }

            report('ok');
            onImported(
                body.title,
                body.plan,
                {
                    dropped: body.dropped ?? [],
                    leftOut: body.leftOut ?? [],
                },
                body.ascendancyName ?? null,
            );
        } catch {
            if (signal.aborted) {
                return;
            }

            report('network');
            setError('The import could not be reached. Try again.');
        } finally {
            if (!signal.aborted) {
                setImporting(false);
            }
        }
    }

    useEffect(() => {
        if (initialCode !== '' && !replacesDraft) {
            // Starting the request flips the busy state; it is the point of the mount.
            // eslint-disable-next-line react-hooks/set-state-in-effect
            void submit();
        }

        return () => request.current?.abort();
        // Mount only: the code handed over is imported once.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <Panel
            title="Import from Path of Building"
            className="px-5 before:hidden"
            action={
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="Close"
                    className="inline-flex size-6 items-center justify-center rounded-[var(--pl-radius)] text-mist transition-colors duration-[120ms] hover:text-paper focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400"
                >
                    <svg
                        viewBox="0 0 16 16"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        strokeLinecap="round"
                        className="size-4"
                    >
                        <path d="M4 4l8 8M12 4l-8 8" />
                    </svg>
                </button>
            }
        >
            {/* Not a <form>: the whole planner editor is already one form, and HTML
            forbids nesting them. The button posts directly. */}
            <div className="flex flex-col gap-3">
                <p className="pl-text-sm text-[var(--pl-muted)]">
                    Paste a PoB export code or a pobb.in link to start from an
                    existing build. Nothing is saved until you save the plan.
                </p>
                {replacesDraft && (
                    <p
                        role="alert"
                        className="pl-text-sm text-[var(--pl-danger-lit)]"
                    >
                        You have an unsaved build open. Importing replaces it.
                    </p>
                )}
                <TextArea
                    name="code"
                    value={code}
                    onChange={(event) => setCode(event.target.value)}
                    placeholder="Path of Building export code, or https://pobb.in/…"
                    rows={4}
                    spellCheck={false}
                    className="font-mono"
                />
                {error && (
                    <p className="pl-text-sm text-[var(--pl-danger-lit)]">
                        {error}
                    </p>
                )}
                <div className="flex justify-end">
                    <Button
                        type="button"
                        variant="primary"
                        onClick={submit}
                        disabled={importing || !looksImportable(code)}
                    >
                        {importing ? 'Importing…' : 'Import build'}
                    </Button>
                </div>
            </div>
        </Panel>
    );
}
