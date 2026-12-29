import Button from '@/components/ui/button';
import { FormModal, FormText } from '@/components/ui/FormSheet';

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
    return (
        <FormModal
            role="alertdialog"
            title="Which version do you want to open?"
            footer={
                <>
                    <Button
                        variant="primary"
                        size="tall"
                        autoFocus
                        onClick={decision.openDraft}
                    >
                        Open my changes
                    </Button>
                    <Button
                        variant="outline"
                        size="tall"
                        onClick={decision.openSaved}
                    >
                        Open the saved {noun}
                    </Button>
                </>
            }
        >
            <FormText>
                This browser holds changes to this {noun} you have not saved.
                The saved {noun} is a different version and may be newer.
                Opening the saved one drops your changes.
            </FormText>
        </FormModal>
    );
}
