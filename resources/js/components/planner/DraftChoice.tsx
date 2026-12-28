import { useId } from 'react';
import { Modal } from '@/components/planner/ui/Overlay';
import { Heading } from '@/components/planner/ui/Text';
import Button from '@/components/ui/button';

/** Both ways out of a draft that was not made from the version saved now. */
export interface DraftDecision {
    openDraft: () => void;
    /** Drops the draft. */
    openSaved: () => void;
}

/**
 * Asks which version to open where the browser holds unsaved changes and another version
 * is saved. It closes by an answer alone: Escape or a click beside it would have to
 * choose for the author.
 */
export default function DraftChoice({
    noun,
    decision,
}: {
    noun: 'build' | 'tree';
    decision: DraftDecision;
}) {
    const id = useId();

    return (
        <Modal onClose={() => undefined} className="max-w-xl">
            <div
                role="alertdialog"
                aria-modal
                aria-labelledby={`${id}-title`}
                aria-describedby={`${id}-text`}
                className="flex flex-col gap-4 p-5"
            >
                <div id={`${id}-title`}>
                    <Heading>Which version do you want to open?</Heading>
                </div>
                <div
                    id={`${id}-text`}
                    className="pl-text-sm flex flex-col gap-2 text-[var(--pl-muted)]"
                >
                    <p>
                        This browser holds changes to this {noun} you have not
                        saved. The saved {noun} is a different version and may
                        be newer.
                    </p>
                    <p>
                        Opening the saved {noun} drops the unsaved changes. If
                        you open your changes and save them, they replace the
                        saved {noun}.
                    </p>
                </div>
                <div className="flex flex-wrap justify-end gap-2">
                    <Button variant="danger" onClick={decision.openSaved}>
                        Open the saved {noun}
                    </Button>
                    <Button
                        variant="primary"
                        autoFocus
                        onClick={decision.openDraft}
                    >
                        Open my unsaved changes
                    </Button>
                </div>
            </div>
        </Modal>
    );
}
