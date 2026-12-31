import { Link } from '@inertiajs/react';
import NewsLine from '@/components/news/NewsLine';
import { buttonClass } from '@/components/ui/button';
import { tree } from '@/routes';
import planner from '@/routes/planner';
import heroSmall from '../../../images/landing/hero-small.webp';
import hero from '../../../images/landing/hero.webp';

/** The first screen: what the site is, over a tree and a character's gear cut by one diagonal. */
export default function Hero() {
    return (
        <section className="hero band">
            <div className="words">
                <h1>
                    <span className="kicker">Path of Exile 2</span> Build
                    <br /> Planner
                </h1>
                <p>
                    Gear, gems and passives in one shared link. Free, and made
                    by a player.
                </p>
                <div className="links">
                    <Link
                        className={buttonClass({
                            variant: 'primary',
                            size: 'hero',
                        })}
                        href={planner.create.url()}
                    >
                        Plan a build
                    </Link>
                    <Link className="text-link" href={tree.url()}>
                        Open the tree planner
                    </Link>
                </div>
                <div className="news-slot">
                    <NewsLine />
                </div>
            </div>
            <picture>
                <source media="(max-width: 820px)" srcSet={heroSmall} />
                <img
                    className="hero-art"
                    src={hero}
                    alt=""
                    width={2880}
                    height={1480}
                    fetchPriority="high"
                />
            </picture>
        </section>
    );
}
