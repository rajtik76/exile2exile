import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import { FOCUS_RING, ICON_STROKE } from '@/components/passive-tree/chrome';
import { closeNewsNotice, useNewsNotice } from '@/lib/newsNotice';
import { news } from '@/routes';

/**
 * The notice of the newest feature on the landing page of a phone, across its bottom.
 * Wider screens get the line under the title instead ({@link NewsLine}).
 */
export default function NewsCard() {
    const entry = useNewsNotice();

    if (!entry?.notice) {
        return null;
    }

    const { summary, icon } = entry.notice;

    return (
        <aside
            aria-label="What's new"
            className="news-card fixed right-3 bottom-3 left-3 z-[110] flex items-start gap-3 p-4 min-[821px]:hidden sm:right-6 sm:bottom-6 sm:left-auto sm:w-[400px] sm:gap-4"
        >
            <img
                src={icon}
                alt=""
                width={108}
                height={108}
                className="size-12 sm:size-15"
            />
            <div className="min-w-0 flex-1 font-display">
                <p className="font-label text-[15px] leading-tight tracking-[0.06em] text-ember-400">
                    New
                </p>
                <p className="pr-4 text-[21px] leading-tight text-paper">
                    {entry.title}
                </p>
                <p className="mt-1.5 text-base leading-snug text-bone">
                    {summary}
                </p>
                <Link
                    href={news.url() + `#${entry.id}`}
                    className={`${FOCUS_RING} mt-2.5 inline-block text-[17px] text-ember-300 transition-colors duration-[120ms] hover:text-paper`}
                >
                    See how it works <span aria-hidden>→</span>
                </Link>
            </div>
            <button
                type="button"
                onClick={closeNewsNotice}
                aria-label="Close this notice"
                className={`${FOCUS_RING} absolute top-1.5 right-1.5 grid size-9 place-items-center text-slate transition-colors duration-[120ms] hover:text-ember-300`}
            >
                <X size={18} strokeWidth={ICON_STROKE} aria-hidden />
            </button>
        </aside>
    );
}
