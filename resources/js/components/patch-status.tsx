import { useHydrated } from '@/hooks/use-hydrated';
import {
    useDataProgress,
    useDataVersion,
    usePatchStatus,
    useSiteRelease,
} from '@/lib/usePatchStatus';
import type { DataProgress, PatchStatus } from '@/lib/usePatchStatus';

/*
 * The live patch read-outs: what the watcher last saw on GGG's patch server and
 * the patch this site's own game data is built from. Both read the same
 * {@link usePatchStatus} hook, so the footer and the patch-webhook page always
 * agree.
 */

/**
 * Writes a time out in the visitor's own locale and time zone. Undefined until hydrated:
 * the server knows neither, and React would keep the server's text in the attribute.
 */
function useLocalTime(): (iso: string) => string | undefined {
    const hydrated = useHydrated();

    return (iso) => (hydrated ? new Date(iso).toLocaleString() : undefined);
}

/** The pulsing dot: the watcher is alive and polling. */
function LivePing() {
    return (
        <span className="relative flex size-2 shrink-0">
            <span className="absolute inline-flex size-full animate-ping rounded-full bg-verdigris opacity-70 motion-reduce:animate-none" />
            <span className="relative inline-flex size-2 rounded-full bg-verdigris shadow-[0_0_8px_var(--color-verdigris)]" />
        </span>
    );
}

const DATA_TITLE = "The patch the app's bundled game data is built from";

/** How the site's data stands against the game: unknown until both are known. */
type Sync = 'unknown' | 'current' | 'behind';

function syncOf(status: PatchStatus | null): Sync {
    if (!status?.dataVersion) {
        return 'unknown';
    }

    return status.isDataCurrent ? 'current' : 'behind';
}

/** One reading: a small-caps label over its value and, where it has one, a short note. */
function Reading({
    label,
    value,
    title,
    note,
    noteTitle,
    behind = false,
}: {
    label: React.ReactNode;
    value: string;
    title?: string;
    note?: string;
    noteTitle?: string;
    behind?: boolean;
}) {
    return (
        <div className="flex min-w-0 flex-col">
            <span className="flex items-center gap-2 font-display text-[15px] leading-snug text-mist">
                {label}
            </span>
            <span
                className={`font-display text-[26px] leading-[1.25] tabular-nums ${behind ? 'text-ember-300' : 'text-[#fbe6cb]'}`}
                title={title}
            >
                {value}
            </span>
            {note && (
                <span
                    className="font-display text-[15px] leading-snug text-mist tabular-nums"
                    title={noteTitle}
                >
                    {note}
                </span>
            )}
        </div>
    );
}

/** The mark that opens a line of state, in that line's colour. */
function StateMark({ pulsing = false }: { pulsing?: boolean }) {
    return (
        <span
            aria-hidden="true"
            className={`size-[7px] shrink-0 rotate-45 bg-current ${pulsing ? 'animate-pulse motion-reduce:animate-none' : ''}`}
        />
    );
}

const SYNC_TONE: Record<Sync, string> = {
    unknown: 'text-pewter-500',
    current: 'text-verdigris',
    behind: 'text-ember-300',
};

const SYNC_LABEL: Record<Sync, string | null> = {
    unknown: null,
    current: 'In step',
    behind: 'Behind the game',
};

const PROGRESS_TONE: Record<DataProgress['phase'], string> = {
    queued: 'text-pewter-300',
    extracting: 'text-paper',
    checking: 'text-paper',
    deploying: 'text-paper',
    updated: 'text-verdigris',
    failed: 'text-ember-300',
};

/** What happens to the site's game data right now, its mark pulsing while work is under way. */
function DataProgressLine({ progress }: { progress: DataProgress }) {
    const { phase, label, note } = progress;
    const isWorking =
        phase === 'extracting' || phase === 'checking' || phase === 'deploying';

    return (
        <div
            role="status"
            className={`flex items-center gap-2 font-display text-base tabular-nums ${PROGRESS_TONE[phase]}`}
        >
            <StateMark pulsing={isWorking} />
            <span>{label}</span>
            {note && <span className="text-mist">· {note}</span>}
        </div>
    );
}

/**
 * The compact read-out in the footer: the latest PoE2 patch beside the patch the
 * site's own data is built from, over a line that says whether they match. Release
 * age and last-checked time stay fresh through the hook's poll; the data version is
 * request-only. While the site's data is being refreshed, and for a while after,
 * another line says how far that is. The last line is the release the site runs.
 *
 * Before the first patch poll the game's version is a dash and the state stays
 * neutral - there is no latest patch to compare the data with yet.
 */
export function PatchStatusWidget() {
    const status = usePatchStatus();
    const dataVersion = useDataVersion();
    const sync = syncOf(status);
    const progress = useDataProgress();
    const release = useSiteRelease();
    const localTime = useLocalTime();

    return (
        <div className="w-fit max-w-full">
            <div className="flex gap-7">
                <div>
                    <Reading
                        label="Wraeclast"
                        value={status?.version ?? '-'}
                        note={
                            status
                                ? `released ${status.releasedAgo}`
                                : 'not checked yet'
                        }
                        noteTitle={
                            status ? localTime(status.releasedAt) : undefined
                        }
                    />
                </div>
                <span
                    aria-hidden
                    className="w-px bg-linear-to-b from-transparent via-pewter-700 to-transparent"
                />
                <div>
                    <Reading
                        label="This site"
                        value={dataVersion ?? '-'}
                        title={DATA_TITLE}
                        note="game data"
                        behind={sync === 'behind'}
                    />
                </div>
            </div>

            <div className="mt-3 flex flex-col gap-1">
                {progress && <DataProgressLine progress={progress} />}

                <div className="flex items-center gap-2 font-display text-base text-mist tabular-nums">
                    <span
                        className={`flex items-center gap-2 ${SYNC_TONE[sync]}`}
                    >
                        <StateMark />
                        {SYNC_LABEL[sync] && <span>{SYNC_LABEL[sync]}</span>}
                    </span>
                    {SYNC_LABEL[sync] && '·'}
                    {status ? (
                        <span title={localTime(status.checkedAt)}>
                            checked {status.checkedAgo}
                        </span>
                    ) : (
                        <span>Waiting for the patch server</span>
                    )}
                </div>

                {release && (
                    <div className="flex items-center gap-2 font-display text-base text-mist tabular-nums">
                        <span className="flex text-pewter-500">
                            <StateMark />
                        </span>
                        <span>
                            Site version{' '}
                            <a
                                href={release.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-paper transition-colors hover:text-ember-300"
                            >
                                {release.label}
                            </a>
                        </span>
                    </div>
                )}
            </div>
        </div>
    );
}

/**
 * The same readings in a row of four, for the patch alerts page. Latest version
 * and the two relative times poll every 60s; the data version is request-only.
 */
export function PatchStatusPanel() {
    const status = usePatchStatus();
    const localTime = useLocalTime();

    if (!status) {
        return null;
    }

    const sync = syncOf(status);

    return (
        <div className="grid grid-cols-2 gap-x-6 gap-y-5 border-y border-pewter-900 py-4 sm:grid-cols-4">
            <Reading
                label={
                    <>
                        <LivePing />
                        Latest
                    </>
                }
                value={status.version}
            />
            <Reading
                label="Released"
                value={status.releasedAgo}
                title={localTime(status.releasedAt)}
            />
            <Reading
                label="Checked"
                value={status.checkedAgo}
                title={localTime(status.checkedAt)}
            />
            <Reading
                label="App data"
                value={status.dataVersion ?? '-'}
                title={DATA_TITLE}
                note={SYNC_LABEL[sync] ?? undefined}
                behind={sync === 'behind'}
            />
        </div>
    );
}
