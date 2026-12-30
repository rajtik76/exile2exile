import { Pause, Play } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FOCUS_RING } from '@/components/passive-tree/chrome';
import type { NewsEntry } from '@/lib/news';

/** Tailwind's `sm`, below which the narrow crop is used. */
const NARROW = '(max-width: 639px)';

/** The picture of an entry, or its silent video over the still that stands in for it. */
export default function NewsMedia({ alt, wide, narrow }: NewsEntry['media']) {
    return (
        <div className="relative mt-3 border border-pewter-900">
            <picture>
                <source
                    media={NARROW}
                    srcSet={narrow.image}
                    width={narrow.width}
                    height={narrow.height}
                />
                <img
                    src={wide.image}
                    alt={alt}
                    width={wide.width}
                    height={wide.height}
                    className="h-auto w-full"
                />
            </picture>
            {wide.video && narrow.video && (
                <Film wide={wide.video} narrow={narrow.video} />
            )}
        </div>
    );
}

/**
 * Plays while it is on screen, and is not downloaded before. With reduced motion it waits
 * for its button.
 */
function Film({ wide, narrow }: { wide: string; narrow: string }) {
    const ref = useRef<HTMLVideoElement>(null);
    const isStopped = useRef(false);
    const [isPlaying, setIsPlaying] = useState(false);

    useEffect(() => {
        const film = ref.current;

        if (!film || typeof IntersectionObserver === 'undefined') {
            return;
        }

        isStopped.current = window.matchMedia(
            '(prefers-reduced-motion: reduce)',
        ).matches;

        const observer = new IntersectionObserver(
            // One call may bring several reports, the last is how it is now.
            (entries) => {
                if (!entries.at(-1)?.isIntersecting) {
                    film.pause();
                } else if (!isStopped.current) {
                    play(film);
                }
            },
            { threshold: 0.4 },
        );

        observer.observe(film);

        return () => observer.disconnect();
    }, []);

    function toggle(): void {
        const film = ref.current;

        if (!film) {
            return;
        }

        isStopped.current = !film.paused;

        if (film.paused) {
            play(film);
        } else {
            film.pause();
        }
    }

    const Icon = isPlaying ? Pause : Play;

    return (
        <>
            <video
                ref={ref}
                muted
                loop
                playsInline
                preload="none"
                aria-hidden
                onPlay={() => setIsPlaying(true)}
                onPause={() => setIsPlaying(false)}
                className="absolute inset-0 size-full object-cover"
            >
                <source src={narrow} type="video/mp4" media={NARROW} />
                <source src={wide} type="video/mp4" />
            </video>
            <button
                type="button"
                onClick={toggle}
                aria-label={isPlaying ? 'Pause the video' : 'Play the video'}
                className={`${FOCUS_RING} absolute bottom-2 left-2 grid size-9 place-items-center bg-ink/80 text-paper transition-colors duration-[120ms] hover:text-ember-300`}
            >
                <Icon
                    size={16}
                    fill="currentColor"
                    strokeWidth={0}
                    aria-hidden
                />
            </button>
        </>
    );
}

/** A browser may refuse to play (power saving); the still and the button stay. */
function play(film: HTMLVideoElement): void {
    film.play().catch(() => {});
}
