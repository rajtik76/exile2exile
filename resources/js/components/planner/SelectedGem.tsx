import { useEffect, useRef, useState } from 'react';
import { BottomSheet } from '@/components/planner/ui/Overlay';
import Button from '@/components/ui/button';
import { SelectInput } from '@/components/ui/field';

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
    // Moved by its own button: arrow keys on a closed select already change its value.
    const [destination, setDestination] = useState('');
    const isBar = details === undefined;

    useEffect(() => {
        if (!isBar || held) {
            return;
        }

        // On the click, not the press: closing moves what is under the bar, and a press on
        // something that moves away before the release clicks nothing.
        const onClick = (event: MouseEvent): void => {
            if (!barRef.current?.contains(event.target as Node)) {
                onClose();
            }
        };
        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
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

    const actions = (
        <>
            {values}
            <div className={isBar ? 'flex gap-2' : 'flex basis-full gap-2'}>
                <SelectInput
                    aria-label="Move to"
                    className={
                        isBar ? 'w-auto max-w-56' : 'min-w-0 flex-1 py-2.5'
                    }
                    value={destination}
                    disabled={destinations.length === 0}
                    onChange={(event) => setDestination(event.target.value)}
                >
                    <option value="" disabled>
                        Move to…
                    </option>
                    {destinations.map(({ label }, index) => (
                        <option key={index} value={index}>
                            {label}
                        </option>
                    ))}
                </SelectInput>
                <Button
                    disabled={destination === ''}
                    onClick={() => destinations[Number(destination)]?.move()}
                >
                    Move
                </Button>
            </div>
            {fixedBy !== undefined ? (
                <span className="pl-text-sm text-[var(--pl-muted)]">
                    From {fixedBy}, can't be removed
                </span>
            ) : (
                <>
                    <Button
                        className={isBar ? undefined : 'flex-1'}
                        onClick={(event) => onChange(event.currentTarget)}
                    >
                        Change
                    </Button>
                    <Button
                        variant="danger"
                        className={isBar ? undefined : 'flex-1'}
                        onClick={onRemove}
                    >
                        {removeLabel}
                    </Button>
                </>
            )}
        </>
    );

    if (!isBar) {
        return (
            <BottomSheet
                label={`Selected gem: ${name}`}
                title={details ? undefined : name}
                onClose={onClose}
                footer={
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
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
            className="sticky bottom-2 z-10 flex w-full flex-wrap items-center gap-2 border border-pewter-700 bg-ink p-2"
        >
            <span className="pl-text-lg min-w-48 flex-1 truncate px-1 text-[var(--pl-text-strong)]">
                {name}
            </span>
            {actions}
            <Button icon title="Close" onClick={onClose}>
                ✕
            </Button>
        </div>
    );
}
