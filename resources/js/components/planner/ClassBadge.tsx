import { classArt } from '@/lib/classArt';
import { cn } from '@/lib/utils';

/**
 * Whose build it is: the class on stone, then the ascendancy on what its art is about,
 * under a shade that keeps the name readable. A class alone takes the whole badge.
 */
export default function ClassBadge({
    className,
    ascendancyName,
}: {
    className: string;
    ascendancyName: string | null;
}) {
    const fill = classArt(ascendancyName)?.fill;

    return (
        // The rim is the outer plate showing around the inner one: a border would be cut.
        <p
            className="mx-auto w-fit max-w-full bg-pewter-500 p-px font-label text-[19px] leading-none sm:mx-0"
            style={{ clipPath: 'var(--chamfer)' }}
        >
            <span
                className="flex items-stretch bg-stone-800"
                style={{ clipPath: 'var(--chamfer)' }}
            >
                <span className="px-3.5 py-2 text-pewter-300">{className}</span>
                {ascendancyName && (
                    <span
                        className={cn(
                            'border-l border-pewter-500 px-3.5 py-2 text-paper',
                            !fill && 'bg-stone-700',
                        )}
                        style={
                            fill
                                ? {
                                      backgroundImage: `linear-gradient(#0000004d, #0000004d), url(${fill})`,
                                      backgroundSize: 'auto, 300px auto',
                                      backgroundPosition: '20% 40%',
                                  }
                                : undefined
                        }
                    >
                        {ascendancyName}
                    </span>
                )}
            </span>
        </p>
    );
}
