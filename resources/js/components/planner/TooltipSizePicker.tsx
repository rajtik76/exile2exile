import { useId, useState } from 'react';
import { useDismiss } from '@/hooks/use-dismiss';
import {
    setTooltipSize,
    TOOLTIP_SIZES,
    useTooltipSize,
} from '@/lib/tooltipSize';

/** The size of the tooltips, picked beside the navigator of the sections, with a sample of it. */
export default function TooltipSizePicker({
    className,
}: {
    /** The look of the button, shared with the sections above it. */
    className: string;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const rootRef = useDismiss<HTMLDivElement>(isOpen, () => setIsOpen(false));
    const size = useTooltipSize();
    const name = useId();

    return (
        <div
            ref={rootRef}
            className="relative mt-2.5 hidden lg:pointer-fine:block"
        >
            <button
                type="button"
                aria-label="Tooltip size"
                aria-expanded={isOpen}
                onClick={() => setIsOpen((open) => !open)}
                className={className}
            >
                <span
                    aria-hidden
                    className="flex h-6 items-baseline text-[16px] leading-6"
                >
                    A<span className="text-[23px]">A</span>
                </span>
                <span aria-hidden>Tooltips</span>
            </button>
            {isOpen && (
                <fieldset className="sheet absolute! bottom-0 left-full ml-3 w-[300px] px-5 pt-[18px] pb-5 font-display text-paper">
                    <legend className="float-left mb-3 w-full font-label text-[17px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase">
                        Tooltip size
                    </legend>
                    <div className="clear-both grid grid-cols-4 border-b border-pewter-700">
                        {TOOLTIP_SIZES.map((option) => (
                            <label
                                key={option}
                                className="cursor-pointer py-2.5 text-center text-[18px] leading-none text-bone transition-colors duration-[120ms] hover:text-ember-300 has-checked:text-ember-400 has-checked:shadow-[inset_0_-2px_var(--color-ember-500)] has-focus-visible:outline-2 has-focus-visible:outline-ember-400"
                            >
                                <input
                                    type="radio"
                                    name={name}
                                    className="sr-only"
                                    checked={option === size}
                                    onChange={() => setTooltipSize(option)}
                                />
                                {option * 100}%
                            </label>
                        ))}
                    </div>
                    {/* As tall as the largest, so that picking moves nothing. */}
                    <p
                        aria-hidden
                        className="mt-3.5 flex h-[58px] items-center justify-center border border-pewter-900 bg-black font-label whitespace-nowrap text-[#8888ff]"
                        style={{ fontSize: `${16 * size}px` }}
                    >
                        +38 to Strength
                    </p>
                </fieldset>
            )}
        </div>
    );
}
