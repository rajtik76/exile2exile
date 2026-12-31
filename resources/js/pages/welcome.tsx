import { Head, Link } from '@inertiajs/react';
import Hero from '@/components/landing/Hero';
import LeagueStrip from '@/components/landing/LeagueStrip';
import LootDrops from '@/components/landing/LootDrops';
import PobImportBar from '@/components/landing/PobImportBar';
import LazyMount from '@/components/LazyMount';
import { useDataVersion } from '@/lib/usePatchStatus';
import { feed } from '@/routes/patches';
import '../../css/landing.css';
import book from '../../images/landing/about.webp';
import plannerSkills from '../../images/landing/planner-skills.webp';
import toolkitGear from '../../images/landing/toolkit-gear.webp';
import toolkitSkills from '../../images/landing/toolkit-skills.webp';
import toolkitTooltip from '../../images/landing/toolkit-tooltip.webp';
import toolkitTree from '../../images/landing/toolkit-tree.webp';
import plannerPhases from '../../images/news/pob-phases.webp';

/**
 * The landing: the league strip, the build planner's hero, a Path of Building import, and
 * what the planner, its loot filter, the patch alerts and the toolkit offer. Layout and art
 * live in landing.css.
 */
export default function Welcome() {
    return (
        <>
            <Head title="Free Path of Exile 2 tools" />

            <div className="landing">
                <LeagueStrip />
                <Rule />
                <Hero />
                <Rule />
                <PobImportBar />
                <Rule />
                <BuildPlanner />
                <Rule />
                <LootFilter />
                <Rule />
                <Patches />
                <Rule />
                <Toolkit />
                <About />
            </div>
        </>
    );
}

function Rule() {
    return <div className="rule" aria-hidden />;
}

/** A picture below the first screen, fetched only once the visitor scrolls near it. */
function LazyArt({
    src,
    alt = '',
    className,
}: {
    src: string;
    alt?: string;
    className: string;
}) {
    return (
        <LazyMount className={className} fallback={null}>
            <img src={src} alt={alt} />
        </LazyMount>
    );
}

function BuildPlanner() {
    return (
        <section className="planner band" aria-labelledby="planner-title">
            <div className="copy">
                <h2 id="planner-title">From the first act to the endgame</h2>
                <p>
                    Split a build into phases. Each one has its own gear, skills
                    and passive tree, in windows you already know from the game.
                </p>
                <ul className="facts">
                    <li>
                        Bring all your loadouts from Path of Building, and take
                        them back
                    </li>
                    <li>Share it with a link, no account needed</li>
                    <li>Only you can edit it, with your own secret key</li>
                </ul>
            </div>
            <div className="windows">
                <LazyArt
                    className="window phases"
                    src={plannerPhases}
                    alt="A build in the planner, with the menu of its phases open"
                />
                <LazyArt
                    className="window skills"
                    src={plannerSkills}
                    alt="The skills window of the build planner"
                />
            </div>
        </section>
    );
}

function LootFilter() {
    return (
        <section className="loot band" aria-labelledby="loot-title">
            <div className="copy">
                <h2 id="loot-title">And get a loot filter made for it</h2>
                <div>
                    <p>
                        It starts from NeverSink&apos;s filter, then adds what
                        your build needs and what the league pays for.
                    </p>
                    <ul className="facts">
                        <li>
                            Highlights the bases and mods your build looks for
                        </li>
                        <li>
                            Keeps NeverSink&apos;s styles and all seven
                            strictness levels
                        </li>
                    </ul>
                </div>
            </div>
            <LootDrops />
        </section>
    );
}

function Patches() {
    const dataVersion = useDataVersion();

    return (
        <section className="patches band" aria-labelledby="patches-title">
            <div className="copy">
                <h2 id="patches-title">Know when a new patch is out</h2>
                <p>
                    I watch the game&apos;s patch server. Follow the RSS feed,
                    or let the webhook call your own app or Discord bot.
                </p>
                <div className="links">
                    <Link className="text-link" href="/patch-webhook">
                        Set up the webhook
                    </Link>
                    <a className="text-link" href={feed.url()}>
                        RSS feed
                    </a>
                </div>
            </div>
            <figure className="message">
                <figcaption>patch.released</figcaption>
                <pre>
                    <i>
                        {'POST https://example.com/poe2-hook\n'}
                        {'X-Poe2-Signature: sha256=…\n\n'}
                    </i>
                    {'{\n  "event": '}
                    <b>&quot;patch.released&quot;</b>
                    {',\n  "game": '}
                    <b>&quot;poe2&quot;</b>
                    {',\n  "version": '}
                    <b>&quot;{dataVersion ?? '1.0.1.2.2'}&quot;</b>
                    {'\n}'}
                </pre>
            </figure>
        </section>
    );
}

/** What the toolkit draws, each piece as this site shows it. */
const TOOLKIT_PIECES = [
    { name: 'Passive tree', art: toolkitTree },
    { name: 'Item tooltips', art: toolkitTooltip },
    { name: 'Equipment', art: toolkitGear },
    { name: 'Skills', art: toolkitSkills },
];

function Toolkit() {
    return (
        <section className="toolkit band" aria-labelledby="toolkit-title">
            <div className="copy">
                <h2 id="toolkit-title">Drawn by my own poe2-toolkit</h2>
                <p>
                    The library behind this site reads the game files and draws
                    them the way the game does. It is free and on npm, so you
                    can build your own Path of Exile 2 tool with it.
                </p>
            </div>
            <ul className="pieces">
                {TOOLKIT_PIECES.map(({ name, art }) => (
                    <li key={name}>
                        <LazyArt className="piece" src={art} />
                        <span>{name}</span>
                    </li>
                ))}
            </ul>
            <div className="links">
                <ExternalLink href="https://poe2-toolkit.rajtik.com">
                    Explore the toolkit
                </ExternalLink>
                <ExternalLink href="https://github.com/rajtik76/poe2-toolkit">
                    poe2-toolkit on GitHub
                </ExternalLink>
            </div>
        </section>
    );
}

/** Why this exists, in the author's own words, over the candlelit book. */
function About() {
    return (
        <section className="free band" id="why" aria-labelledby="about-title">
            <LazyArt className="backdrop" src={book} />
            <div className="copy">
                <h2 id="about-title" className="big">
                    No ads.
                    <br />
                    Nothing to buy.
                    <br />
                    All of it open source.
                </h2>
                <p>
                    There are no accounts and no paid tier. It started as a
                    passive tree planner I wanted for myself, and it grew from
                    there. Read the code, report a bug or send a fix.
                </p>
                <p className="signoff">From one exile to another.</p>
                <div className="links">
                    <ExternalLink href="https://github.com/rajtik76/exile2exile">
                        Source on GitHub
                    </ExternalLink>
                </div>
            </div>
        </section>
    );
}

function ExternalLink({ href, children }: { href: string; children: string }) {
    return (
        <a
            className="text-link"
            href={href}
            target="_blank"
            rel="noopener noreferrer"
        >
            {children}
        </a>
    );
}
