import { cn } from '@/lib/utils';

/**
 * Shared planner form controls. One input look - a void field in a line border
 * that lights ember on focus - reused by the title field, entry name/note inputs,
 * mod value boxes and number fields, so every input matches.
 */

/** The base input styling; exported so bespoke inputs (mod values) match exactly. */
export const INPUT_CLASS =
    'w-full rounded-[var(--pl-radius)] border border-[var(--pl-input-border)] bg-[var(--pl-input-bg)] text-[var(--pl-text-strong)] outline-none transition-[border-color,box-shadow] duration-[120ms] placeholder:text-[var(--pl-faint)] hover:border-line-strong focus-visible:border-[var(--pl-focus)] focus-visible:shadow-[0_0_0_3px_rgba(255,154,77,0.22)]';

export function TextInput({
    className,
    ...props
}: React.ComponentProps<'input'>) {
    return (
        <input
            className={cn(INPUT_CLASS, 'pl-text-sm px-2.5 py-1.5', className)}
            {...props}
        />
    );
}

export function TextArea({
    className,
    ...props
}: React.ComponentProps<'textarea'>) {
    return (
        <textarea
            className={cn(INPUT_CLASS, 'pl-text-base resize-y p-3', className)}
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
            className={cn(INPUT_CLASS, 'pl-text-sm px-2 py-1', className)}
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
            className={cn(INPUT_CLASS, 'pl-text-sm px-2 py-1', className)}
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
