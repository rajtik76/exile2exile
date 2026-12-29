import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import { Check, ChevronDown, Ellipsis } from 'lucide-react';
import { Fragment } from 'react';
import type { ReactNode } from 'react';
import { buttonClass } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const ITEM =
    'relative flex cursor-pointer items-center gap-3 py-2 pr-4 pl-10 font-display text-[17px] text-paper outline-none data-[disabled]:cursor-default data-[disabled]:opacity-35 data-[highlighted]:bg-stone-800 data-[highlighted]:text-ember-300';

export interface MenuOption<T extends string> {
    value: T;
    label: string;
    /** A dot of its colour before it. */
    swatch?: string;
}

function Swatch({ color }: { color: string }) {
    return (
        <span
            aria-hidden
            className="size-[13px] shrink-0 rounded-full"
            style={{ background: color }}
        />
    );
}

const TRIGGER = {
    field: 'field-line h-auto w-full gap-2.5 pt-1.5 pb-2 text-[20px] leading-tight text-paper focus-visible:border-ember-500 data-[state=open]:border-ember-500',
    word: 'text-[18px] transition-colors duration-[120ms] hover:text-ember-300 focus-visible:text-ember-300',
    dots: buttonClass({
        variant: 'outline',
        size: 'tall',
        className: 'w-[42px] shrink-0 px-0',
    }),
};

/** A menu opened by what stands on the line of a field, by a word alone or by three dots. */
function Menu({
    label,
    look = 'field',
    disabled = false,
    className,
    trigger,
    children,
}: {
    /** What the menu sets, for a screen reader. */
    label: string;
    look?: keyof typeof TRIGGER;
    disabled?: boolean;
    className?: string;
    trigger: ReactNode;
    children: ReactNode;
}) {
    return (
        <DropdownMenu.Root modal={false}>
            <DropdownMenu.Trigger
                aria-label={label}
                disabled={disabled}
                className={cn(
                    'inline-flex cursor-pointer items-center gap-2 text-left font-display text-paper outline-none disabled:cursor-default disabled:opacity-45',
                    TRIGGER[look],
                    className,
                )}
            >
                {trigger}
                {look !== 'dots' && (
                    <ChevronDown
                        aria-hidden
                        className="size-4 shrink-0 text-ember-400"
                        strokeWidth={1.8}
                    />
                )}
            </DropdownMenu.Trigger>
            <DropdownMenu.Portal>
                <DropdownMenu.Content
                    align={look === 'field' ? 'start' : 'end'}
                    sideOffset={6}
                    collisionPadding={8}
                    // Over the sheet of a touch screen too.
                    className="sheet z-[10001] max-h-[min(26rem,var(--radix-dropdown-menu-content-available-height))] min-w-[max(12rem,var(--radix-dropdown-menu-trigger-width))] scroll-quiet overflow-x-hidden overflow-y-auto py-2"
                >
                    {children}
                </DropdownMenu.Content>
            </DropdownMenu.Portal>
        </DropdownMenu.Root>
    );
}

function ItemCheck() {
    return (
        <DropdownMenu.ItemIndicator className="absolute left-3.5 text-ember-400">
            <Check aria-hidden className="size-4" />
        </DropdownMenu.ItemIndicator>
    );
}

/** One of several, on the line of a field. */
export function MenuSelect<T extends string>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: T;
    options: Array<MenuOption<T>>;
    onChange: (value: T) => void;
}) {
    const picked = options.find((option) => option.value === value);

    return (
        <Menu
            label={`${label}: ${picked?.label ?? ''}`}
            trigger={
                <>
                    {picked?.swatch && <Swatch color={picked.swatch} />}
                    <span className="min-w-0 flex-1 truncate">
                        {picked?.label}
                    </span>
                </>
            }
        >
            <DropdownMenu.RadioGroup
                value={value}
                onValueChange={(next) => onChange(next as T)}
            >
                {options.map((option) => (
                    <DropdownMenu.RadioItem
                        key={option.value}
                        value={option.value}
                        className={ITEM}
                    >
                        <ItemCheck />
                        {option.swatch && <Swatch color={option.swatch} />}
                        {option.label}
                    </DropdownMenu.RadioItem>
                ))}
            </DropdownMenu.RadioGroup>
        </Menu>
    );
}

/** Any number of several, on the line of a field; it stays open for the next one. */
export function MenuChecks<T extends string>({
    label,
    summary,
    options,
    isOn,
    onToggle,
}: {
    label: string;
    /** What the closed field says. */
    summary: string;
    options: Array<MenuOption<T>>;
    isOn: (value: T) => boolean;
    onToggle: (value: T) => void;
}) {
    return (
        <Menu
            label={`${label}: ${summary}`}
            disabled={options.length === 0}
            trigger={<span className="min-w-0 flex-1 truncate">{summary}</span>}
        >
            {options.map((option) => (
                <DropdownMenu.CheckboxItem
                    key={option.value}
                    checked={isOn(option.value)}
                    onCheckedChange={() => onToggle(option.value)}
                    onSelect={(event) => event.preventDefault()}
                    className={cn(ITEM, !isOn(option.value) && 'text-mist')}
                >
                    <ItemCheck />
                    {option.label}
                </DropdownMenu.CheckboxItem>
            ))}
        </Menu>
    );
}

interface MenuAction {
    label: string;
    run: () => void;
    /** Parted from the others and red. */
    isDanger?: boolean;
    /** Leaves the menu open, to say in its place how it went. */
    keepsOpen?: boolean;
    /** Keeps its place while there is nothing to run it on, so that the others do not move. */
    isDisabled?: boolean;
}

function ActionItems({ actions }: { actions: MenuAction[] }) {
    return actions.map((action, index) => (
        <Fragment key={index}>
            {action.isDanger && (
                <DropdownMenu.Separator className="my-1 h-px bg-pewter-900" />
            )}
            <DropdownMenu.Item
                disabled={action.isDisabled}
                onSelect={(event) => {
                    if (action.keepsOpen) {
                        event.preventDefault();
                    }

                    action.run();
                }}
                className={cn(
                    ITEM,
                    'pl-4',
                    action.isDanger &&
                        'text-blood-lit data-[highlighted]:text-[#ffab9f]',
                )}
            >
                {action.label}
            </DropdownMenu.Item>
        </Fragment>
    ));
}

/** Actions under a word. */
export function MenuActions({
    label,
    actions,
    className,
}: {
    label: string;
    actions: MenuAction[];
    className?: string;
}) {
    return (
        <Menu
            label={label}
            look="word"
            disabled={actions.length === 0}
            className={className}
            trigger={label}
        >
            <ActionItems actions={actions} />
        </Menu>
    );
}

/** The actions beside the main one, under three dots. */
export function MoreActions({
    label,
    actions,
}: {
    label: string;
    actions: MenuAction[];
}) {
    return (
        <Menu
            label={label}
            look="dots"
            trigger={<Ellipsis aria-hidden className="size-6" />}
        >
            <ActionItems actions={actions} />
        </Menu>
    );
}
