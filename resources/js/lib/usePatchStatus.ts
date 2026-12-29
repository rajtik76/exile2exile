import { usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useHydrated } from '@/hooks/use-hydrated';

/** Latest-version status shared from the server (see Poe2PatchStatus). */
export type PatchProp = {
    version: string;
    checkedAt: string;
    releasedAt: string;
} | null;

export interface PatchStatus {
    /**
     * Raw GGG patch string the patch server last reported (e.g. "4.5.4.4.3"),
     * shown verbatim rather than translated into a guessed in-game version -
     * GGG's raw build number doesn't map onto the player-facing one predictably.
     */
    version: string;
    /** ISO time the version released (first detected by the patch watcher). */
    releasedAt: string;
    /** ISO time we last polled the patch server. */
    checkedAt: string;
    /** "3d ago" - time since the version released. */
    releasedAgo: string;
    /** "1m ago" - time since the last patch-server poll. */
    checkedAgo: string;
    /** The version the app's committed data was built from, or null. */
    dataVersion: string | null;
    /** Whether the app's data is on the latest released version. */
    isDataCurrent: boolean;
}

/** The refresh of the site's game data, while one runs or has just ended (see GameDataProgress). */
export type DataProgressProp = {
    phase:
        | 'queued'
        | 'extracting'
        | 'checking'
        | 'deploying'
        | 'updated'
        | 'failed';
    since: string;
    /** When the extraction or the next try is due, where that is known. */
    nextAt: string | null;
} | null;

export interface DataProgress {
    phase: NonNullable<DataProgressProp>['phase'];
    label: string;
    /** "3m", "starts in 4m", "next try in 2h"; null where there is no more to say. */
    note: string | null;
}

/** Short, human "x ago" from an ISO timestamp. */
function ago(iso: string, now: number): string {
    const minutes = Math.max(
        0,
        Math.floor((now - new Date(iso).getTime()) / 60000),
    );

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return `${hours}h ago`;
    }

    const days = Math.floor(hours / 24);

    if (days < 7) {
        return `${days}d ago`;
    }

    return `${Math.floor(days / 7)}w ago`;
}

/** Whole minutes as "4m" or "2h". */
function duration(milliseconds: number): string {
    const minutes = Math.max(1, Math.round(milliseconds / 60000));

    return minutes < 60 ? `${minutes}m` : `${Math.round(minutes / 60)}h`;
}

/** The refresh of the game data in words. */
export function dataProgress(
    progress: DataProgressProp | undefined,
    now: number,
): DataProgress | null {
    if (!progress) {
        return null;
    }

    const { phase } = progress;
    const elapsed = now - new Date(progress.since).getTime();
    const left = progress.nextAt
        ? new Date(progress.nextAt).getTime() - now
        : null;

    switch (phase) {
        case 'queued':
            return {
                phase,
                label: 'New data queued',
                note:
                    left !== null && left > 0
                        ? `starts in ${duration(left)}`
                        : 'starting',
            };
        case 'extracting':
            return {
                phase,
                label: 'Extracting game data',
                note: duration(elapsed),
            };
        case 'checking':
            return {
                phase,
                label: 'Checking new data',
                note: duration(elapsed),
            };
        case 'deploying':
            return {
                phase,
                label: 'Putting new data live',
                note: duration(elapsed),
            };
        case 'updated':
            return {
                phase,
                label: 'Data updated',
                note: ago(progress.since, now),
            };
        case 'failed':
            return {
                phase,
                label: 'Data update failed',
                note:
                    left !== null && left > 0
                        ? `next try in ${duration(left)}`
                        : null,
            };
    }
}

/**
 * The patch the app's own game data is built from, or null when unknown.
 * Request-only: it rides the initial props and changes only when a data
 * refresh ships a new build.
 */
export function useDataVersion(): string | null {
    return (usePage().props.dataVersion as string | null | undefined) ?? null;
}

/** The release of the site, or the commit it runs until that has one (see SiteRelease). */
export type SiteReleaseProp = { label: string; url: string } | null;

/** The release the site runs, part of the poll {@link usePatchStatus} runs; null where not known. */
export function useSiteRelease(): SiteReleaseProp {
    return (usePage().props.siteRelease as SiteReleaseProp | undefined) ?? null;
}

/**
 * The refresh of the game data, in words that stay fresh; it is part of the poll
 * {@link usePatchStatus} runs, so a surface reads both.
 */
export function useDataProgress(): DataProgress | null {
    const now = useNow();

    return dataProgress(
        usePage().props.dataProgress as DataProgressProp | undefined,
        now,
    );
}

/**
 * The time, ticking often enough for a read-out in minutes. Until hydrated it is the
 * request's own time, so the browser first writes the same text as the server did.
 */
function useNow(): number {
    const hydrated = useHydrated();
    const renderedAt = usePage().props.renderedAt as string | undefined;
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const id = window.setInterval(() => setNow(Date.now()), 30_000);

        return () => window.clearInterval(id);
    }, []);

    return hydrated || !renderedAt ? now : new Date(renderedAt).getTime();
}

/**
 * Headless patch status: reads the shared props, polls the latest-version status
 * every 60s (partial reload of just `patch`, `dataProgress` and `siteRelease`), and ticks the relative-time
 * read-out between polls. Returns the computed data only - each surface (footer,
 * patch-webhook page) styles it itself. Null before the first patch poll.
 *
 * `dataVersion` is intentionally request-only: it rides the initial props and is
 * not part of the poll, so it changes only when a data refresh ships a new
 * build, not on the 60s tick.
 */
export function usePatchStatus(): PatchStatus | null {
    const props = usePage().props;
    const dataVersion = useDataVersion();
    const now = useNow();

    usePoll(60_000, { only: ['patch', 'dataProgress', 'siteRelease'] });

    const patch = props.patch as PatchProp;

    if (!patch) {
        return null;
    }

    return {
        version: patch.version,
        releasedAt: patch.releasedAt,
        checkedAt: patch.checkedAt,
        releasedAgo: ago(patch.releasedAt, now),
        checkedAgo: ago(patch.checkedAt, now),
        dataVersion,
        isDataCurrent: dataVersion !== null && dataVersion === patch.version,
    };
}
