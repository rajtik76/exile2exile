import { useState } from 'react';
import PobExportDialog from '@/components/PobExportDialog';
import Button from '@/components/ui/button';
import type { PobExportSource } from '@/lib/pobExport';

/** The button that opens the export of a build, among the actions of its header. */
export default function PobExportTool({
    source,
    hasPhases,
    isEmpty = false,
}: {
    source: PobExportSource;
    hasPhases: boolean;
    /** Nothing is planned yet, so there is nothing to export. */
    isEmpty?: boolean;
}) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <>
            <Button
                variant="outline"
                size="tall"
                className="max-lg:grow"
                disabled={isEmpty}
                title={isEmpty ? 'Nothing to export yet' : undefined}
                onClick={() => setIsOpen(true)}
            >
                <svg
                    aria-hidden
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.4"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    className="size-[0.9em] shrink-0"
                >
                    <path d="M8 10 V2 M5 5 L8 2 L11 5 M2.5 9 V13.5 H13.5 V9" />
                </svg>
                PoB code
            </Button>
            {isOpen && (
                <PobExportDialog
                    noun="build"
                    source={source}
                    hasPhases={hasPhases}
                    onClose={() => setIsOpen(false)}
                />
            )}
        </>
    );
}
