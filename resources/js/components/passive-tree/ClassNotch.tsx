import type { AscendancyDef, ClassDef } from '@poe2-toolkit/tree-core';
import { Check, Lock } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { ClassPortrait } from '@/components/build/classPortrait';
import { MEDALLION } from '@/components/passive-tree/chrome';
import Notch from '@/components/ui/Notch';
import { classPortraitUrl, useClassCatalog } from '@/lib/classCatalog';
import { cn } from '@/lib/utils';

/** Dissolves the portrait into the panel around its figure. */
const PORTRAIT_MASK: CSSProperties = {
    maskImage:
        'linear-gradient(90deg, transparent 15%, black 50%, black 75%, transparent 98%), linear-gradient(transparent 18%, black 30%, black 40%, transparent 62%)',
    maskComposite: 'intersect',
};

/** The row or class that is picked. */
const PICKED =
    'bg-linear-to-r from-transparent via-[#33200f]/70 to-[#4a2c12]/80 text-ember-400';

const LIT = 'group-hover:border-ember-400 group-focus-visible:border-ember-400';

/**
 * The class and ascendancy of a tree in the masthead's {@link Notch}, over a panel to pick
 * another from, like the build planner's class gallery. A class only opens there: the tree
 * changes with the ascendancy (or none) picked for it, as another class starts it anew.
 */
export default function ClassNotch({
    classes,
    classId,
    ascendancy,
    isLocked,
    onPick,
}: {
    classes: ClassDef[];
    classId: number | null;
    ascendancy: string | null;
    /** An imported build fixes both. */
    isLocked: boolean;
    onPick: (classId: number, ascendancy: string | null) => void;
}) {
    const rootRef = useRef<HTMLDivElement>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [shownId, setShownId] = useState<number | null>(null);
    const active = classes.find((cls) => cls.id === classId);
    // A tree whose class is not known any more has none to start from.
    const shown =
        classes.find((cls) => cls.id === shownId) ?? active ?? classes[0];
    const name =
        active?.ascendancies.find((asc) => asc.id === ascendancy)?.name ??
        active?.name ??
        'Choose a class';

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const onPointerDown = (event: PointerEvent): void => {
            if (!rootRef.current?.contains(event.target as Node)) {
                setIsOpen(false);
            }
        };
        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setIsOpen(false);
            }
        };

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [isOpen]);

    if (classes.length === 0) {
        return null;
    }

    if (isLocked) {
        return (
            <div
                className="absolute -top-0.5 left-1/2 z-[41] -translate-x-1/2"
                title="Locked by the imported build"
            >
                <Notch
                    name={name}
                    icon={
                        <Lock
                            aria-label="Locked by the imported build"
                            className="size-3.5 shrink-0 text-mist"
                        />
                    }
                />
            </div>
        );
    }

    return (
        <>
            {isOpen && (
                <div
                    aria-hidden
                    className="absolute inset-0 z-[40] bg-void/60"
                />
            )}
            <div
                ref={rootRef}
                className="absolute -top-0.5 left-1/2 z-[41] flex w-full -translate-x-1/2 flex-col items-center"
            >
                <Notch
                    name={name}
                    label={`Class: ${name}`}
                    isOpen={isOpen}
                    onToggle={() => {
                        setShownId(classId);
                        setIsOpen((open) => !open);
                    }}
                />
                {isOpen && shown && (
                    <div className="sheet absolute top-[31px] max-h-[calc(100dvh-var(--masthead-h)-31px)] w-full max-w-[980px] scroll-quiet overflow-x-hidden overflow-y-auto px-4 pt-5 pb-6 font-display sm:top-10 sm:px-[34px] sm:pt-7 sm:pb-[30px] lg:flex">
                        <div className="lg:w-[440px] lg:shrink-0 lg:pr-[34px]">
                            <div className="mb-3 flex items-center gap-4">
                                <h2 className="text-[22px] leading-tight text-[#fbe6cb] sm:text-[26px]">
                                    Class
                                </h2>
                                <span
                                    aria-hidden
                                    className="h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                                />
                            </div>
                            <div
                                className="grid grid-flow-col gap-x-2.5 gap-y-1 sm:gap-y-2"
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
                            picked={
                                shown.id === classId ? ascendancy : undefined
                            }
                            onPick={(id) => {
                                onPick(shown.id, id);
                                setIsOpen(false);
                            }}
                        />
                    </div>
                )}
            </div>
        </>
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
                'group -ml-2.5 flex min-w-0 cursor-pointer items-center gap-3 rounded-r-[16px] py-[5px] pr-2.5 pl-2.5 text-left text-[19px] outline-none sm:text-[21px]',
                isShown
                    ? PICKED
                    : 'text-[#fbe6cb] hover:text-ember-300 focus-visible:text-ember-300',
            )}
        >
            <Portrait isPicked={isShown} className="size-11 sm:size-14">
                <ClassPortrait className={name} size={56} />
            </Portrait>
            <span className="min-w-0 flex-1 truncate">{name}</span>
            {isShown && (
                <Check
                    aria-hidden
                    strokeWidth={2.25}
                    className="hidden size-5 shrink-0 sm:block"
                />
            )}
        </button>
    );
}

/** What the open class can ascend to; picking one, or none, sets both on the tree. */
function Ascendancies({
    cls,
    picked,
    onPick,
}: {
    cls: ClassDef;
    /** The tree's own, where this is its class; null for none. */
    picked: string | null | undefined;
    onPick: (ascendancy: string | null) => void;
}) {
    const { classes } = useClassCatalog();
    const portrait = classes && classPortraitUrl(classes, cls.name);
    const options: Array<Pick<AscendancyDef, 'id' | 'name'> | null> = [
        ...cls.ascendancies,
        null,
    ];

    return (
        <div className="relative mt-[22px] min-w-0 flex-1 lg:mt-0 lg:pt-1.5 lg:pl-9">
            <span
                aria-hidden
                className="absolute inset-y-0 left-0 hidden w-px bg-linear-to-b from-transparent via-pewter-700 to-transparent lg:block"
            />
            {portrait && (
                <img
                    key={portrait}
                    alt=""
                    src={portrait}
                    className="pointer-events-none absolute -top-[120px] -right-[60px] hidden w-[560px] max-w-none animate-in opacity-75 duration-500 select-none fade-in lg:block"
                    style={PORTRAIT_MASK}
                />
            )}
            <div className="relative">
                <p className="mb-4 hidden text-[46px] leading-none text-[#fbe6cb] [text-shadow:0_2px_16px_#05080c] lg:block">
                    {cls.name}
                </p>
                <div className="flex items-center gap-4">
                    <h3 className="font-label text-[17px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase">
                        Ascendancy
                    </h3>
                    <span
                        aria-hidden
                        className="h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                    />
                </div>
                <ul>
                    {options.map((option) => {
                        const id = option?.id ?? null;
                        const isPicked = picked === id;

                        return (
                            <li key={id} className="border-b border-pewter-900">
                                <button
                                    type="button"
                                    aria-current={isPicked || undefined}
                                    onClick={() => onPick(id)}
                                    className={cn(
                                        'group flex w-full cursor-pointer items-center gap-3.5 py-1.5 pr-2 text-left text-[20px] outline-none sm:py-2 sm:text-[22px]',
                                        isPicked
                                            ? PICKED
                                            : 'text-[#fbe6cb] hover:text-ember-300 focus-visible:text-ember-300',
                                    )}
                                >
                                    <Portrait
                                        isPicked={isPicked}
                                        className="size-[42px] sm:size-12"
                                    >
                                        <span
                                            className={cn(
                                                option === null &&
                                                    'opacity-35 grayscale-[0.6]',
                                            )}
                                        >
                                            <ClassPortrait
                                                className={cls.name}
                                                ascendancy={id}
                                                size={48}
                                            />
                                        </span>
                                    </Portrait>
                                    <span className="min-w-0 flex-1 truncate">
                                        {option?.name ?? 'No ascendancy'}
                                    </span>
                                    {isPicked && (
                                        <Check
                                            aria-hidden
                                            strokeWidth={2.25}
                                            className="size-5 shrink-0"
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
