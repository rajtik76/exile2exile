import { Link } from '@inertiajs/react';
import { Fragment } from 'react';
import { DISPLAY } from '@/components/brand';
import { LegalPage, longDate } from '@/components/legal-page';
import NewsMedia from '@/components/news/NewsMedia';
import { buttonClass } from '@/components/ui/button';
import { NEWS } from '@/lib/news';
import type { NewsEntry } from '@/lib/news';

/** The features worth telling players about, newest first (`lib/news.ts`). */
export default function News() {
    return (
        <LegalPage
            backdrop
            wide
            eyebrow="Exile to Exile"
            title="What's new"
            intro="The bigger things I add to the site, newest first."
        >
            {NEWS.map((entry, index) => (
                <Fragment key={entry.id}>
                    {index > 0 && (
                        <div aria-hidden className="my-6 h-px rule-pewter" />
                    )}
                    <Entry entry={entry} isNewest={index === 0} />
                </Fragment>
            ))}
        </LegalPage>
    );
}

function Entry({ entry, isNewest }: { entry: NewsEntry; isNewest: boolean }) {
    const [main, ...others] = entry.links;

    return (
        <article
            id={entry.id}
            aria-labelledby={`${entry.id}-title`}
            className="scroll-mt-8"
        >
            <p className="flex gap-4 font-label text-[16px] tracking-[0.06em] text-pewter-300">
                <time dateTime={entry.date}>{longDate(entry.date)}</time>
                {isNewest && <span className="text-ember-400">New</span>}
            </p>
            <h2
                id={`${entry.id}-title`}
                className="mt-1 text-[26px] leading-[1.2] text-paper sm:text-[30px]"
                style={DISPLAY}
            >
                {entry.title}
            </h2>
            <NewsMedia {...entry.media} />
            <p className="mt-4 max-w-[46em] font-body text-[18px] leading-[1.6] text-bone">
                {entry.text}
            </p>
            <div className="mt-5 flex flex-wrap items-center gap-x-6 gap-y-3">
                {main && (
                    <Link
                        href={main.href}
                        className={buttonClass({
                            variant: isNewest ? 'primary' : 'ghost',
                            className: isNewest ? '' : 'text-ember-300',
                        })}
                    >
                        {main.label}
                        {!isNewest && <span aria-hidden>→</span>}
                    </Link>
                )}
                {others.map((link) => (
                    <Link
                        key={link.href}
                        href={link.href}
                        className={buttonClass()}
                    >
                        {link.label}
                    </Link>
                ))}
            </div>
        </article>
    );
}
