import { useState } from 'react';
import { TextField } from '@/components/ui/field';

/** Where the edit token is re-typed to confirm a delete, hidden until asked for. */
export default function TokenField({
    value,
    onChange,
    onSubmit,
    invalid,
    className,
}: {
    value: string;
    onChange: (value: string) => void;
    onSubmit: () => void;
    invalid: boolean;
    className?: string;
}) {
    const [shown, setShown] = useState(false);

    return (
        <TextField
            className={className}
            invalid={invalid}
            autoFocus
            type={shown ? 'text' : 'password'}
            autoComplete="off"
            value={value}
            onChange={(event) => onChange(event.target.value)}
            onKeyDown={(event) => {
                // Never the surrounding editor's submit.
                if (event.key === 'Enter') {
                    event.preventDefault();
                    onSubmit();
                }
            }}
            placeholder="Edit token…"
            aria-label="Edit token"
        >
            <button
                type="button"
                onClick={() => setShown((current) => !current)}
                className="cursor-pointer text-mist transition-colors duration-[120ms] hover:text-paper"
            >
                {shown ? 'Hide' : 'Show'}
            </button>
        </TextField>
    );
}
