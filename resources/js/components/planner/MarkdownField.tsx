import { Check, Pencil } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AddButton from '@/components/planner/AddButton';
import Excerpt from '@/components/planner/Excerpt';
import ReferencePicker from '@/components/planner/ReferencePicker';
import { useReferences } from '@/components/planner/ReferencesContext';
import RichText from '@/components/planner/RichText';
import { TextArea } from '@/components/ui/field';
import { insertToken } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';

const LINK =
    'inline-flex items-center gap-1.5 font-display text-[16px] text-mist transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300';

/**
 * A text of the plan (its description, a section's notes): it reads as others will see it,
 * and an "Edit" under it opens it for writing in its place, with a button to insert inline
 * gem/rune references at the caret. The stored value is plain Markdown-with-tokens.
 */
export default function MarkdownField({
    name,
    value,
    onChange,
    placeholder,
    maxLength,
    error,
    excerpt = false,
}: {
    /** What it is, in a word: "description", "note". */
    name: string;
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    maxLength?: number;
    /** Why it was refused; opens it for writing. */
    error?: string;
    /** Folds a long text to its first lines ({@link Excerpt}). */
    excerpt?: boolean;
}) {
    const [isEditing, setIsEditing] = useState(error !== undefined);
    const [knownError, setKnownError] = useState(error);
    const [pickerOpen, setPickerOpen] = useState(false);
    const textareaRef = useRef<HTMLTextAreaElement>(null);
    const pendingCaret = useRef<number | null>(null);
    const { addReference } = useReferences();
    const isEmpty = value.trim() === '';

    if (error !== knownError) {
        setKnownError(error);

        if (error !== undefined) {
            setIsEditing(true);
        }
    }

    // Restore the caret to just after an inserted token once the new value renders.
    useEffect(() => {
        if (pendingCaret.current !== null && textareaRef.current) {
            const caret = pendingCaret.current;
            textareaRef.current.focus();
            textareaRef.current.setSelectionRange(caret, caret);
            pendingCaret.current = null;
        }
    });

    function pick(reference: PlanReference): void {
        const element = textareaRef.current;
        const start = element ? element.selectionStart : value.length;
        const end = element ? element.selectionEnd : value.length;

        const { text, caret } = insertToken(value, start, end, reference);

        addReference(reference);
        pendingCaret.current = caret;
        onChange(text);
        setPickerOpen(false);
    }

    // Closed too: the same refusal of a second save changes nothing that would open it.
    const problem = error !== undefined && (
        <p className="pl-text-sm mt-1 mb-2 text-[var(--pl-danger-lit)]">
            {error}
        </p>
    );

    if (!isEditing) {
        return (
            <>
                {!isEmpty && (
                    <div className="refs-plain mb-2.5">
                        {excerpt ? (
                            <Excerpt>
                                <RichText text={value} />
                            </Excerpt>
                        ) : (
                            <RichText text={value} />
                        )}
                    </div>
                )}
                {problem}
                <button
                    type="button"
                    onClick={() => {
                        pendingCaret.current = value.length;
                        setIsEditing(true);
                    }}
                    className={LINK}
                >
                    <Pencil aria-hidden className="size-3.5" />
                    {isEmpty ? `Add a ${name}` : `Edit ${name}`}
                </button>
            </>
        );
    }

    return (
        <>
            <TextArea
                ref={textareaRef}
                aria-label={name}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={placeholder}
                rows={4}
                maxLength={maxLength}
                className="field-sizing-content max-h-[60vh] resize-none leading-normal"
            />
            {problem}
            <div className="mt-2 flex items-center gap-6">
                <button
                    type="button"
                    onClick={() => {
                        setPickerOpen(false);
                        setIsEditing(false);
                    }}
                    className={LINK}
                >
                    <Check aria-hidden className="size-4" />
                    Done
                </button>
                <div className="relative">
                    <AddButton
                        leadingPlus
                        title="Link a gem, rune or unique; Markdown works too"
                        className="h-7 border-transparent px-0 text-[16px] text-mist"
                        onClick={() => setPickerOpen((open) => !open)}
                    >
                        Reference
                    </AddButton>
                    {pickerOpen && (
                        <ReferencePicker
                            onPick={pick}
                            onClose={() => setPickerOpen(false)}
                        />
                    )}
                </div>
            </div>
        </>
    );
}
