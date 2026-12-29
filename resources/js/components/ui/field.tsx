import { cn } from '@/lib/utils';

/**
 * The form controls of every tool. One look, `.field-line`: text on a pewter line
 * that turns ember on focus and blood when `invalid`. Only the multi-line field
 * keeps a frame, which shows how far there is to write.
 */

/** A bare input on the line; exported so bespoke inputs (mod values) match exactly. */
export const INPUT_CLASS =
    'field-line h-auto w-full min-w-0 bg-transparent px-0.5 py-1 font-display text-[17px] text-paper outline-none placeholder:text-mist';

const AREA_CLASS =
    'w-full rounded-[2px] border border-pewter-900 bg-void/60 font-display text-[17px] text-paper outline-none transition-colors duration-[120ms] placeholder:text-mist hover:border-pewter-700 focus-visible:border-ember-500';

/** An input sharing its line with an icon before it and buttons after it (`children`). */
export function TextField({
    icon,
    invalid = false,
    className,
    children,
    ...props
}: React.ComponentProps<'input'> & {
    icon?: React.ReactNode;
    invalid?: boolean;
}) {
    return (
        <div
            className={cn('field-line', invalid && 'field-line-bad', className)}
        >
            {icon}
            <input
                type="text"
                aria-invalid={invalid || undefined}
                {...props}
            />
            {children}
        </div>
    );
}

export function TextInput({
    className,
    ...props
}: React.ComponentProps<'input'>) {
    return <input className={cn(INPUT_CLASS, className)} {...props} />;
}

export function TextArea({
    className,
    ...props
}: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            className={cn(AREA_CLASS, 'scroll-quiet resize-y p-3', className)}
            {...props}
        />
    );
}

export function NumberInput({
    className,
    ...props
}: React.ComponentProps<'input'>) {
    return (
        <input
            type="number"
            className={cn(INPUT_CLASS, className)}
            {...props}
        />
    );
}

export function SelectInput({
    className,
    ...props
}: React.ComponentProps<'select'>) {
    return (
        <select
            // The options' ground: some systems paint the open list in it.
            className={cn(
                INPUT_CLASS,
                'select-line pr-6 [&>option]:bg-ink',
                className,
            )}
            {...props}
        />
    );
}

/** A digit-only text field - no spinner, and an empty value shows blank, not a 0. */
export function NumberField({
    value,
    onChange,
    placeholder = '0',
    className,
}: {
    value: number;
    onChange: (value: number) => void;
    placeholder?: string;
    className?: string;
}) {
    return (
        <input
            type="text"
            inputMode="numeric"
            value={value === 0 ? '' : String(value)}
            placeholder={placeholder}
            onChange={(event) => {
                // Digits only, no leading zeros - a lone 0 clears the field.
                const digits = event.target.value
                    .replace(/[^0-9]/g, '')
                    .replace(/^0+/, '');
                onChange(digits === '' ? 0 : Number(digits));
            }}
            className={className}
        />
    );
}
