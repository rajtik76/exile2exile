import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { EDITOR_LABEL } from '@/components/planner/equipment/style';
import { cn } from '@/lib/utils';

/**
 * One section of the slot editor, under its label and a line that fades out. A click on
 * the label folds it, with its count (`meta`) still showing. On a phone the editor folds
 * the secondary ones by itself (`defaultOpen`), as the full form is one long scroll there.
 */
export default function EditorSection({
    label,
    meta,
    defaultOpen = true,
    children,
}: {
    label: string;
    meta?: React.ReactNode;
    defaultOpen?: boolean;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(defaultOpen);

    return (
        <div className="mt-6">
            <button
                type="button"
                onClick={() => setOpen((current) => !current)}
                aria-expanded={open}
                className="group mb-2 flex w-full cursor-pointer items-center gap-4 text-left outline-none"
            >
                <span
                    className={cn(
                        EDITOR_LABEL,
                        'transition-colors duration-[120ms] group-focus-visible:text-ember-300',
                    )}
                >
                    {label}
                </span>
                <span
                    aria-hidden
                    className="h-px min-w-4 flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                />
                {meta !== undefined && (
                    <span className="font-display text-[16px] text-mist">
                        {meta}
                    </span>
                )}
                {/* Out of the way until it is reached for, where there is a pointer to reach with. */}
                <ChevronDown
                    aria-hidden
                    className={cn(
                        'size-4 shrink-0 text-pewter-300 transition-transform group-hover:text-ember-300',
                        open
                            ? '[@media(hover:hover)]:hidden [@media(hover:hover)]:group-hover:block [@media(hover:hover)]:group-focus-visible:block'
                            : '-rotate-90',
                    )}
                />
            </button>
            {open && children}
        </div>
    );
}
