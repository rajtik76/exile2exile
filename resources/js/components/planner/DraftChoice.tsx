import Button from '@/components/ui/button';
import { FormModal, FormText } from '@/components/ui/FormSheet';

/** Both ways out of a draft that was not made from the version saved now. */
export interface DraftDecision {
    openDraft: () => void;
    /** Drops the draft. */
    openSaved: () => void;
    /** Nothing is saved: the draft is of a new build, found after another one was deleted. */
    isUnsaved?: boolean;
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
    const { isUnsaved = false } = decision;

    return (
        <FormModal
            role="alertdialog"
            title={
                isUnsaved
                    ? `You have an unsaved ${noun}`
                    : 'Which version do you want to open?'
            }
            footer={
                <>
                    <Button
                        variant="primary"
                        size="tall"
                        autoFocus
                        onClick={decision.openDraft}
                    >
                        {isUnsaved ? `Open unsaved ${noun}` : 'Open my changes'}
                    </Button>
                    <Button
                        variant="outline"
                        size="tall"
                        onClick={decision.openSaved}
                    >
                        {isUnsaved
                            ? `Start a new ${noun}`
                            : `Open the saved ${noun}`}
                    </Button>
                </>
            }
        >
            <FormText>
                {isUnsaved
                    ? `This browser holds another ${noun} you have not saved. Starting a new one drops it.`
                    : `This browser holds changes to this ${noun} you have not saved. The saved ${noun} is a different version and may be newer. Opening the saved one drops your changes.`}
            </FormText>
        </FormModal>
    );
}
