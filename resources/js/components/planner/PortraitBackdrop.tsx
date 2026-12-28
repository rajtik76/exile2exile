import { classArt } from '@/lib/classArt';
import { cn } from '@/lib/utils';

const FADED_RIM =
    'radial-gradient(circle at 50% 42%, black 44%, transparent 64%)';

/**
 * The picture of a class or ascendancy behind the top of a build, starting just under the
 * top nav: the site's own one where there is one, set clear of the texts, else the game's
 * portrait.
 */
export default function PortraitBackdrop({
    name,
    portrait,
    faint = false,
}: {
    /** The chosen ascendancy's (else class's) display name; null while still choosing. */
    name: string | null;
    portrait: string | null;
    faint?: boolean;
}) {
    const art = classArt(name);

    if (art) {
        return (
            <>
                <picture
                    aria-hidden
                    className="pointer-events-none absolute inset-x-0 top-0 z-0 block overflow-hidden select-none"
                >
                    <source media="(min-width: 640px)" srcSet={art.wide} />
                    <img
                        alt=""
                        src={art.narrow}
                        className="relative left-[calc(50%-216px)] w-[386px] max-w-none sm:left-0 sm:ml-auto sm:w-[460px]"
                    />
                </picture>
                {/* On a phone the texts start under the picture. */}
                <div aria-hidden className="h-[118px] sm:hidden" />
            </>
        );
    }

    return portrait && <Medallion src={portrait} faint={faint} />;
}

/**
 * The GGPK art is a round medallion (character centred, transparent corners), so the whole
 * circle is shown - every class stays visible - with its rim faded into the page. On a
 * phone all the text is over it, so there it is dimmer; `faint` is that at any width.
 */
function Medallion({ src, faint }: { src: string; faint: boolean }) {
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
