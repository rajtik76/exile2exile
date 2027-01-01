import { useId } from 'react';
import type { ReactNode } from 'react';
import { MEDALLION } from '@/components/passive-tree/chrome';
import CloseButton from '@/components/planner/ui/CloseButton';
import { Modal } from '@/components/planner/ui/Overlay';
import { classPortraitUrl, useClassCatalog } from '@/lib/classCatalog';

/**
 * The one form of the site: a title over a line that fades out, what it says or asks for,
 * and its answers. {@link FormModal} opens it over a page, {@link FormPage} is a page of it
 * alone.
 */

interface FormSheetProps {
    title: string;
    /** The class or ascendancy it is about, drawn beside the title. */
    portrait?: string | null;
    children: ReactNode;
    /** Its answers, the main one first. */
    footer?: ReactNode;
    /** What comes under the answers. */
    after?: ReactNode;
}

function FormSheet({
    title,
    titleId,
    portrait = null,
    onClose,
    children,
    footer,
    after,
    level: Heading,
}: FormSheetProps & {
    titleId?: string;
    onClose?: () => void;
    level: 'h1' | 'h2';
}) {
    return (
        <div className="px-5 pt-6 pb-7 font-display text-[18px] leading-[1.4] sm:px-[30px]">
            <div className="flex items-center gap-4">
                {portrait && (
                    <span
                        className={`${MEDALLION} size-[52px] border-2 border-pewter-300`}
                    >
                        <img alt="" src={portrait} className="size-full" />
                    </span>
                )}
                <Heading
                    id={titleId}
                    className="min-w-0 text-[26px] leading-[1.1] [overflow-wrap:anywhere] text-[#fbe6cb] sm:text-[30px]"
                >
                    {title}
                </Heading>
                <span
                    aria-hidden
                    className="h-px min-w-4 flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                />
                {onClose && <CloseButton label="Close" onClick={onClose} />}
            </div>
            {children}
            {footer && (
                <div className="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3">
                    {footer}
                </div>
            )}
            {after}
        </div>
    );
}

/** What a form says, over its fields. */
export function FormText({ children }: { children: ReactNode }) {
    return (
        <p className="mt-3.5 text-[#d9cdbd] [&+&]:mt-2.5 [&+:not(p)]:mt-4">
            {children}
        </p>
    );
}

/** Why a form was refused, under its field. */
export function FormError({ children }: { children: ReactNode }) {
    return (
        <p role="alert" className="mt-2 text-[17px] text-blood-lit">
            {children}
        </p>
    );
}

export function FormModal({
    onClose,
    mustAnswer = false,
    role = 'dialog',
    ...sheet
}: FormSheetProps & {
    /** Its cross; without one only an answer closes it. */
    onClose?: () => void;
    /** Neither a click beside it nor Escape closes it. */
    mustAnswer?: boolean;
    role?: 'dialog' | 'alertdialog';
}) {
    const id = useId();

    return (
        <Modal
            onClose={mustAnswer || !onClose ? () => undefined : onClose}
            className="my-auto max-w-[640px]"
        >
            <div role={role} aria-modal aria-labelledby={id}>
                <FormSheet
                    {...sheet}
                    titleId={id}
                    onClose={onClose}
                    level="h2"
                />
            </div>
        </Modal>
    );
}

/** The form as a page of its own, over the dimmed portrait of the build it is about. */
export function FormPage({
    className = null,
    ascendancy = null,
    ...sheet
}: Omit<FormSheetProps, 'portrait'> & {
    className?: string | null;
    /** By its name or GGG's internal id. */
    ascendancy?: string | null;
}) {
    const { classes } = useClassCatalog();
    const portrait =
        classes && className
            ? classPortraitUrl(classes, className, ascendancy)
            : null;

    return (
        <div className="relative flex min-h-[calc(100dvh-var(--masthead-h))] items-center justify-center overflow-hidden px-4 py-10">
            {portrait && (
                <img
                    alt=""
                    src={portrait}
                    className="form-page-portrait pointer-events-none absolute -top-[190px] left-1/2 w-[1200px] max-w-none -translate-x-1/2 opacity-40 select-none"
                />
            )}
            <div className="sheet w-full max-w-[640px]">
                <FormSheet {...sheet} portrait={portrait} level="h1" />
            </div>
        </div>
    );
}
