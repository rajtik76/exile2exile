import { useDataVersion } from '@/lib/usePatchStatus';
import league from '../../../images/landing/league.webp';

/** The league running on the live realm; also the one the loot filter prices follow. */
const CURRENT_LEAGUE = 'Conquerors of Wraeclast';

/**
 * The strip under the masthead: the current league, and the patch this site's own
 * game data is built from (not the one GGG's servers are on).
 */
export default function LeagueStrip() {
    const dataVersion = useDataVersion();

    return (
        <section className="strip band" aria-label="Current league">
            <img src={league} alt="" width={720} height={309} />
            <div>
                <small>Current league</small>
                <strong>{CURRENT_LEAGUE}</strong>
            </div>
            {dataVersion && (
                <div className="patch">
                    <small>This site runs on</small>
                    <strong>Patch {dataVersion}</strong>
                </div>
            )}
        </section>
    );
}
