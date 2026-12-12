import ExternalIcon from '@/components/external-icon';
import banner from '../../images/landing/league-banner.webp';

/** The league running on the live realm; also the one the loot filter prices follow. */
export const CURRENT_LEAGUE = 'Conquerors of Wraeclast';

/**
 * The announcement at the top of the landing, as tall as the launch countdown it
 * replaced: a full-width painted strip (made for this site, not GGG's league art) with
 * the current league and a link to play on its dark right side. Styled by landing.css.
 */
export default function LeagueBanner() {
    return (
        <section
            id="league"
            className="launch league"
            aria-labelledby="league-title"
        >
            <img
                className="league-art"
                src={banner}
                alt=""
                width={2880}
                height={288}
            />
            <div className="launch-top">
                <div>
                    <p className="launch-label">
                        <span className="launch-phase">Current league</span>
                        <span className="league-since">
                            Path of Exile 2, since December 11, 2026
                        </span>
                    </p>
                    <h2 id="league-title">{CURRENT_LEAGUE}</h2>
                    <p className="launch-local">
                        The first league of the full release. Loot filter prices
                        here follow it.
                    </p>
                </div>
                <a
                    className="cta cta-small league-play"
                    href="https://pathofexile2.com"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Play free
                    <ExternalIcon />
                </a>
            </div>
        </section>
    );
}
