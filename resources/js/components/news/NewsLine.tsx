import { Link } from '@inertiajs/react';
import { X } from 'lucide-react';
import { ICON_STROKE } from '@/components/passive-tree/chrome';
import { closeNewsNotice, useNewsNotice } from '@/lib/newsNotice';
import { news } from '@/routes';

/**
 * The notice of the newest feature on the landing page, a single line under the site's name.
 * Phones get the card instead (landing.css hides the line).
 */
export default function NewsLine() {
    const entry = useNewsNotice();

    if (!entry?.notice) {
        return null;
    }

    return (
        <aside className="news-line" aria-label="What's new">
            <Link href={news.url() + `#${entry.id}`}>
                <img src={entry.notice.icon} alt="" width={36} height={36} />
                <small>New</small>
                {entry.title} <span aria-hidden>→</span>
            </Link>
            <button
                type="button"
                onClick={closeNewsNotice}
                aria-label="Close this notice"
            >
                <X size={16} strokeWidth={ICON_STROKE} aria-hidden />
            </button>
        </aside>
    );
}
