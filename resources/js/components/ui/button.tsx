import { cn } from '@/lib/utils';

type Variant =
    | 'primary'
    | 'ghost'
    | 'outline'
    | 'danger'
    | 'destroy'
    | 'done';
type Size = 'sm' | 'md' | 'lg' | 'tall' | 'hero';

/**
 * Copper is the one main action of a screen; every other button is only its
 * words, red for the destructive ones. `outline` is the other choice beside the
 * copper one, over a picture. `destroy` frames the final, irreversible step.
 * `done` confirms a finished action (copied).
 */
const VARIANTS: Record<Variant, string> = {
    primary: 'btn-copper',
    ghost: 'btn-plain',
    outline: 'btn-outline',
    danger: 'btn-plain btn-danger',
    destroy: 'btn-danger',
    done: 'btn-plain text-verdigris',
};

/** The classes of a {@link Button}, for a link that looks like one. */
export function buttonClass({
    variant = 'ghost',
    size = 'md',
    className,
}: {
    variant?: Variant;
    size?: Size;
    className?: string;
} = {}): string {
    return cn(
        'btn btn-display',
        VARIANTS[variant],
        size === 'sm' && 'btn-sm',
        size === 'lg' && 'btn-lg',
        size === 'tall' && 'btn-tall',
        size === 'hero' && 'btn-hero',
        className,
    );
}

/**
 * The single button used across the tools, so Save, "Add entry", delete and every
 * toggle share one look. `active` applies the pressed state (for toggles); `icon`
 * makes a square icon button.
 */
export default function Button({
    variant = 'ghost',
    size = 'md',
    active = false,
    icon = false,
    leadingPlus = false,
    type = 'button',
    className,
    children,
    ...props
}: React.ComponentProps<'button'> & {
    variant?: Variant;
    size?: Size;
    active?: boolean;
    icon?: boolean;
    /** Prefix an optically-centred "+" glyph (for the "add" buttons). */
    leadingPlus?: boolean;
}) {
    return (
        <button
            type={type}
            aria-pressed={active || undefined}
            className={buttonClass({
                variant,
                size,
                className: cn(
                    active && 'btn-on',
                    icon && 'size-7 p-0',
                    className,
                ),
            })}
            {...props}
        >
            {leadingPlus && (
                <svg
                    aria-hidden
                    viewBox="0 0 16 16"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    strokeLinecap="round"
                    className="size-[1.1em] shrink-0"
                >
                    <path d="M8 3.5 V12.5 M3.5 8 H12.5" />
                </svg>
            )}
            {children}
        </button>
    );
}

/**
 * A segmented control (Edit/Preview, Skill/Support, type filter):
 * words parted by hairlines, the active one over an ember underline.
 */
export function SegmentedControl<T extends string>({
    options,
    value,
    onChange,
    className,
}: {
    options: Array<{
        value: T;
        label: React.ReactNode;
        title?: string;
        ariaLabel?: string;
    }>;
    value: T;
    onChange: (value: T) => void;
    className?: string;
}) {
    return (
        <div className={cn('seg', className)}>
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    title={option.title}
                    aria-label={option.ariaLabel}
                    aria-pressed={value === option.value}
                    onClick={() => onChange(option.value)}
                    className="capitalize"
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}
