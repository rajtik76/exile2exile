import { useEffect, useRef, useState } from 'react';
import ImportForm from '@/components/ImportForm';
import { track } from '@/lib/analytics';
import { xsrfToken } from '@/lib/csrf';
import { reportCaught } from '@/lib/errorReport';
import { isPobbinLink } from '@/lib/pobCode';
import planner from '@/routes/planner';
import type { ImportReport, PlanData } from '@/types/planner';

/**
 * Seed a fresh plan from a Path of Building export. Paste a PoB export code or a
 * pobb.in link and the server decodes it into a plan - class, ascendancy, passive
 * tree, gems and equipment - which is loaded straight into the editor. Nothing is
 * saved: the import is throwaway until the author chooses to save the plan, so it
 * never leaves a stray build in the database. It sits above the class gallery so a
 * build can start from an import or from scratch.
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
        /** Names the import, for the save to store the code it was made from. */
        importId: string | null,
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
            track('pob-import', { noun: 'build', source, result });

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
                importId?: string;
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
                body.importId ?? null,
            );
        } catch (error) {
            if (signal.aborted) {
                return;
            }

            reportCaught('importing from Path of Building', error);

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
        <ImportForm
            code={code}
            onCode={setCode}
            error={error}
            isBusy={importing}
            onSubmit={() => void submit()}
            onClose={onClose}
        >
            {replacesDraft ? (
                <span role="alert" className="text-blood-lit">
                    You have an unsaved build open. Importing replaces it.
                </span>
            ) : (
                'Nothing is saved until you save the build.'
            )}
        </ImportForm>
    );
}
