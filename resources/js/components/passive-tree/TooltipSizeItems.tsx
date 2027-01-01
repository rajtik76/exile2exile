import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import {
    setTooltipSize,
    TOOLTIP_SIZES,
    useTooltipSize,
} from '@/lib/tooltipSize';

/** The size of the tooltips in the menu of a tree; away on touch, which has one size. */
export default function TooltipSizeItems({
    isParted = false,
}: {
    /** Parted from the actions above it. */
    isParted?: boolean;
}) {
    const size = useTooltipSize();

    return (
        <div className="hidden font-display pointer-fine:block">
            {isParted && (
                <DropdownMenu.Separator className="my-1.5 h-px bg-pewter-900" />
            )}
            <DropdownMenu.Label className="px-4 pt-2 font-label text-[16px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase">
                Tooltip size
            </DropdownMenu.Label>
            <DropdownMenu.RadioGroup
                value={String(size)}
                className="mx-4 mb-2 grid w-[240px] grid-cols-4 border-b border-pewter-700"
            >
                {TOOLTIP_SIZES.map((option) => (
                    <DropdownMenu.RadioItem
                        key={option}
                        value={String(option)}
                        onSelect={(event) => {
                            // Open still, for another try.
                            event.preventDefault();
                            setTooltipSize(option);
                        }}
                        className="cursor-pointer py-2.5 text-center text-[17px] leading-none text-bone outline-none data-[highlighted]:text-ember-300 data-[state=checked]:text-ember-400 data-[state=checked]:shadow-[inset_0_-2px_var(--color-ember-500)]"
                    >
                        {option * 100}%
                    </DropdownMenu.RadioItem>
                ))}
            </DropdownMenu.RadioGroup>
        </div>
    );
}
