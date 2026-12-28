import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '@/lib/utils';

/**
 * Shared overlay surfaces: the full-screen Modal (slot editor), the BottomSheet of a
 * touch screen (a gem's description and actions) and the floating PopoverCard (item/mod
 * pickers, priority menu). All are floating layers, so they
 * carry the pewter frame and a shadow. Positioning of the popover is left to the
 * caller (it only styles the card); the modal owns its own backdrop.
 */

/** What every layer over the page does while it is open: the page behind it stands still, Escape closes it. */
function useModalShell(onClose: () => void): void {
    // Lock page scroll while it is open, so the background can't scroll behind
    // it (including middle-click autoscroll). Restored to its previous value on close.
    useEffect(() => {
        const { style } = document.body;
        const previous = {
            overflow: style.overflow,
            paddingRight: style.paddingRight,
        };
        // None on a phone, nor under another layer that has locked the page already.
        const scrollbar =
            window.innerWidth - document.documentElement.clientWidth;

        style.overflow = 'hidden';

        // The room of the scrollbar that goes with it, or the page would shift sideways.
        if (scrollbar > 0) {
            style.paddingRight = `${scrollbar}px`;
        }

        return () => {
            Object.assign(style, previous);
        };
    }, []);

    // Escape closes the same way the backdrop/✕ do - callers that need Escape to do
    // something other than an unconditional close (e.g. the slot editor's revert/clear
    // while an unresolved invalid value is being typed) implement that inside the
    // `onClose` they pass in, not here; Modal itself stays a dumb, reusable shell.
    useEffect(() => {
        function onKeyDown(event: KeyboardEvent): void {
            if (event.key === 'Escape') {
                // Tells a fullscreen tree under the layer that this Escape is taken.
                event.preventDefault();
                onClose();
            }
        }

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [onClose]);
}

export function Modal({
    onClose,
    children,
    className,
    fullScreenMobile = false,
}: {
    onClose: () => void;
    children: React.ReactNode;
    className?: string;
    /** Below `sm`, fill the viewport edge-to-edge (a sheet) instead of a floating card. */
    fullScreenMobile?: boolean;
}) {
    useModalShell(onClose);

    // Portalled to <body> so the modal escapes the planner's stacking context
    // (the wrapper sits at z-10 for the class backdrop) and layers above the
    // sticky site header - otherwise its top slides behind the nav.
    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            className={cn(
                'planner-reading fixed inset-0 z-[200] flex items-start justify-center overflow-y-auto',
                fullScreenMobile ? 'sm:p-4 sm:pt-12' : 'p-4 pt-12',
            )}
            style={{ background: 'rgba(5,8,12,0.78)' }}
            onClick={onClose}
        >
            <div
                className={cn(
                    'dialog w-full max-w-3xl bg-ink',
                    fullScreenMobile &&
                        'max-sm:min-h-dvh max-sm:max-w-none max-sm:border-0 max-sm:before:inset-x-0',
                    className,
                )}
                onClick={(event) => event.stopPropagation()}
            >
                {children}
            </div>
        </div>,
        document.body,
    );
}

/**
 * A sheet from the bottom of a touch screen: its content scrolls, its footer (the actions)
 * stays in reach of the thumb. A tap beside it, its cross and Escape close it.
 */
export function BottomSheet({
    label,
    title,
    footer,
    onClose,
    children,
}: {
    label: string;
    /** Left out where the content names itself. */
    title?: string;
    footer: React.ReactNode;
    onClose: () => void;
    children: React.ReactNode;
}) {
    useModalShell(onClose);

    if (typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            // Over the scroll-to-top button too, which sits where the actions are.
            className="planner-reading fixed inset-0 z-[10000] flex items-end justify-center"
            style={{ background: 'rgba(5,8,12,0.78)' }}
            onClick={onClose}
        >
            <div
                role="dialog"
                aria-modal
                aria-label={label}
                className="flex max-h-[85dvh] w-full max-w-xl flex-col border-t border-pewter-700 bg-[var(--pl-panel)]"
                onClick={(event) => event.stopPropagation()}
            >
                <div className="flex items-center gap-2 border-b border-[var(--pl-divider)] py-1 pr-1 pl-4">
                    <span className="min-w-0 flex-1 truncate font-display text-xl text-[var(--pl-text-strong)]">
                        {title}
                    </span>
                    <button
                        type="button"
                        aria-label="Close"
                        className="flex size-11 items-center justify-center text-[var(--pl-muted)]"
                        onClick={onClose}
                    >
                        ✕
                    </button>
                </div>
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                    {children}
                </div>
                <div className="border-t border-[var(--pl-divider)] p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                    {footer}
                </div>
            </div>
        </div>,
        document.body,
    );
}

export function PopoverCard({
    className,
    children,
    ...props
}: React.ComponentProps<'div'>) {
    return (
        <div
            className={cn(
                'border border-pewter-700 bg-[var(--pl-panel)] shadow-[0_18px_40px_-12px_#000]',
                className,
            )}
            {...props}
        >
            {children}
        </div>
    );
}
