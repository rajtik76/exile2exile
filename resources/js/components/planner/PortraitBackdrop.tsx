import { cn } from '@/lib/utils';

const FADED_RIM =
    'radial-gradient(circle at 50% 42%, black 44%, transparent 64%)';

/**
 * Class/ascendancy centre art as a page backdrop, starting just under the top nav. The
 * GGPK art is a round medallion (character centred, transparent corners), so the whole
 * circle is shown - every class stays visible - with its rim faded into the page. On a
 * phone all the text is over it, so there it is dimmer; `faint` is that at any width.
 */
export default function PortraitBackdrop({
    src,
    faint = false,
}: {
    src: string;
    faint?: boolean;
}) {
    return (
        <div
            aria-hidden
            className="pointer-events-none absolute inset-x-0 top-0 z-0 flex justify-center overflow-hidden"
        >
            <img
                alt=""
                src={src}
                className={cn(
                    'w-[620px] max-w-none opacity-20 select-none',
                    !faint && 'md:opacity-45',
                )}
                style={{ maskImage: FADED_RIM, WebkitMaskImage: FADED_RIM }}
            />
        </div>
    );
}
