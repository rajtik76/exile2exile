import { classArt } from '@/lib/classArt';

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
}: {
    /** The chosen ascendancy's (else class's) display name; null for a build without one. */
    name: string | null;
    portrait: string | null;
}) {
    const art = classArt(name);

    if (art) {
        return (
            <>
                {/* A long trail behind the figure is cut short where the name is close. */}
                <picture
                    aria-hidden
                    className="pointer-events-none absolute inset-x-0 top-0 z-0 block overflow-hidden select-none sm:max-lg:left-auto sm:max-lg:w-[490px] sm:max-lg:[mask-image:linear-gradient(to_right,transparent,black_30px)]"
                >
                    <source media="(min-width: 640px)" srcSet={art.wide} />
                    <img
                        alt=""
                        src={art.narrow}
                        className="relative left-[calc(50%-204px)] w-[386px] max-w-none sm:left-0 sm:ml-auto sm:h-[164.3px] sm:w-auto"
                    />
                </picture>
                {/* On a phone the texts start under the picture. */}
                <div aria-hidden className="h-[118px] sm:hidden" />
            </>
        );
    }

    return portrait && <Medallion src={portrait} />;
}

/**
 * The GGPK art is a round medallion (character centred, transparent corners), so the whole
 * circle is shown - every class stays visible - with its rim faded into the page. On a
 * phone all the text is over it, so there it is dimmer.
 */
function Medallion({ src }: { src: string }) {
    return (
        <div
            aria-hidden
            className="pointer-events-none absolute inset-x-0 top-0 z-0 flex justify-center overflow-hidden"
        >
            <img
                alt=""
                src={src}
                className="w-[620px] max-w-none opacity-20 select-none md:opacity-45"
                style={{ maskImage: FADED_RIM, WebkitMaskImage: FADED_RIM }}
            />
        </div>
    );
}
