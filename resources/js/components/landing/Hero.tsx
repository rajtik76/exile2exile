import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import TreeGraph from '@/components/landing/TreeGraph';
import planner from '@/routes/planner';
import heroSmall from '../../../images/landing/hero-small.webp';
import hero from '../../../images/landing/hero.webp';
import bellLit from '../../../images/landing/icon-bell-lit.webp';
import bell from '../../../images/landing/icon-bell.webp';
import swordsLit from '../../../images/landing/icon-swords-lit.webp';
import swords from '../../../images/landing/icon-swords.webp';
import treeLit from '../../../images/landing/icon-tree-lit.webp';
import tree from '../../../images/landing/icon-tree.webp';

/** The first screen: the painted scene, the name and the three tools. */
export default function Hero() {
    return (
        <section className="hero band">
            <picture>
                <source media="(max-width: 820px)" srcSet={heroSmall} />
                <img
                    className="hero-art"
                    src={hero}
                    alt=""
                    width={3072}
                    height={1741}
                    fetchPriority="high"
                />
            </picture>
            <div className="title">
                <h1>Exile to Exile</h1>
                <p>Free Path of Exile 2 tools, made by a player.</p>
            </div>
            <nav
                className="tools"
                id="tools"
                aria-label="Path of Exile 2 tools"
                tabIndex={-1}
            >
                <Tool
                    kind="tree"
                    href="/tree"
                    name="Tree planner"
                    note="Map your passives"
                    rest={tree}
                    lit={treeLit}
                >
                    <TreeGraph />
                </Tool>
                <Tool
                    kind="swords"
                    href={planner.create.url()}
                    name="Build planner"
                    note="Gear, gems and your loot filter"
                    rest={swords}
                    lit={swordsLit}
                />
                <Tool
                    kind="bell"
                    href="/patch-webhook"
                    name="Patch alerts"
                    note="Webhook for developers"
                    rest={bell}
                    lit={bellLit}
                />
            </nav>
        </section>
    );
}

/**
 * One tool, its icon painted twice: at rest, and lit for hover and focus.
 * landing.css cross-fades the two, and lights them by itself on touch screens.
 */
function Tool({
    kind,
    href,
    name,
    note,
    rest,
    lit,
    children,
}: {
    kind: 'tree' | 'swords' | 'bell';
    href: string;
    name: string;
    note: string;
    rest: string;
    lit: string;
    children?: ReactNode;
}) {
    return (
        <Link className={`tool ${kind}`} href={href}>
            <div className="icon">
                <img className="rest" src={rest} alt="" />
                <img className="lit" src={lit} alt="" />
                {children}
            </div>
            <strong>{name}</strong>
            <span>{note}</span>
        </Link>
    );
}
