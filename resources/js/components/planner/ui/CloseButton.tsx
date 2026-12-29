import { X } from 'lucide-react';
import { cn } from '@/lib/utils';

/** The quiet cross that closes or takes out what it stands beside. */
export default function CloseButton({
    label,
    className,
    ...props
}: Omit<React.ComponentProps<'button'>, 'children'> & { label: string }) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            className={cn(
                'inline-flex size-7 shrink-0 cursor-pointer items-center justify-center text-mist transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300 disabled:cursor-not-allowed disabled:opacity-45',
                className,
            )}
            {...props}
        >
            <X aria-hidden className="size-[18px]" strokeWidth={1.6} />
        </button>
    );
}
