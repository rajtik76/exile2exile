import { useState } from 'react';
import PobExportDialog from '@/components/PobExportDialog';
import type { PobExportSource } from '@/lib/pobExport';

/** The word that opens the export of a build, in the quiet row of its header. */
export default function PobExportTool({
    source,
    hasPhases,
}: {
    source: PobExportSource;
    hasPhases: boolean;
}) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                onClick={() => setIsOpen(true)}
                className="cursor-pointer text-ember-300 transition-colors duration-[120ms] outline-none hover:text-ember-400 focus-visible:text-ember-400"
            >
                Export to PoB
            </button>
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
