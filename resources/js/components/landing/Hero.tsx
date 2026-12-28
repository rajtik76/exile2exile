import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import TreeGraph from '@/components/landing/TreeGraph';
import NewsLine from '@/components/news/NewsLine';
import planner from '@/routes/planner';
import heroSmall from '../../../images/landing/hero-small.webp';
import hero from '../../../images/landing/hero.webp';
import bellLitSmall from '../../../images/landing/icon-bell-lit-small.webp';
import bellLit from '../../../images/landing/icon-bell-lit.webp';
import bellSmall from '../../../images/landing/icon-bell-small.webp';
import bell from '../../../images/landing/icon-bell.webp';
import swordsLitSmall from '../../../images/landing/icon-swords-lit-small.webp';
import swordsLit from '../../../images/landing/icon-swords-lit.webp';
import swordsSmall from '../../../images/landing/icon-swords-small.webp';
import swords from '../../../images/landing/icon-swords.webp';
import treeLitSmall from '../../../images/landing/icon-tree-lit-small.webp';
import treeLit from '../../../images/landing/icon-tree-lit.webp';
import treeSmall from '../../../images/landing/icon-tree-small.webp';
import tree from '../../../images/landing/icon-tree.webp';

/** An icon's two sizes, 360 and 620 pixels wide. */
interface IconArt {
    small: string;
    full: string;
}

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
                <h1>
                    <span className="name">Exile to Exile</span>{' '}
                    <span className="tagline">
                        Free Path of Exile 2 tools, made by a player.
                    </span>
                </h1>
                <NewsLine />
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
                    rest={{ small: treeSmall, full: tree }}
                    lit={{ small: treeLitSmall, full: treeLit }}
                >
                    <TreeGraph />
                </Tool>
                <Tool
                    kind="swords"
                    href={planner.create.url()}
                    name="Build planner"
                    note="Gear, gems and your loot filter"
                    rest={{ small: swordsSmall, full: swords }}
                    lit={{ small: swordsLitSmall, full: swordsLit }}
                />
                <Tool
                    kind="bell"
                    href="/patch-webhook"
                    name="Patch alerts"
                    note="RSS feed and webhook"
                    rest={{ small: bellSmall, full: bell }}
                    lit={{ small: bellLitSmall, full: bellLit }}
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
    rest: IconArt;
    lit: IconArt;
    children?: ReactNode;
}) {
    return (
        <Link className={`tool ${kind}`} href={href}>
            <div className="icon">
                <IconImage className="rest" art={rest} />
                <IconImage className="lit" art={lit} />
                {children}
            </div>
            <strong>{name}</strong>
            <span>{note}</span>
        </Link>
    );
}

/** `sizes` follows the width of `.icon` in landing.css. */
function IconImage({ className, art }: { className: string; art: IconArt }) {
    return (
        <img
            className={className}
            src={art.full}
            srcSet={`${art.small} 360w, ${art.full} 620w`}
            sizes="(max-width: 820px) 29vw, clamp(130px, min(17vw, 31vh), 310px)"
            width={620}
            height={620}
            alt=""
        />
    );
}
