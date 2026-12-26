import { useState } from 'react';

/**
 * One collapsible section of the slot editor. The header is the section label
 * (brighter than the plain field labels) plus an optional
 * right-aligned meta hint that stays visible while collapsed (e.g. the affix
 * counts), so a folded section still says what it holds. Sections default open
 * on desktop; the editor passes `defaultOpen={false}` for secondary sections on
 * mobile, where the full form would otherwise be one long scroll.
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
        <div>
            <button
                type="button"
                onClick={() => setOpen((current) => !current)}
                aria-expanded={open}
                className="mb-1.5 flex w-full items-center justify-between gap-2 text-left"
            >
                <span className="flex items-center gap-2 font-label text-lg tracking-[0.06em] text-paper">
                    <span
                        aria-hidden
                        className="inline-block w-2 text-pewter-300 transition-transform"
                        style={{
                            transform: open ? 'rotate(90deg)' : undefined,
                        }}
                    >
                        ▸
                    </span>
                    {label}
                </span>
                {meta !== undefined && (
                    <span className="pl-text-sm text-pewter-300">{meta}</span>
                )}
            </button>
            {open && children}
        </div>
    );
}
