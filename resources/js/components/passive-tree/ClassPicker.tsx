import type { AscendancyDef, ClassDef } from '@poe2-toolkit/tree-core';
import { Check, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { ClassPortrait } from '@/components/build/classPortrait';
import { MEDALLION } from '@/components/passive-tree/chrome';
import ClassMedallion from '@/components/passive-tree/ClassMedallion';
import { useDismiss } from '@/hooks/use-dismiss';
import { classPortraitUrl, useClassCatalog } from '@/lib/classCatalog';
import { cn } from '@/lib/utils';

/** Dissolves the portrait into the panel around its figure. */
const PORTRAIT_MASK: CSSProperties = {
    maskImage:
        'linear-gradient(90deg, transparent 15%, black 50%, black 72%, transparent 96%), linear-gradient(transparent 18%, black 30%, black 42%, transparent 62%)',
    maskComposite: 'intersect',
};

/** The row or class that is picked. */
const PICKED =
    'bg-linear-to-r from-transparent via-[#33200f]/70 to-[#4a2c12]/80 text-ember-400';

const LIT = 'group-hover:border-ember-400 group-focus-visible:border-ember-400';

/**
 * The medallion of a tree's dock as the button of a panel to pick another class and
 * ascendancy from, like the build planner's class gallery. A class only opens there: the
 * tree changes with the ascendancy (or none) picked for it, as another class starts it anew.
 */
export default function ClassPicker({
    classes,
    classId,
    ascendancy,
    isLocked,
    points,
    startsOpen = false,
    onPick,
}: {
    classes: ClassDef[];
    classId: number | null;
    ascendancy: string | null;
    /** An imported build fixes both. */
    isLocked: boolean;
    /** What another class would clear. */
    points: number;
    /** Asks for the class of a tree nothing was done with yet. */
    startsOpen?: boolean;
    onPick: (classId: number, ascendancy: string | null) => void;
}) {
    const [isOpen, setIsOpen] = useState(startsOpen && !isLocked);
    const [isFirst, setIsFirst] = useState(startsOpen);
    // The ascendancy pointed at, null for none of them, undefined while nothing is.
    const [pointed, setPointed] = useState<string | null>();
    const close = () => {
        setIsOpen(false);
        setPointed(undefined);
        setIsFirst(false);
    };
    const rootRef = useDismiss<HTMLDivElement>(isOpen, close);
    const [shownId, setShownId] = useState<number | null>(null);
    const active = classes.find((cls) => cls.id === classId);
    // A tree whose class is not known any more has none to start from.
    const shown =
        classes.find((cls) => cls.id === shownId) ?? active ?? classes[0];
    const name =
        active?.ascendancies.find((asc) => asc.id === ascendancy)?.name ??
        active?.name ??
        'Choose a class';
    const medallion = (
        <ClassMedallion
            className={(isOpen ? shown : active)?.name ?? null}
            ascendancy={
                isOpen && pointed !== undefined
                    ? pointed
                    : isOpen && shown?.id !== classId
                      ? null
                      : ascendancy
            }
            isLocked={isLocked}
        />
    );

    if (isLocked || !shown) {
        return medallion;
    }

    return (
        <div ref={rootRef} className="contents">
            {isOpen && (
                <div
                    aria-hidden
                    onClick={close}
                    className="pointer-events-auto absolute inset-x-0 bottom-(--tree-line) z-10 h-[200dvh] bg-void/72"
                />
            )}
            <button
                type="button"
                aria-expanded={isOpen}
                aria-label={`Class: ${name}`}
                onClick={() => {
                    if (isOpen) {
                        close();
                    } else {
                        setShownId(classId);
                        setIsOpen(true);
                    }
                }}
                className={cn(
                    'group pointer-events-auto relative z-20 cursor-pointer rounded-full transition-[scale,box-shadow] duration-200 outline-none motion-reduce:transition-none',
                    isOpen
                        ? 'shadow-[0_0_0_4px_#ff6a0040,0_0_30px_6px_#ff6a0073]'
                        : 'hover:scale-106 hover:shadow-[0_0_0_4px_#ff6a0040,0_0_26px_4px_#ff6a0059] focus-visible:scale-106 focus-visible:shadow-[0_0_0_4px_#ff6a0040,0_0_26px_4px_#ff6a0059]',
                )}
            >
                {medallion}
                {!isOpen && (
                    <span
                        aria-hidden
                        className="pointer-events-none absolute bottom-full left-1/2 mb-2 -translate-x-1/2 rounded-md bg-ink/90 px-3 py-1.5 font-display text-[17px] leading-none whitespace-nowrap text-ember-300 opacity-0 transition-opacity duration-200 group-focus-visible:opacity-100 pointer-fine:group-hover:opacity-100"
                    >
                        Change class
                    </span>
                )}
            </button>
            {isOpen && (
                <>
                    <div className="sheet pointer-events-auto absolute bottom-[calc(var(--tree-hub)+var(--tree-pad)+18px)] left-1/2 z-10 max-h-[calc(100dvh-var(--masthead-h)-var(--tree-hub)-var(--tree-pad)-26px)] w-full max-w-[1000px] -translate-x-1/2 scroll-quiet overflow-x-hidden overflow-y-auto px-[18px] py-3.5 font-display text-[#fbe6cb] @[50rem]/tree:px-[34px] @[50rem]/tree:pt-[26px] @[50rem]/tree:pb-[22px]">
                        <div className="@[50rem]/tree:flex">
                            <div className="@[50rem]/tree:w-[47%] @[50rem]/tree:shrink-0 @[50rem]/tree:pr-[34px] @[62rem]/tree:w-[466px]">
                                <Heading className="text-[21px] @[50rem]/tree:text-[27px]">
                                    {isFirst ? 'Choose your class' : 'Class'}
                                </Heading>
                                <div
                                    className="mt-1.5 grid grid-flow-col gap-x-3.5 gap-y-px @[50rem]/tree:mt-3.5 @[50rem]/tree:gap-y-1.5"
                                    style={{
                                        gridTemplateRows: `repeat(${Math.ceil(classes.length / 2)}, auto)`,
                                        gridAutoColumns: 'minmax(0, 1fr)',
                                    }}
                                >
                                    {classes.map((cls) => (
                                        <ClassOption
                                            key={cls.id}
                                            name={cls.name}
                                            isShown={cls.id === shown.id}
                                            onShow={() => setShownId(cls.id)}
                                        />
                                    ))}
                                </div>
                            </div>
                            <Ascendancies
                                cls={shown}
                                onPoint={setPointed}
                                picked={
                                    shown.id === classId && !isFirst
                                        ? ascendancy
                                        : undefined
                                }
                                onPick={(id) => {
                                    onPick(shown.id, id);
                                    close();
                                }}
                            />
                        </div>
                        {points > 0 && (
                            <p className="relative mt-3 flex items-start gap-2.5 text-[15px] leading-[1.3] text-bone @[50rem]/tree:mt-[18px] @[50rem]/tree:text-[17px]">
                                <TriangleAlert
                                    aria-hidden
                                    strokeWidth={1.7}
                                    className="size-[22px] shrink-0 animate-pulse text-ember-500 motion-reduce:animate-none"
                                />
                                <span>
                                    Another class starts a new tree: your{' '}
                                    {points === 1
                                        ? '1 point is'
                                        : `${points} points are`}{' '}
                                    cleared.
                                </span>
                            </p>
                        )}
                    </div>
                    <span
                        aria-hidden
                        className="absolute bottom-[calc(var(--tree-hub)+var(--tree-pad)+9px)] left-1/2 z-10 size-[18px] -translate-x-1/2 rotate-45 border-r-2 border-b-2 border-pewter-500 bg-ink"
                    />
                </>
            )}
        </div>
    );
}

/** A heading with a line that fades out behind it. */
function Heading({
    className,
    children,
}: {
    className: string;
    children: ReactNode;
}) {
    return (
        <div className="flex items-center gap-4">
            <h2 className={cn('leading-tight', className)}>{children}</h2>
            <span
                aria-hidden
                className="h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent"
            />
        </div>
    );
}

function ClassOption({
    name,
    isShown,
    onShow,
}: {
    name: string;
    isShown: boolean;
    onShow: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={isShown}
            onClick={onShow}
            className={cn(
                'group -ml-3 flex min-w-0 cursor-pointer items-center gap-[11px] rounded-r-[18px] px-3 py-1 text-left text-[18px] outline-none @[50rem]/tree:gap-3.5 @[50rem]/tree:py-[5px] @[50rem]/tree:text-[22px]',
                isShown
                    ? PICKED
                    : 'text-[#fbe6cb] hover:text-ember-300 focus-visible:text-ember-300',
            )}
        >
            <Portrait
                isPicked={isShown}
                className="size-[42px] @[50rem]/tree:size-[58px]"
            >
                <ClassPortrait className={name} size={56} />
            </Portrait>
            <span className="min-w-0 flex-1 truncate">{name}</span>
            {isShown && (
                <Check
                    aria-hidden
                    strokeWidth={2.25}
                    className="hidden size-5 shrink-0 @[50rem]/tree:block"
                />
            )}
        </button>
    );
}

/** What the open class can ascend to; picking one, or none, sets both on the tree. */
function Ascendancies({
    cls,
    picked,
    onPoint,
    onPick,
}: {
    cls: ClassDef;
    /** The tree's own, where this is its class; null for none. */
    picked: string | null | undefined;
    /** The one under the pointer or the focus, null for none of them, undefined as it leaves. */
    onPoint: (ascendancy: string | null | undefined) => void;
    onPick: (ascendancy: string | null) => void;
}) {
    const { classes } = useClassCatalog();
    const portrait = classes && classPortraitUrl(classes, cls.name);
    const options: Array<Pick<AscendancyDef, 'id' | 'name'> | null> = [
        ...cls.ascendancies,
        null,
    ];

    return (
        <div className="relative mt-3 min-w-0 flex-1 @[50rem]/tree:mt-0 @[50rem]/tree:pt-0.5 @[50rem]/tree:pl-9">
            <span
                aria-hidden
                className="absolute inset-y-0 left-0 hidden w-px bg-pewter-900 @[50rem]/tree:block"
            />
            {portrait && (
                // Cut off where the mask ends it, or it makes a short panel scroll.
                <div
                    aria-hidden
                    className="pointer-events-none absolute -top-[26px] -right-[34px] hidden h-[290px] w-[550px] max-w-full overflow-hidden @[50rem]/tree:block"
                >
                    <img
                        key={portrait}
                        alt=""
                        src={portrait}
                        className="absolute -top-[130px] -right-[90px] w-[640px] max-w-none animate-in opacity-80 duration-500 select-none fade-in"
                        style={PORTRAIT_MASK}
                    />
                </div>
            )}
            <div className="relative">
                <p className="mb-[22px] hidden text-[50px] leading-none [text-shadow:0_2px_16px_#05080c] @[50rem]/tree:block">
                    {cls.name}
                </p>
                <Heading className="text-[21px] @[50rem]/tree:text-[22px]">
                    Ascendancy
                </Heading>
                <ul className="mt-0.5 @[50rem]/tree:mt-1.5">
                    {options.map((option) => {
                        const id = option?.id ?? null;
                        const isPicked = picked === id;

                        return (
                            <li key={id} className="border-b border-pewter-900">
                                <button
                                    type="button"
                                    aria-current={isPicked || undefined}
                                    onClick={() => onPick(id)}
                                    onPointerEnter={() => onPoint(id)}
                                    onPointerLeave={() => onPoint(undefined)}
                                    onFocus={() => onPoint(id)}
                                    onBlur={() => onPoint(undefined)}
                                    className={cn(
                                        'group flex w-full cursor-pointer items-center gap-[11px] rounded-r-[18px] py-1 pr-3 text-left text-[18px] outline-none @[50rem]/tree:gap-3.5 @[50rem]/tree:py-[7px] @[50rem]/tree:text-[23px]',
                                        isPicked
                                            ? PICKED
                                            : 'text-[#fbe6cb] hover:text-ember-300 focus-visible:text-ember-300',
                                    )}
                                >
                                    <Portrait
                                        isPicked={isPicked}
                                        className={cn(
                                            'size-10 @[50rem]/tree:size-[54px]',
                                            option === null &&
                                                'opacity-35 grayscale-[0.6]',
                                        )}
                                    >
                                        <ClassPortrait
                                            className={cls.name}
                                            ascendancy={id}
                                            size={48}
                                        />
                                    </Portrait>
                                    <span className="min-w-0 flex-1 truncate">
                                        {option?.name ?? 'No ascendancy'}
                                    </span>
                                    {isPicked && (
                                        <Check
                                            aria-hidden
                                            strokeWidth={2.25}
                                            className="hidden size-5 shrink-0 @[50rem]/tree:block"
                                        />
                                    )}
                                </button>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </div>
    );
}

function Portrait({
    isPicked,
    className,
    children,
}: {
    isPicked: boolean;
    className: string;
    children: ReactNode;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                MEDALLION,
                'transition-colors duration-[120ms] [&_[role=img]]:!size-full [&>*]:size-full',
                isPicked
                    ? 'border-[3px] border-ember-400'
                    : cn('border-2 border-pewter-300', LIT),
                className,
            )}
        >
            {children}
        </span>
    );
}
