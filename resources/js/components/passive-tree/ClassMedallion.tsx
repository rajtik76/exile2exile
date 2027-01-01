import { Lock } from 'lucide-react';
import type { CSSProperties } from 'react';
import { ringTints } from '@/lib/ascendancyTint';
import {
    centreArtUrl,
    findAscendancy,
    findClass,
    useClassCatalog,
} from '@/lib/classCatalog';
import { cn } from '@/lib/utils';

/** The tilt of the seam between the halves, by which the ring changes its colour too. */
const TILT = '17.7deg';

function Half({
    portrait,
    clip,
    shift,
}: {
    portrait: string;
    clip: string;
    /** How far along the picture its figure stands. */
    shift: string;
}) {
    return (
        <span
            className="absolute inset-0 bg-no-repeat"
            style={{
                clipPath: `polygon(${clip})`,
                backgroundImage: `url(${centreArtUrl(portrait)})`,
                backgroundSize: '150%',
                backgroundPosition: `${shift} 42%`,
            }}
        />
    );
}

/**
 * The class and the ascendancy of a tree in the middle of its dock: half a portrait of
 * each in a ring of their colours, or the class alone. Its size is the dock's.
 */
export default function ClassMedallion({
    className,
    ascendancy,
    isLocked = false,
}: {
    /** The class by name; null while it is not known. */
    className: string | null;
    /** The ascendancy by its id or GGG's internal one. */
    ascendancy: string | null;
    /** An imported build fixes both. */
    isLocked?: boolean;
}) {
    const { classes } = useClassCatalog();
    const cls = findClass(classes ?? [], className);
    const asc = findAscendancy(classes ?? [], className, ascendancy);
    const ring = ringTints(cls?.name ?? '', asc?.name ?? null);
    const label = asc && cls ? `${cls.name}, ${asc.name}` : (cls?.name ?? '');

    return (
        <span
            role="img"
            aria-label={label}
            title={isLocked ? 'Locked by the imported build' : undefined}
            className="pointer-events-auto relative block size-(--tree-hub) shrink-0 rounded-full"
            style={{
                background: `conic-gradient(from ${TILT}, ${ring.ascendancy} 0 172deg, ${ring.class} 188deg 352deg, ${ring.ascendancy} 360deg)`,
            }}
        >
            <span className="absolute inset-(--tree-ring) rounded-full bg-void">
                <span className="absolute inset-(--tree-ring-gap) overflow-hidden rounded-full">
                    {cls && asc && (
                        <>
                            <Half
                                portrait={cls.portrait}
                                clip="0 0, 66% 0, 34% 100%, 0 100%"
                                shift="92%"
                            />
                            <Half
                                portrait={asc.portrait}
                                clip="66% 0, 100% 0, 100% 100%, 34% 100%"
                                shift="8%"
                            />
                            <span
                                className="absolute -inset-y-[8%] left-1/2 w-[calc(2px+2*var(--tree-ring-gap))] border-x-(length:--tree-ring-gap) border-void bg-pewter-300"
                                style={{
                                    transform: `translateX(-50%) rotate(${TILT})`,
                                }}
                            />
                        </>
                    )}
                    {cls && !asc && (
                        <span
                            className="absolute inset-0 bg-cover bg-center"
                            style={
                                {
                                    backgroundImage: `url(${centreArtUrl(cls.portrait)})`,
                                } satisfies CSSProperties
                            }
                        />
                    )}
                </span>
            </span>
            {isLocked && (
                <span
                    className={cn(
                        'absolute right-0 bottom-0 grid size-7 place-items-center rounded-full',
                        'border border-pewter-700 bg-ink text-pewter-300',
                    )}
                >
                    <Lock aria-hidden className="size-3.5" />
                </span>
            )}
        </span>
    );
}
