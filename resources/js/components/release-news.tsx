import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, FocusEvent, RefObject } from 'react';
import ExternalIcon from '@/components/external-icon';
import campaignArtSmall from '../../images/landing/news-campaign-small.webp';
import campaignArt from '../../images/landing/news-campaign.webp';
import classesArtSmall from '../../images/landing/news-classes-small.webp';
import classesArt from '../../images/landing/news-classes.webp';
import conquerorsArtSmall from '../../images/landing/news-conquerors-small.webp';
import conquerorsArt from '../../images/landing/news-conquerors.webp';
import treeArtSmall from '../../images/landing/news-tree-small.webp';
import treeArt from '../../images/landing/news-tree.webp';

const ANNOUNCEMENT_URL = 'https://pathofexile2.com/fullrelease';

type Leaf = {
    numeral: string;
    tag: string;
    kicker: string;
    title: string;
    /** Words wrapped in *asterisks* are highlighted. */
    summary: string;
    facts: { lead: string; rest: string }[];
    anchor: string;
    art: string;
    /** The phone carousel's lighter copy of the art. */
    artSmall: string;
    /** Busy art that needs a deeper veil behind the copy. */
    busyArt?: boolean;
};

/** Summaries of the official 1.0 announcement; each leaf links to its section there. */
export const LEAVES: Leaf[] = [
    {
        numeral: 'I',
        tag: 'Campaign',
        kicker: 'Campaign',
        title: 'The Story is Complete',
        summary:
            '*Acts 5* and *6* bring you back to an Oriath ravaged by countless disasters. Put an end to the Twilight Order and the Beast once and for all.',
        facts: [
            { lead: '24', rest: 'new areas' },
            { lead: '18', rest: 'unique bosses' },
            { lead: '20+', rest: 'Champion Rares' },
        ],
        anchor: 'campaign',
        art: campaignArt,
        artSmall: campaignArtSmall,
    },
    {
        numeral: 'II',
        tag: 'New classes',
        kicker: 'New classes',
        title: 'The Shadow and the Duelist',
        summary:
            '*The Shadow* strikes from Stealth with daggers and chained traps. *The Duelist* flows between Ready, Sand and Blood Stance with a sword in hand.',
        facts: [
            { lead: 'Stealth', rest: 'mechanic' },
            { lead: 'Traps', rest: 'weapon type' },
            { lead: 'Stances', rest: 'for swords' },
        ],
        anchor: 'classes',
        art: classesArt,
        artSmall: classesArtSmall,
    },
    {
        numeral: 'III',
        tag: 'Conquerors',
        kicker: 'New league',
        title: 'Conquerors of Wraeclast',
        summary:
            'Join Varek and his mercenaries, *raise an army* and build a stronghold. Stop the awakening of the ancient Blood Lord.',
        facts: [
            { lead: '70+', rest: 'points of interest' },
            { lead: '3', rest: 'factions' },
            { lead: '100+', rest: 'castles to siege' },
        ],
        anchor: 'conquerors',
        art: conquerorsArt,
        artSmall: conquerorsArtSmall,
    },
    {
        numeral: 'IV',
        tag: 'Passive tree',
        kicker: 'Passive tree',
        title: 'Passive Skill Tree Rework',
        summary:
            'A major makeover with *hundreds of new stats*. Every Jewel Socket now sits inside a cluster, so you pick the clusters your build really needs.',
        facts: [
            { lead: 'Hundreds', rest: 'of new stats' },
            { lead: 'Jewel Sockets', rest: 'in clusters' },
        ],
        anchor: 'other',
        art: treeArt,
        artSmall: treeArtSmall,
        busyArt: true,
    },
];

/**
 * What 1.0 brings, as a slanted image accordion under the league strip.
 * The leaves take turns on their own; a thin bar on the open leaf runs out
 * before the next one opens. Hover and focus open a leaf and hold the turn,
 * and so does scrolling the row out of view. On phones the same leaves run
 * as a swipeable carousel with dots. Styled by landing.css, which also drops
 * the timer for reduced motion.
 */
export default function ReleaseNews() {
    const [openIndex, setOpenIndex] = useState(0);
    const leavesRef = useLeafHeight();
    const [hovered, setHovered] = useState(false);
    const [focused, setFocused] = useState(false);
    const inView = useInView(leavesRef);
    useCarouselSync(leavesRef, openIndex, setOpenIndex);
    const paused = hovered || focused || !inView;
    const openNext = () => setOpenIndex((index) => (index + 1) % LEAVES.length);
    const onBlur = (event: FocusEvent<HTMLDivElement>) => {
        if (!event.currentTarget.contains(event.relatedTarget)) {
            setFocused(false);
        }
    };

    return (
        <section className="chronicle" aria-labelledby="chronicle-title">
            <div className="chronicle-head">
                <h2 id="chronicle-title">What the full release brings</h2>
                <p>
                    Four things worth knowing before you plan a build. Read the
                    short version here, or go straight to{' '}
                    <span className="whitespace-nowrap">
                        <a
                            href={ANNOUNCEMENT_URL}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            the official announcement
                        </a>
                        .
                    </span>
                </p>
            </div>

            <div
                className={paused ? 'leaves is-paused' : 'leaves'}
                style={leafWeights(openIndex)}
                ref={leavesRef}
                onPointerEnter={() => setHovered(true)}
                onPointerLeave={() => setHovered(false)}
                onFocus={() => setFocused(true)}
                onBlur={onBlur}
            >
                {LEAVES.map((leaf, index) => (
                    <LeafPanel
                        key={leaf.anchor}
                        leaf={leaf}
                        index={index}
                        open={index === openIndex}
                        onOpen={() => setOpenIndex(index)}
                        onTurnEnd={openNext}
                    />
                ))}
            </div>

            <div className="leaf-dots">
                {LEAVES.map((leaf, index) => (
                    <button
                        key={leaf.anchor}
                        type="button"
                        aria-label={`Show ${leaf.tag}`}
                        aria-current={index === openIndex}
                        onClick={() => setOpenIndex(index)}
                    />
                ))}
            </div>
        </section>
    );
}

/**
 * Mirrors the row's height into --leaf-h, the run of the slant, so the
 * collapsed labels can tilt to the exact angle of the leaf edges.
 */
function useLeafHeight() {
    const ref = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const leaves = ref.current;

        if (!leaves || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(([entry]) => {
            leaves.style.setProperty(
                '--leaf-h',
                `${entry.contentRect.height}px`,
            );
        });
        observer.observe(leaves);

        return () => observer.disconnect();
    }, []);

    return ref;
}

const CAROUSEL_QUERY = '(max-width: 820px)';

/**
 * On phones the leaves scroll sideways: the open leaf is scrolled into view,
 * and a swipe that comes to rest opens the leaf it landed on. Only resting
 * positions count, so a smooth scroll past other slides does not fight back.
 */
function useCarouselSync(
    ref: RefObject<HTMLDivElement | null>,
    openIndex: number,
    setOpenIndex: (index: number) => void,
) {
    useEffect(() => {
        const track = ref.current;

        if (!track || !window.matchMedia?.(CAROUSEL_QUERY).matches) {
            return;
        }

        const left = openIndex * track.clientWidth;

        if (Math.abs(track.scrollLeft - left) > 1) {
            const still = window.matchMedia(
                '(prefers-reduced-motion: reduce)',
            ).matches;
            track.scrollTo({ left, behavior: still ? 'auto' : 'smooth' });
        }
    }, [ref, openIndex]);

    useEffect(() => {
        const track = ref.current;

        if (!track) {
            return;
        }

        let settle = 0;
        const onScroll = () => {
            window.clearTimeout(settle);
            settle = window.setTimeout(() => {
                if (track.clientWidth > 0) {
                    setOpenIndex(
                        Math.round(track.scrollLeft / track.clientWidth),
                    );
                }
            }, 150);
        };
        track.addEventListener('scroll', onScroll, { passive: true });

        return () => {
            window.clearTimeout(settle);
            track.removeEventListener('scroll', onScroll);
        };
    }, [ref, setOpenIndex]);
}

/** False while the element is scrolled out of view; true where that cannot be told. */
function useInView(ref: RefObject<HTMLElement | null>) {
    const [inView, setInView] = useState(true);

    useEffect(() => {
        const element = ref.current;

        if (!element || typeof IntersectionObserver === 'undefined') {
            return;
        }

        const observer = new IntersectionObserver(([entry]) =>
            setInView(entry.isIntersecting),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, [ref]);

    return inView;
}

/** How much more of the row the open leaf takes than a closed one. */
const OPEN_WEIGHT = 4.2;

/**
 * The row's weights: one animated number per leaf (registered in landing.css),
 * 1 for a closed leaf and OPEN_WEIGHT for the open one, plus their sum.
 */
function leafWeights(openIndex: number): CSSProperties {
    const weights = Object.fromEntries(
        LEAVES.map((_, index) => [
            `--leaf-g${index}`,
            index === openIndex ? OPEN_WEIGHT : 1,
        ]),
    );

    return {
        ...weights,
        '--leaves': LEAVES.length,
        '--leaf-grow': OPEN_WEIGHT,
        '--leaf-sum': `calc(${LEAVES.map((_, index) => `var(--leaf-g${index})`).join(' + ')})`,
    } as CSSProperties;
}

/**
 * One leaf of the row. It reads its own weight and the weights of the leaves
 * before it, which landing.css turns into a width and a transform, so a turn
 * moves the leaves without shifting the layout.
 */
function LeafPanel({
    leaf,
    index,
    open,
    onOpen,
    onTurnEnd,
}: {
    leaf: Leaf;
    index: number;
    open: boolean;
    onOpen: () => void;
    onTurnEnd: () => void;
}) {
    const href = `${ANNOUNCEMENT_URL}#${leaf.anchor}`;

    return (
        <article
            className={['leaf', open && 'is-open', leaf.busyArt && 'is-busy']
                .filter(Boolean)
                .join(' ')}
            style={
                {
                    '--leaf-i': index,
                    '--leaf-g': `var(--leaf-g${index})`,
                    '--leaf-before': `calc(0${LEAVES.slice(0, index)
                        .map((_, before) => ` + var(--leaf-g${before})`)
                        .join('')})`,
                } as CSSProperties
            }
            onPointerEnter={onOpen}
            onFocus={onOpen}
        >
            <div className="leaf-art" aria-hidden>
                <i
                    style={
                        {
                            '--art': `url('${leaf.art}')`,
                            '--art-small': `url('${leaf.artSmall}')`,
                        } as CSSProperties
                    }
                />
            </div>
            {open && <TurnTimer onEnd={onTurnEnd} />}
            <a
                className="leaf-hit"
                href={href}
                target="_blank"
                rel="noopener noreferrer"
                tabIndex={-1}
                aria-hidden
            />
            <div className="leaf-tag" aria-hidden>
                <span className="numeral">
                    <span>{leaf.numeral}</span>
                </span>
                <b>{leaf.tag}</b>
            </div>
            <div className="leaf-body">
                <p className="leaf-kicker">{leaf.kicker}</p>
                <h3>{leaf.title}</h3>
                <p>
                    <Highlighted text={leaf.summary} />
                </p>
                <ul className="facts">
                    {leaf.facts.map((fact) => (
                        <li key={fact.lead}>
                            <strong>{fact.lead}</strong> {fact.rest}
                        </li>
                    ))}
                </ul>
                <div className="leaf-actions">
                    <a
                        className="cta cta-small"
                        href={href}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={`${leaf.title}, read more on pathofexile2.com`}
                    >
                        Read more
                        <ExternalIcon />
                    </a>
                    <a
                        className="leaf-source"
                        href={href}
                        target="_blank"
                        rel="noopener noreferrer"
                        tabIndex={-1}
                    >
                        pathofexile2.com
                    </a>
                </div>
            </div>
        </article>
    );
}

/**
 * The bar whose CSS animation times the open leaf's turn. Listens natively:
 * React's animationend mapping depends on browser prefix sniffing.
 */
function TurnTimer({ onEnd }: { onEnd: () => void }) {
    const ref = useRef<HTMLElement>(null);
    const onEndRef = useRef(onEnd);

    useEffect(() => {
        onEndRef.current = onEnd;
    });

    useEffect(() => {
        const timer = ref.current;

        if (!timer) {
            return;
        }

        const end = () => onEndRef.current();
        timer.addEventListener('animationend', end);

        return () => timer.removeEventListener('animationend', end);
    }, []);

    return <i ref={ref} className="leaf-timer" aria-hidden />;
}

/** Renders *marked* words as highlights; odd parts of the split are the marked ones. */
function Highlighted({ text }: { text: string }) {
    return text
        .split('*')
        .map((part, index) =>
            index % 2 === 1 ? <strong key={index}>{part}</strong> : part,
        );
}
