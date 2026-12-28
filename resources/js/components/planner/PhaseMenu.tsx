import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import {
    ArrowDown,
    ArrowUp,
    Ellipsis,
    Pencil,
    Plus,
    Rows3,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** The class of the menu, which is drawn at the end of the page. */
export const PHASE_MENU = 'phase-menu';

/** What the author can do with the open phase, and with the phases as such. */
export default function PhaseMenu({
    position,
    count,
    onMove,
    onRename,
    onAdd,
    onRemove,
    onDropPhases,
}: {
    /** The open phase's place among all, from 1. */
    position: number;
    count: number;
    onMove: (direction: 'left' | 'right') => void;
    onRename: () => void;
    /** Absent once no more fit. */
    onAdd?: () => void;
    onRemove: () => void;
    onDropPhases?: () => void;
}) {
    return (
        <DropdownMenu.Root modal={false}>
            <DropdownMenu.Trigger
                aria-label="Phase tools"
                title="Phase tools"
                className="inline-flex size-9 items-center justify-center text-bone transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300 data-[state=open]:text-ember-300"
            >
                <Ellipsis className="size-5" />
            </DropdownMenu.Trigger>
            <DropdownMenu.Portal>
                <DropdownMenu.Content
                    align="end"
                    sideOffset={6}
                    className={`${PHASE_MENU} dialog z-[95] w-56`}
                >
                    <DropdownMenu.Label className="border-b border-line px-4 pt-3 pb-2.5 font-label text-[15px] tracking-[0.06em] text-pewter-300">
                        Phase {position} of {count}
                    </DropdownMenu.Label>
                    {/* Stays open, for a phase moved by more places. */}
                    <MenuItem
                        icon={ArrowUp}
                        disabled={position <= 1}
                        keepOpen
                        onSelect={() => onMove('left')}
                    >
                        Move up
                    </MenuItem>
                    <MenuItem
                        icon={ArrowDown}
                        disabled={position >= count}
                        keepOpen
                        onSelect={() => onMove('right')}
                    >
                        Move down
                    </MenuItem>
                    <MenuItem icon={Pencil} onSelect={onRename}>
                        Rename
                    </MenuItem>
                    <MenuItem
                        icon={Trash2}
                        danger
                        disabled={count < 2}
                        onSelect={onRemove}
                    >
                        Delete
                    </MenuItem>
                    <DropdownMenu.Separator className="h-px bg-line" />
                    {onAdd && (
                        <MenuItem icon={Plus} onSelect={onAdd}>
                            Add new phase
                        </MenuItem>
                    )}
                    {onDropPhases && (
                        <MenuItem icon={Rows3} onSelect={onDropPhases}>
                            No phases
                        </MenuItem>
                    )}
                </DropdownMenu.Content>
            </DropdownMenu.Portal>
        </DropdownMenu.Root>
    );
}

function MenuItem({
    icon: Icon,
    danger = false,
    disabled = false,
    keepOpen = false,
    onSelect,
    children,
}: {
    icon: LucideIcon;
    danger?: boolean;
    disabled?: boolean;
    keepOpen?: boolean;
    onSelect: () => void;
    children: string;
}) {
    return (
        <DropdownMenu.Item
            disabled={disabled}
            onSelect={(event) => {
                if (keepOpen) {
                    event.preventDefault();
                }

                onSelect();
            }}
            className={`flex cursor-pointer items-center gap-3 px-4 py-2.5 font-display text-[17px] outline-none data-[disabled]:cursor-default data-[disabled]:opacity-35 data-[highlighted]:bg-stone-800 ${danger ? 'text-blood-lit' : 'text-paper data-[highlighted]:text-ember-300'}`}
        >
            <Icon aria-hidden className="size-4 shrink-0" />
            {children}
        </DropdownMenu.Item>
    );
}
