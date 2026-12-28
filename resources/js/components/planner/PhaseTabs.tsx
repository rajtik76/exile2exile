import { Check, ChevronDown, Plus } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import PhaseMenu, { PHASE_MENU } from '@/components/planner/PhaseMenu';
import Button from '@/components/ui/button';
import { nextPhaseTab } from '@/lib/planner';
import { cn } from '@/lib/utils';
import type { PlanMode, PlanTab } from '@/types/planner';

/** Most phases, and characters in their names, that are set side by side. */
const ROW_PHASES = 6;
const ROW_CHARACTERS = 48;

/**
 * The phase switcher: a notch in the masthead's pewter rule with the name of the open
 * phase, over a panel to pick another from. A few short names stand side by side in it,
 * more or longer ones (and any on a phone) in a list. The rule and its notch stay at the
 * top of the viewport once the masthead scrolls away, always in reach in a long guide, and
 * the panel covers the page rather than move it.
 *
 * Phases are optional, freely orderable and renameable: the six base phases (Act I →
 * Early Endgame) are just the names suggested first for a new one. A new phase copies the
 * last one's plan; any can be moved, renamed or removed ({@link PhaseMenu}), as long as
 * one remains.
 *
 * It takes no room in the page and goes first in it, right under the masthead and outside
 * the page's own layers: it is drawn over the masthead (z-40), whose rule it breaks.
 */
export default function PhaseTabs({
    mode,
    tabs,
    activeTabId,
    editable = false,
    onSelectTab,
    onSetMode,
    onAddTab,
    onRenameTab,
    onMoveTab,
    onRemoveTab,
}: {
    mode: PlanMode;
    tabs: PlanTab[];
    activeTabId: string;
    editable?: boolean;
    onSelectTab: (id: string) => void;
    onSetMode?: (mode: PlanMode) => void;
    onAddTab?: (label: string) => void;
    onRenameTab?: (id: string, label: string) => void;
    onMoveTab?: (id: string, direction: 'left' | 'right') => void;
    onRemoveTab?: (id: string) => void;
}) {
    const rootRef = useRef<HTMLDivElement>(null);
    const [open, setOpen] = useState(false);
    const [naming, setNaming] = useState<'new' | 'open' | null>(null);

    const activeIndex = tabs.findIndex((tab) => tab.id === activeTabId);
    const activeLabel = tabs[activeIndex]?.label || 'Untitled';
    const suggested = nextPhaseTab(tabs);
    const canAdd = editable && suggested !== null;
    const isRow =
        tabs.length <= ROW_PHASES &&
        tabs.reduce((sum, tab) => sum + tab.label.length, 0) <= ROW_CHARACTERS;

    function close(): void {
        setOpen(false);
        setNaming(null);
    }

    useEffect(() => {
        if (!open) {
            return;
        }

        const onPointerDown = (event: PointerEvent): void => {
            const target = event.target as Element;

            // The menu of tools is drawn outside the panel it belongs to.
            if (
                !rootRef.current?.contains(target) &&
                !target.closest(`.${PHASE_MENU}`)
            ) {
                close();
            }
        };
        const onKeyDown = (event: KeyboardEvent): void => {
            // One the menu of tools has closed itself by is not for the panel too.
            if (event.key === 'Escape' && !event.defaultPrevented) {
                close();
            }
        };

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    const tools = editable && (
        <PhaseMenu
            position={activeIndex + 1}
            count={tabs.length}
            onMove={(direction) => onMoveTab?.(activeTabId, direction)}
            onRename={() => setNaming('open')}
            onAdd={canAdd ? () => setNaming('new') : undefined}
            onRemove={() => onRemoveTab?.(activeTabId)}
            onDropPhases={onSetMode && (() => onSetMode('single'))}
        />
    );

    return (
        // A pixel high: with none its two margins would collapse into nothing.
        <div className="sticky top-0.5 z-[41] -mt-8 mb-[31px] h-px">
            {/* The masthead's own rule while it is in view, then in its place. */}
            <div
                aria-hidden
                className="pointer-events-none absolute -top-0.5 left-1/2 w-screen -translate-x-1/2 px-[1.5%]"
            >
                <div className="h-0.5 rule-pewter" />
            </div>

            <div
                ref={rootRef}
                className="absolute -top-0.5 left-1/2 flex -translate-x-1/2 flex-col items-center"
            >
                <button
                    type="button"
                    data-sticky-top
                    aria-expanded={open}
                    aria-label={
                        mode === 'phases' ? `Phase: ${activeLabel}` : 'Phases'
                    }
                    onClick={() => (open ? close() : setOpen(true))}
                    className="group flex font-display text-[17px] leading-none text-paper transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300"
                >
                    <NotchSide />
                    <span className="-mx-px flex h-[29px] items-center gap-1.5 border-b-[1.5px] border-pewter-300 bg-ink px-2 whitespace-nowrap">
                        <span className="max-w-[56vw] truncate py-1 sm:max-w-md">
                            {mode === 'phases' ? activeLabel : 'No phases'}
                        </span>
                        <ChevronDown
                            aria-hidden
                            strokeWidth={2.5}
                            className={cn(
                                'size-4 shrink-0 text-ember-400 transition-transform duration-200',
                                open && 'rotate-180',
                            )}
                        />
                    </span>
                    <NotchSide mirrored />
                </button>

                {open && (
                    <div
                        className={cn(
                            'absolute top-9 rounded-[2px] border border-pewter-500 bg-ink shadow-[0_24px_60px_-12px_#000]',
                            naming !== null || !isRow || mode === 'single'
                                ? 'w-[min(94vw,28rem)]'
                                : 'w-[min(94vw,28rem)] sm:w-max',
                        )}
                    >
                        {mode === 'single' ? (
                            <div className="flex items-center justify-between gap-4 px-4 py-2.5">
                                <span className="font-display text-[16px] text-mist">
                                    One shared set of items, gems and tree.
                                </span>
                                <Button
                                    className="shrink-0"
                                    onClick={() => onSetMode?.('phases')}
                                >
                                    Use phases
                                </Button>
                            </div>
                        ) : naming !== null ? (
                            <PhaseNameInput
                                key={naming}
                                initial={
                                    naming === 'new'
                                        ? (suggested?.label ?? '')
                                        : (tabs[activeIndex]?.label ?? '')
                                }
                                submitLabel={naming === 'new' ? 'Add' : 'Save'}
                                onSubmit={(label) => {
                                    if (naming === 'new') {
                                        onAddTab?.(label);
                                        close();
                                    } else {
                                        onRenameTab?.(activeTabId, label);
                                        setNaming(null);
                                    }
                                }}
                                onCancel={() => setNaming(null)}
                            />
                        ) : (
                            <div className={cn(isRow && 'sm:flex sm:px-2')}>
                                <ul
                                    className={cn(
                                        'max-h-[55vh] scroll-quiet overflow-y-auto py-1.5',
                                        isRow &&
                                            'sm:flex sm:max-h-none sm:overflow-visible',
                                    )}
                                >
                                    {tabs.map((tab) => (
                                        <PhaseOption
                                            key={tab.id}
                                            label={tab.label || 'Untitled'}
                                            active={tab.id === activeTabId}
                                            onPick={() => {
                                                onSelectTab(tab.id);
                                                close();
                                            }}
                                        />
                                    ))}
                                </ul>
                                {editable && (
                                    <div
                                        className={cn(
                                            'flex items-center justify-between border-t border-line px-2 py-1',
                                            isRow &&
                                                'sm:border-t-0 sm:px-0 sm:py-0',
                                        )}
                                    >
                                        {canAdd && (
                                            <button
                                                type="button"
                                                onClick={() => setNaming('new')}
                                                className={cn(
                                                    'flex h-9 items-center gap-2 px-2 font-display text-[17px] text-bone transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300',
                                                    isRow && 'sm:hidden',
                                                )}
                                            >
                                                <Plus
                                                    aria-hidden
                                                    className="size-4"
                                                />
                                                Add new phase
                                            </button>
                                        )}
                                        <span className="ml-auto flex">
                                            {tools}
                                        </span>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}

/** The slope from the rule down to the notch's floor, over the piece of the rule it takes out. */
function NotchSide({ mirrored = false }: { mirrored?: boolean }) {
    return (
        <svg
            viewBox="0 0 22 29"
            aria-hidden
            className={cn(
                'h-[29px] w-[22px] shrink-0',
                mirrored && '-scale-x-100',
            )}
        >
            <path
                d="M2 0 Q5 1 6 4 L13.5 23.5 Q15.3 28.25 20 28.25 H22 V0 Z"
                className="fill-ink"
            />
            <path
                d="M0 1 H2 Q5 1 6 4 L13.5 23.5 Q15.3 28.25 20 28.25 H22"
                fill="none"
                strokeWidth="1.5"
                className="stroke-pewter-300"
            />
        </svg>
    );
}

function PhaseOption({
    label,
    active,
    onPick,
}: {
    label: string;
    active: boolean;
    onPick: () => void;
}) {
    return (
        <li className="min-w-0">
            <button
                type="button"
                aria-current={active || undefined}
                onClick={onPick}
                className="flex w-full items-center gap-2 px-4 py-2 text-left font-display text-[17px] text-paper transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:bg-stone-800"
            >
                <span className="truncate">{label}</span>
                {active && (
                    <Check
                        aria-hidden
                        strokeWidth={2.5}
                        className="size-4 shrink-0 text-ember-400"
                    />
                )}
            </button>
        </li>
    );
}

/** The name of a phase being added or renamed, in place of the phases to pick from. */
function PhaseNameInput({
    initial,
    submitLabel,
    onSubmit,
    onCancel,
}: {
    initial: string;
    submitLabel: string;
    onSubmit: (label: string) => void;
    onCancel: () => void;
}) {
    const [label, setLabel] = useState(initial);
    const name = label.trim();

    return (
        <div className="flex items-center gap-3 px-3 py-2.5">
            <input
                autoFocus
                aria-label="Phase name"
                placeholder="Phase name"
                maxLength={60}
                value={label}
                onFocus={(event) => event.target.select()}
                onChange={(event) => setLabel(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        // The editor around it is one form, which Enter would save.
                        event.preventDefault();

                        if (name !== '') {
                            onSubmit(name);
                        }
                    } else if (event.key === 'Escape') {
                        // Back to the phases; the panel stays.
                        event.preventDefault();
                        onCancel();
                    }
                }}
                className="h-9 min-w-0 flex-1 rounded-[2px] border border-pewter-700 bg-stone-700 px-3 font-display text-[17px] text-paper outline-none placeholder:text-mist focus-visible:border-ember-400"
            />
            <Button
                variant="primary"
                disabled={name === ''}
                onClick={() => onSubmit(name)}
            >
                {submitLabel}
            </Button>
            <Button onClick={onCancel}>Cancel</Button>
        </div>
    );
}
