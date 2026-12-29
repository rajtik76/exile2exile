import { useEffect, useRef } from 'react';
import CloseButton from '@/components/planner/ui/CloseButton';
import { MenuActions } from '@/components/planner/ui/Menu';
import { BottomSheet } from '@/components/planner/ui/Overlay';
import Button from '@/components/ui/button';

/** A place the picked gem can go to, and what takes it there. */
export interface GemDestination {
    label: string;
    move: () => void;
}

/**
 * What can be done with the gem picked in the skills window: move it, change it, remove
 * it, all without dragging. A bar at the foot of the window, closed by a click elsewhere
 * or Escape; on a touch screen (`details` given) a sheet from the bottom of the screen
 * with the gem's description over the actions, as there is no hover to show it.
 */
export default function SelectedGem({
    name,
    kind,
    icon,
    details,
    values,
    destinations,
    removeLabel,
    fixedBy,
    held = false,
    onChange,
    onRemove,
    onClose,
}: {
    name: string;
    /** What sort of gem it is, said under its name. */
    kind: string;
    icon?: string | null;
    details?: React.ReactNode;
    /** The fields of its level and quality, where it has any. */
    values?: React.ReactNode;
    destinations: GemDestination[];
    removeLabel: string;
    /** What gives the gem, which then is neither changed nor removed. */
    fixedBy?: string;
    /** Keeps the bar open while something it opened (the gem picker) is in front. */
    held?: boolean;
    onChange: (anchor: HTMLElement) => void;
    onRemove: () => void;
    onClose: () => void;
}) {
    const barRef = useRef<HTMLDivElement>(null);
    const isBar = details === undefined;

    useEffect(() => {
        if (!isBar || held) {
            return;
        }

        // On the click, not the press: closing moves what is under the bar, and a press on
        // something that moves away before the release clicks nothing.
        const onClick = (event: MouseEvent): void => {
            const target = event.target as Element;

            // The menu of its places is drawn at the end of the page.
            if (
                !barRef.current?.contains(target) &&
                !target.closest('[role="menu"]')
            ) {
                onClose();
            }
        };
        const onKeyDown = (event: KeyboardEvent): void => {
            // An open menu takes the Escape for itself.
            if (event.key === 'Escape' && !event.defaultPrevented) {
                onClose();
            }
        };

        document.addEventListener('click', onClick, true);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('click', onClick, true);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [isBar, held, onClose]);

    const move = (
        <MenuActions
            label="Move to"
            actions={destinations.map(({ label, move: run }) => ({
                label,
                run,
            }))}
            className={isBar ? undefined : 'min-h-11 px-1'}
        />
    );
    const changes = fixedBy === undefined && (
        <>
            <Button
                className={isBar ? 'px-0' : 'min-h-11'}
                onClick={(event) => onChange(event.currentTarget)}
            >
                Change
            </Button>
            <Button
                variant="danger"
                aria-label={removeLabel}
                className={isBar ? 'px-0' : 'min-h-11'}
                onClick={onRemove}
            >
                Remove
            </Button>
        </>
    );
    const note =
        fixedBy === undefined ? kind : `From ${fixedBy}, can't be removed`;

    if (!isBar) {
        return (
            <BottomSheet
                label={`Selected gem: ${name}`}
                title={details ? undefined : name}
                onClose={onClose}
                footer={
                    <div className="flex flex-col gap-3">
                        {values}
                        {fixedBy !== undefined && (
                            <p className="font-display text-[16px] text-mist">
                                {note}
                            </p>
                        )}
                        <div className="flex items-center justify-between gap-4">
                            {move}
                            {changes}
                        </div>
                    </div>
                }
            >
                {details}
            </BottomSheet>
        );
    }

    return (
        <div
            ref={barRef}
            role="group"
            aria-label={`Selected gem: ${name}`}
            className="sheet sticky bottom-2 z-10 flex w-full flex-wrap items-center gap-x-4 gap-y-3 py-3.5 pr-4 pl-[18px] max-lg:bottom-[calc(var(--section-bar-h)+8px)] xl:gap-x-5"
        >
            {icon && (
                <img
                    src={icon}
                    alt=""
                    className="size-[52px] shrink-0 rounded-full border-2 border-pewter-300 object-cover"
                />
            )}
            <span className="min-w-44 flex-1 font-display leading-[1.15]">
                <span className="block text-[25px] text-[#fbe6cb]">{name}</span>
                <span className="mt-0.5 block text-[16px] text-mist">
                    {note}
                </span>
            </span>
            {values}
            <span className="ml-auto flex items-center gap-5">
                <span
                    aria-hidden
                    className="h-[34px] w-px bg-pewter-700 max-xl:hidden"
                />
                {move}
                {changes}
                <CloseButton label="Close" onClick={onClose} />
            </span>
        </div>
    );
}
