import { useEffect, useState } from 'react';
import Button from '@/components/ui/button';
import { TextField } from '@/components/ui/field';
import { FormError, FormModal, FormText } from '@/components/ui/FormSheet';
import { useCopy } from '@/hooks/use-copy';
import { track } from '@/lib/analytics';
import { requestPobExport } from '@/lib/pobExport';
import type { PobExport, PobExportSource } from '@/lib/pobExport';

/**
 * A build or a tree as a Path of Building code to copy, with what of it is not in the code
 * quite as it is here. The code is made as the dialog opens.
 */
export default function PobExportDialog({
    noun,
    source,
    hasPhases = false,
    onClose,
}: {
    noun: 'build' | 'tree';
    source: PobExportSource;
    hasPhases?: boolean;
    onClose: () => void;
}) {
    const [exported, setExported] = useState<PobExport | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [copyState, copy] = useCopy(exported?.code ?? '');

    useEffect(() => {
        const controller = new AbortController();

        requestPobExport(source, controller.signal)
            .then((result) => {
                track('pob-export', { noun, result: 'ok' });
                setExported(result);
            })
            .catch((reason: unknown) => {
                if (controller.signal.aborted) {
                    return;
                }

                track('pob-export', { noun, result: 'error' });
                setError(
                    reason instanceof Error
                        ? reason.message
                        : `This ${noun} could not be exported.`,
                );
            });

        return () => controller.abort();
        // Mount only: what was open when the author asked is what is exported.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <FormModal
            title="Export to Path of Building"
            onClose={onClose}
            footer={
                <>
                    <Button
                        variant="primary"
                        size="tall"
                        disabled={exported === null}
                        onClick={copy}
                    >
                        {copyState === 'copied'
                            ? 'Copied'
                            : copyState === 'failed'
                              ? 'Copy failed'
                              : 'Copy code'}
                    </Button>
                    <Button size="tall" className="px-1" onClick={onClose}>
                        Close
                    </Button>
                </>
            }
        >
            <FormText>
                In Path of Building 2 open Import/Export Build and paste the
                code there.{' '}
                {noun === 'tree'
                    ? 'It holds the passive tree and its jewels.'
                    : hasPhases && 'Every phase comes in as a loadout.'}
            </FormText>
            <TextField
                readOnly
                className="[&>input]:text-ellipsis"
                aria-label="Path of Building code"
                value={exported?.code ?? ''}
                placeholder={error === null ? 'Making the code…' : ''}
                onFocus={(event) => event.target.select()}
            />
            {error && <FormError>{error}</FormError>}
            {exported !== null && exported.leftOut.length > 0 && (
                <>
                    <h3 className="mt-5 text-[#fbe6cb]">
                        Not quite as in the {noun}
                    </h3>
                    <ul className="mt-1.5 text-[17px] text-[#d9cdbd]">
                        {exported.leftOut.map((line, index) => (
                            <li
                                key={index}
                                className="border-b border-pewter-900 py-2"
                            >
                                {line}
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </FormModal>
    );
}
