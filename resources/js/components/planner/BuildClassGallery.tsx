import type { CatalogClass } from '@poe2-toolkit/tree-core';
import { Check, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { ClassPortrait } from '@/components/build/classPortrait';
import { MEDALLION } from '@/components/passive-tree/chrome';
import Button from '@/components/ui/button';
import { classPortraitUrl, useClassCatalog } from '@/lib/classCatalog';
import { cn } from '@/lib/utils';
import type { PlanBuild } from '@/types/planner';

const LABEL =
    'font-label text-[17px] leading-none tracking-[0.16em] lg:text-[20px] text-[#f0d9b8] lowercase';

/** A bronze line that fades out at its end. */
const RULE = 'h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent';

/** The ring of a portrait under the pointer or in focus, as strong as the open class's. */
const LIT =
    'group-hover:border-[3px] group-hover:border-ember-400 group-focus-visible:border-[3px] group-focus-visible:border-ember-400';

/** Dissolves the portrait into the page on the side of the classes and under its figure, and its round rim with them. */
const HERO_MASK: CSSProperties = {
    maskImage:
        'linear-gradient(90deg, transparent 12%, black 38%, black 72%, transparent 96%), linear-gradient(transparent 2%, black 17%, black 44%, transparent 67%)',
    maskComposite: 'intersect',
};

/**
 * The build's opening screen: the classes on one side, the open one with its portrait and
 * ascendancies on the other. Picking an ascendancy (or none) sets the build's class and
 * ascendancy at once. The choice is locked afterwards (only "New build" reopens this), so
 * it stands alone here rather than as an always-editable control - the planner edit page
 * is its only host. All pictures are the game's own portraits.
 */
export default function BuildClassGallery({
    onPick,
    onImport,
}: {
    onPick: (build: PlanBuild) => void;
    /** Start from a Path of Building code instead; absent where a build cannot. */
    onImport?: () => void;
}) {
    const { classes, failed, retry } = useClassCatalog();
    const [openClass, setOpenClass] = useState<string | null>(null);
    const detailRef = useRef<HTMLDivElement>(null);

    const open =
        classes?.find((cls) => cls.name === openClass) ?? classes?.[0] ?? null;

    function openDetail(name: string): void {
        setOpenClass(name);

        // One under the other, the ascendancies are out of sight.
        if (window.matchMedia('(max-width: 1023px)').matches) {
            detailRef.current?.scrollIntoView({ behavior: 'smooth' });
        }
    }

    return (
        <section className="relative left-1/2 -mt-8 w-screen -translate-x-1/2 overflow-hidden">
            <div className="mx-auto max-w-[90rem] px-4 pt-14 pb-14 sm:px-8 lg:px-12 lg:pt-[70px]">
                <header className="relative z-10">
                    <p className={LABEL}>Build planner</p>
                    <h1 className="mt-4 font-display text-[40px] leading-none text-[#fbe6cb] sm:text-[58px]">
                        Choose your class
                    </h1>
                    <p className="mt-3 font-display text-[17px] leading-snug text-slate sm:text-[19px]">
                        Choose a class, then an optional ascendancy. Start a new
                        build to change them.
                    </p>
                    {onImport && (
                        <button
                            type="button"
                            onClick={onImport}
                            className="mt-6 inline-flex h-10 items-center rounded-[8px] border border-ember-400 bg-ink/70 px-5 font-display text-[18px] text-paper transition-colors duration-[120ms] outline-none hover:bg-ember-900/70 hover:text-ember-300 focus-visible:ring-2 focus-visible:ring-ember-400 sm:text-[20px] lg:absolute lg:-top-2 lg:right-0 lg:mt-0"
                        >
                            Import from Path of Building
                        </button>
                    )}
                </header>

                {failed ? (
                    <div className="mt-16 flex flex-col items-start gap-3">
                        <p className="font-display text-[17px] text-mist">
                            Couldn't load the classes.
                        </p>
                        <Button onClick={retry}>Try again</Button>
                    </div>
                ) : !classes || !open ? (
                    <p className="mt-16 font-display text-[17px] text-mist">
                        Loading classes…
                    </p>
                ) : (
                    <div className="mt-10 lg:mt-16 lg:grid lg:grid-cols-[577fr_765fr]">
                        <div className="relative z-10 lg:pb-14">
                            <div className="flex items-center gap-5 pt-2 lg:pr-9">
                                <h2 className="font-display text-[26px] leading-none text-[#fbe6cb] lg:text-[30px]">
                                    Class
                                </h2>
                                <span aria-hidden className={RULE} />
                            </div>
                            {/* Down the first column, then the second, as the catalog goes. */}
                            <div
                                className="mt-5 grid grid-flow-col gap-x-2 gap-y-2 lg:mt-7 lg:gap-x-3 lg:gap-y-[19px]"
                                style={{
                                    gridTemplateRows: `repeat(${Math.ceil(classes.length / 2)}, auto)`,
                                    gridAutoColumns: 'minmax(0, 1fr)',
                                }}
                            >
                                {classes.map((cls) => (
                                    <ClassOption
                                        key={cls.id}
                                        name={cls.name}
                                        active={cls.name === open.name}
                                        onOpen={() => openDetail(cls.name)}
                                    />
                                ))}
                            </div>
                        </div>

                        <ClassDetail
                            ref={detailRef}
                            classes={classes}
                            open={open}
                            onPick={(ascendId) =>
                                onPick({ className: open.name, ascendId })
                            }
                        />
                    </div>
                )}
            </div>
        </section>
    );
}

function ClassOption({
    name,
    active,
    onOpen,
}: {
    name: string;
    active: boolean;
    onOpen: () => void;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onOpen}
            className={cn(
                'group -ml-3 flex min-w-0 items-center gap-3 rounded-r-[20px] py-1.5 pr-2 pl-3 text-left outline-none lg:-ml-4 lg:gap-4 lg:pr-4 lg:pl-4',
                active &&
                    'bg-linear-to-r from-transparent via-[#33200f]/70 to-[#4a2c12]/80',
            )}
        >
            <Portrait
                className={cn(
                    'size-14 lg:size-[88px]',
                    active ? 'border-[3px] border-ember-400' : LIT,
                )}
            >
                <ClassPortrait className={name} size={88} />
            </Portrait>
            <span
                className={cn(
                    'min-w-0 flex-1 truncate font-display text-[19px] transition-colors duration-[120ms] sm:text-[24px] lg:text-[27px]',
                    active
                        ? 'text-ember-400'
                        : 'text-[#fbe6cb] group-hover:text-ember-300 group-focus-visible:text-ember-300',
                )}
            >
                {name}
            </span>
            {active && (
                <Check
                    aria-hidden
                    strokeWidth={2.25}
                    className="hidden size-7 shrink-0 text-ember-400 sm:block"
                />
            )}
        </button>
    );
}

/** The open class: its portrait, name and what it can ascend to. */
function ClassDetail({
    ref,
    classes,
    open,
    onPick,
}: {
    ref: React.Ref<HTMLDivElement>;
    classes: readonly CatalogClass[];
    open: CatalogClass;
    onPick: (ascendId: string | null) => void;
}) {
    const portrait = classPortraitUrl(classes, open.name);

    return (
        <div
            ref={ref}
            className="relative mt-10 flex flex-col justify-end pt-56 sm:pt-80 lg:mt-0 lg:pt-0 lg:pb-14 lg:pl-[63px]"
        >
            {portrait && (
                <img
                    // Another class fades in rather than change under the texts.
                    key={portrait}
                    alt=""
                    src={portrait}
                    className="pointer-events-none absolute -top-28 left-1/2 w-[760px] max-w-none -translate-x-1/2 animate-in duration-500 select-none fade-in sm:-top-40 sm:w-[1000px] lg:-top-[474px] lg:left-[57%] lg:w-[1275px]"
                    style={HERO_MASK}
                />
            )}
            <span
                aria-hidden
                className="absolute inset-y-0 left-0 hidden w-px bg-linear-to-b from-transparent via-pewter-700 to-transparent lg:block"
            />

            <div className="relative">
                <h2 className="font-display text-[48px] leading-none text-[#fbe6cb] [text-shadow:0_2px_16px_#05080c] lg:-ml-1.5 lg:text-[72px]">
                    {open.name}
                </h2>
                <div className="mt-6 flex items-center gap-5 lg:mt-8">
                    <h3 className={LABEL}>Ascendancy</h3>
                    <span aria-hidden className="h-px flex-1 bg-pewter-700" />
                </div>
                <ul className="mt-2 lg:mt-4">
                    {open.ascendancies.map((ascendancy) => (
                        <AscendancyOption
                            key={ascendancy.id}
                            label={ascendancy.name}
                            onPick={() => onPick(ascendancy.id)}
                        >
                            <Portrait
                                className={`size-14 ${LIT} lg:size-[78px]`}
                            >
                                <ClassPortrait
                                    className={open.name}
                                    ascendancy={ascendancy.id}
                                    size={78}
                                />
                            </Portrait>
                        </AscendancyOption>
                    ))}
                    <AscendancyOption
                        label="No ascendancy"
                        onPick={() => onPick(null)}
                    >
                        <Portrait
                            className={`size-14 border-dashed border-pewter-500 ${LIT} lg:size-[78px]`}
                        >
                            <span className="opacity-30 grayscale-[0.6]">
                                <ClassPortrait
                                    className={open.name}
                                    size={78}
                                />
                            </span>
                        </Portrait>
                    </AscendancyOption>
                </ul>
            </div>
        </div>
    );
}

function AscendancyOption({
    label,
    onPick,
    children,
}: {
    label: string;
    onPick: () => void;
    children: ReactNode;
}) {
    return (
        <li className="border-b border-pewter-700">
            <button
                type="button"
                onClick={onPick}
                className="group flex w-full items-center gap-4 py-2 pr-3 text-left outline-none lg:gap-6 lg:py-4"
            >
                {children}
                <span className="min-w-0 flex-1 truncate font-display text-[22px] text-[#fbe6cb] transition-colors duration-[120ms] group-hover:text-ember-300 group-focus-visible:text-ember-300 lg:text-[28px]">
                    {label}
                </span>
                <ChevronRight
                    aria-hidden
                    strokeWidth={1.75}
                    className="size-7 shrink-0 text-[#fbe6cb] transition duration-[120ms] group-hover:translate-x-1 group-hover:text-ember-300"
                />
            </button>
        </li>
    );
}

/** A round portrait; its picture is drawn at the size of the largest screen and fitted. */
function Portrait({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                MEDALLION,
                'border-pewter-500 transition-colors duration-[120ms] [&_[role=img]]:!size-full [&>*]:size-full',
                className,
            )}
        >
            {children}
        </span>
    );
}
