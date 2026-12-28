import { Head, Link } from '@inertiajs/react';
import Hero from '@/components/landing/Hero';
import LeagueStrip from '@/components/landing/LeagueStrip';
import LootDrops from '@/components/landing/LootDrops';
import PobImportBar from '@/components/landing/PobImportBar';
import LazyMount from '@/components/LazyMount';
import NewsCard from '@/components/news/NewsCard';
import planner from '@/routes/planner';
import '../../css/landing.css';
import ground from '../../images/filter/ground.jpg';
import book from '../../images/landing/about.webp';
import plannerGear from '../../images/landing/planner-gear.webp';
import plannerSkills from '../../images/landing/planner-skills.webp';
import toolkitTree from '../../images/landing/toolkit-tree.webp';

/**
 * The landing: the league strip, the painted hero with the three tools, a Path of
 * Building import, and what the build planner, its loot filter and the project
 * itself offer. Layout and art live in landing.css.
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
            <NewsCard />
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
                <h2 id="planner-title">
                    Plan the whole build, then send one link
                </h2>
                <p>
                    Gear, runes, skills and the passive tree sit together in
                    windows you already know from the game.
                </p>
                <ul className="facts">
                    <li>
                        Split it into phases, from the campaign to the endgame
                    </li>
                    <li>Share it with a link, no account needed</li>
                    <li>Only you can edit it, with your own secret key</li>
                </ul>
                <div className="links">
                    <Link className="cta" href={planner.create.url()}>
                        Plan a build
                    </Link>
                </div>
            </div>
            <div className="windows">
                <LazyArt
                    className="window"
                    src={plannerGear}
                    alt="The equipment window of the build planner"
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
            <LazyArt className="backdrop" src={ground} />
            <div className="copy">
                <h2 id="loot-title">And get a loot filter made for it</h2>
                <p>
                    Save your plan and the Build planner turns it into an
                    in-game filter. It starts from NeverSink&apos;s, then adds
                    what your build needs and what the league pays for.
                </p>
                <ul className="facts">
                    <li>Highlights the bases and mods your build looks for</li>
                    <li>Follows the prices of the current league</li>
                    <li>
                        Keeps NeverSink&apos;s styles and all seven strictness
                        levels
                    </li>
                </ul>
            </div>
            <LootDrops />
        </section>
    );
}

function Patches() {
    return (
        <section className="patches band" aria-labelledby="patches-title">
            <h2 id="patches-title">Follows the game, patch by patch</h2>
            <p>
                New patches are spotted automatically, and the tree, gems, items
                and mods are rebuilt straight from the game files.
            </p>
        </section>
    );
}

function Toolkit() {
    return (
        <section className="toolkit band" aria-labelledby="toolkit-title">
            <LazyArt className="backdrop" src={toolkitTree} />
            <div className="copy">
                <h2 id="toolkit-title">Drawn by my own poe2-toolkit</h2>
                <p>
                    The passive tree, item tooltips, equipment and skill windows
                    on this site all come from poe2-toolkit, the library I write
                    alongside it. It reads the game files and draws them the way
                    the game does.
                </p>
                <p>
                    It is free and on npm, so you can build your own Path of
                    Exile 2 tool with it.
                </p>
                <div className="links">
                    <ExternalLink href="https://poe2-toolkit.rajtik.com">
                        Explore the toolkit
                    </ExternalLink>
                    <ExternalLink href="https://github.com/rajtik76/poe2-toolkit">
                        poe2-toolkit on GitHub
                    </ExternalLink>
                </div>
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
