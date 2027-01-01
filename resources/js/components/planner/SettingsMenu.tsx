import { Settings } from 'lucide-react';
import { useId, useState } from 'react';
import { ICON_STROKE } from '@/components/passive-tree/chrome';
import { useDismiss } from '@/hooks/use-dismiss';
import {
    setTooltipSize,
    TOOLTIP_SIZES,
    useTooltipSize,
} from '@/lib/tooltipSize';

/**
 * What the reader sets for the site, under the navigator of the sections and parted from it,
 * as it is no part of the build. Away on touch, where there is nothing to set yet.
 */
export default function SettingsMenu({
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
            <span
                aria-hidden
                className="mx-auto mb-2.5 block h-px w-11 bg-linear-to-r from-transparent via-pewter-300 to-transparent"
            />
            <button
                type="button"
                aria-label="Settings"
                aria-expanded={isOpen}
                onClick={() => setIsOpen((open) => !open)}
                className={className}
            >
                <Settings
                    aria-hidden
                    className="size-6 shrink-0 text-[#e2c9a6]"
                    strokeWidth={ICON_STROKE}
                />
                <span aria-hidden>Settings</span>
            </button>
            {isOpen && (
                <div
                    role="dialog"
                    aria-label="Settings"
                    className="sheet absolute! bottom-0 left-full ml-3 w-[300px] px-5 pt-[18px] pb-5 font-display text-paper"
                >
                    <h2 className="text-[24px] leading-none text-[#fbe6cb]">
                        Settings
                    </h2>
                    <fieldset className="mt-5">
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
                </div>
            )}
        </div>
    );
}
