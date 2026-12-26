import { useHydrated } from '@/hooks/use-hydrated';
import {
    useDataProgress,
    useDataVersion,
    usePatchStatus,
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

/*
 * Elements holding a relative time carry `suppressHydrationWarning`: a minute may pass
 * between the server's render and the browser's, and the next tick corrects the text.
 */

/** The pulsing dot: the watcher is alive and polling. */
function LivePing() {
    return (
        <span className="relative flex size-2 shrink-0">
            <span className="absolute inline-flex size-full animate-ping rounded-full bg-verdigris opacity-70 motion-reduce:animate-none" />
            <span className="relative inline-flex size-2 rounded-full bg-verdigris shadow-[0_0_8px_var(--color-verdigris)]" />
        </span>
    );
}

/** Whether the site's data is on the latest patch; nothing while unknown. */
function DataFreshness({ status }: { status: PatchStatus }) {
    if (!status.dataVersion) {
        return null;
    }

    const tag =
        'inline-flex h-5 items-center rounded-[2px] border px-2 font-ui text-xs font-semibold';

    return status.isDataCurrent ? (
        <span className={`${tag} border-verdigris/50 text-verdigris`}>
            current
        </span>
    ) : (
        <span
            className={`${tag} border-ember-700 bg-ember-500/10 text-ember-300`}
        >
            behind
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

/** One recessed tablet: a small-caps label over a version and a short note. */
function VersionTablet({
    label,
    version,
    versionTitle,
    note,
    noteTitle,
    behind = false,
}: {
    label: string;
    version: string;
    versionTitle?: string;
    note: string;
    noteTitle?: string;
    behind?: boolean;
}) {
    return (
        <div
            className={`flex w-32 shrink-0 flex-col gap-0.5 border bg-void px-3 py-2.5 shadow-[inset_0_2px_8px_rgba(0,0,0,0.8)] ${behind ? 'border-ember-700' : 'border-pewter-900'}`}
        >
            <span className="font-label text-[15px] tracking-[0.06em] text-pewter-300">
                {label}
            </span>
            <span
                className={`font-display text-xl leading-[1.2] tabular-nums ${behind ? 'text-ember-300' : 'text-paper'}`}
                title={versionTitle}
            >
                {version}
            </span>
            <span
                className="font-ui text-[13px] text-mist tabular-nums"
                title={noteTitle}
                suppressHydrationWarning
            >
                {note}
            </span>
        </div>
    );
}

const LINK_LINE: Record<Sync, string> = {
    unknown: 'border-line-strong',
    current: 'border-verdigris',
    behind: 'border-dashed border-ember-700',
};

const LINK_MARK: Record<Sync, string> = {
    unknown: 'size-[7px] bg-pewter-500',
    current: 'size-[9px] bg-verdigris shadow-[0_0_8px_var(--color-verdigris)]',
    behind: 'size-[7px] border border-ember-400 bg-stone-900',
};

/** The joint between the two tablets: whole when in step, broken when not. */
function VersionLink({ sync }: { sync: Sync }) {
    return (
        <div
            className="relative flex w-12 shrink-0 items-center justify-center"
            aria-hidden="true"
        >
            <span
                className={`absolute inset-x-0 top-1/2 border-t ${LINK_LINE[sync]}`}
            />
            <span className={`relative rotate-45 ${LINK_MARK[sync]}`} />
        </div>
    );
}

const PROGRESS_TONE: Record<DataProgress['phase'], string> = {
    queued: 'text-pewter-300',
    extracting: 'text-paper',
    checking: 'text-paper',
    updated: 'text-verdigris',
    failed: 'text-ember-300',
};

/** What happens to the site's game data right now, its mark pulsing while work is under way. */
function DataProgressLine({ progress }: { progress: DataProgress }) {
    const { phase, label, note } = progress;
    const isWorking = phase === 'extracting' || phase === 'checking';

    return (
        <div
            role="status"
            className={`flex items-center gap-2 border-t border-line px-4 py-2 font-ui text-[13px] font-medium tabular-nums ${PROGRESS_TONE[phase]}`}
        >
            <span
                aria-hidden="true"
                className={`size-[7px] shrink-0 rotate-45 bg-current ${isWorking ? 'animate-pulse motion-reduce:animate-none' : ''}`}
            />
            <span>{label}</span>
            {note && (
                <span className="text-mist" suppressHydrationWarning>
                    · {note}
                </span>
            )}
        </div>
    );
}

/**
 * The compact read-out in the footer: the latest PoE2 patch and the patch the
 * site's own data is built from, as two tablets joined by a link that shows
 * whether they match. Release age and last-checked time stay fresh through
 * the hook's poll; the data version is request-only. While the site's data is being
 * refreshed, and for a while after, a line says how far that is.
 *
 * Before the first patch poll the game tablet holds a dash and the link stays
 * neutral - there is no latest patch to compare the data with yet.
 */
export function PatchStatusWidget() {
    const status = usePatchStatus();
    const dataVersion = useDataVersion();
    const sync = syncOf(status);
    const progress = useDataProgress();
    const localTime = useLocalTime();

    return (
        <div className="panel w-fit">
            <div className="flex items-center p-4">
                <VersionTablet
                    label="Wraeclast"
                    version={status?.version ?? '-'}
                    note={
                        status
                            ? `released ${status.releasedAgo}`
                            : 'not checked yet'
                    }
                    noteTitle={
                        status ? localTime(status.releasedAt) : undefined
                    }
                />
                <VersionLink sync={sync} />
                <VersionTablet
                    label="This site"
                    version={dataVersion ?? '-'}
                    versionTitle={DATA_TITLE}
                    note="game data"
                    behind={sync === 'behind'}
                />
            </div>

            {progress && <DataProgressLine progress={progress} />}

            <div className="flex items-center gap-1.5 border-t border-line px-4 py-2 font-ui text-[13px] font-medium text-mist tabular-nums">
                {sync === 'current' && (
                    <>
                        <span className="text-verdigris">In step</span>·
                    </>
                )}
                {sync === 'behind' && (
                    <>
                        <span className="text-ember-300">Behind the game</span>·
                    </>
                )}
                {status ? (
                    <span
                        title={localTime(status.checkedAt)}
                        suppressHydrationWarning
                    >
                        checked {status.checkedAgo}
                    </span>
                ) : (
                    <span>Waiting for the patch server</span>
                )}
            </div>
        </div>
    );
}

/** One cell of the status strip: a small-caps label over a value. */
function StatusCell({
    label,
    value,
    title,
    badge,
}: {
    label: React.ReactNode;
    value: string;
    title?: string;
    badge?: React.ReactNode;
}) {
    return (
        <div className="bg-stone-900 p-4">
            <div className="flex items-center gap-2 font-label text-[15px] tracking-[0.06em] text-pewter-300">
                {label}
            </div>
            <div
                className="mt-1 flex items-center gap-2 font-ui text-[15px] text-paper tabular-nums"
                title={title}
            >
                <span suppressHydrationWarning>{value}</span>
                {badge}
            </div>
        </div>
    );
}

/**
 * The same read-out as a four-cell strip, for the patch-webhook page. Latest
 * version and the two relative times poll every 60s; the data version is
 * request-only.
 */
export function PatchStatusPanel() {
    const status = usePatchStatus();
    const localTime = useLocalTime();

    if (!status) {
        return null;
    }

    return (
        <div className="panel grid grid-cols-2 gap-px bg-line sm:grid-cols-4">
            <StatusCell
                label={
                    <>
                        <LivePing />
                        Latest
                    </>
                }
                value={`PoE2 ${status.version}`}
            />
            <StatusCell
                label="Released"
                value={status.releasedAgo}
                title={localTime(status.releasedAt)}
            />
            <StatusCell
                label="Checked"
                value={status.checkedAgo}
                title={localTime(status.checkedAt)}
            />
            <StatusCell
                label="App data"
                value={status.dataVersion ?? '-'}
                title={DATA_TITLE}
                badge={<DataFreshness status={status} />}
            />
        </div>
    );
}
