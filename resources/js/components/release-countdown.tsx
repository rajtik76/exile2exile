import { useId, useSyncExternalStore } from 'react';
import type { CSSProperties } from 'react';
import ExternalIcon from '@/components/external-icon';

/** 11:00 PST, matching the Early Access launch hour. GGG has only confirmed the date. */
export const LAUNCH_AT = Date.parse('2026-12-11T19:00:00Z');

/** Gamescom ONL reveal of the 1.0 date. */
export const ANNOUNCED_AT = Date.parse('2026-08-25T18:00:00Z');

const SECOND = 1000;
const MINUTE = 60 * SECOND;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

export type Remaining = {
    days: number;
    hours: number;
    minutes: number;
    seconds: number;
};

export function splitRemaining(milliseconds: number): Remaining {
    const clamped = Math.max(0, milliseconds);

    return {
        days: Math.floor(clamped / DAY),
        hours: Math.floor((clamped % DAY) / HOUR),
        minutes: Math.floor((clamped % HOUR) / MINUTE),
        seconds: Math.floor((clamped % MINUTE) / SECOND),
    };
}

export type LaunchMoment = {
    weekday: string;
    month: string;
    day: number;
    year: number;
    time: string;
};

/**
 * The launch as a wall clock reads it in a time zone, the visitor's own when
 * none is given: in Asia and Oceania it already falls on December 12.
 */
export function launchMoment(
    timeZone?: string,
    hour12?: boolean,
): LaunchMoment {
    const at = new Date(LAUNCH_AT);
    const read = (options: Intl.DateTimeFormatOptions) =>
        new Intl.DateTimeFormat('en-US', { timeZone, ...options }).format(at);

    return {
        weekday: read({ weekday: 'long' }),
        month: read({ month: 'long' }),
        day: Number(read({ day: 'numeric' })),
        year: Number(read({ year: 'numeric' })),
        time: read({
            hour: 'numeric',
            minute: '2-digit',
            timeZoneName: 'short',
            hour12,
        }),
    };
}

/** Whether the visitor's own locale writes the clock in 12 hours. */
function prefersTwelveHours(): boolean | undefined {
    return new Intl.DateTimeFormat(undefined, {
        hour: 'numeric',
    }).resolvedOptions().hour12;
}

export type LaunchPhase = 'days' | 'hours' | 'minutes';

/** The unit the launch is now counted in, for the "Final days" call-out. */
export function launchPhase(milliseconds: number): LaunchPhase {
    if (milliseconds >= DAY) {
        return 'days';
    }

    return milliseconds >= HOUR ? 'hours' : 'minutes';
}

export function journeyProgress(now: number): number {
    const span = LAUNCH_AT - ANNOUNCED_AT;

    return Math.min(1, Math.max(0, (now - ANNOUNCED_AT) / span));
}

function subscribeToClock(onTick: () => void): () => void {
    const id = window.setInterval(onTick, SECOND / 4);

    return () => window.clearInterval(id);
}

function currentSecond(): number {
    return Math.floor(Date.now() / SECOND) * SECOND;
}

/** Null on the server and during hydration, so both renders agree. */
export function useNow(): number | null {
    return useSyncExternalStore(subscribeToClock, currentSecond, () => null);
}

const UNITS: { key: keyof Remaining; label: string }[] = [
    { key: 'days', label: 'Days' },
    { key: 'hours', label: 'Hours' },
    { key: 'minutes', label: 'Minutes' },
    { key: 'seconds', label: 'Seconds' },
];

/**
 * The launch countdown at the top of the landing: the date, four recessed stone
 * tablets and the journey from the reveal to the launch, with a "Final days"
 * call-out that narrows to hours and minutes. Digits drop in as they change.
 * The date and the expected hour read in the visitor's time zone; the server
 * and the first client render show the Pacific date so both agree.
 * Styled by landing.css. Once the clock runs out it gives way to an "Out now"
 * headline and a link to play.
 */
export default function ReleaseCountdown() {
    const now = useNow();
    const launched = now !== null && now >= LAUNCH_AT;
    const remaining = now === null ? null : splitRemaining(LAUNCH_AT - now);
    const moment =
        now === null
            ? launchMoment('America/Los_Angeles')
            : launchMoment(undefined, prefersTwelveHours());

    return (
        <section
            id="launch"
            className="launch"
            aria-label="Path of Exile 2 launch countdown"
        >
            <div className="launch-top">
                <div>
                    <p className="launch-label">
                        {launched && (
                            <span className="launch-phase">Out now</span>
                        )}
                        {now !== null && !launched && (
                            <span className="launch-phase">
                                Final {launchPhase(LAUNCH_AT - now)}
                            </span>
                        )}
                        Path of Exile 2, version 1.0, free to play
                    </p>
                    {launched ? (
                        <h2>Path of Exile 2 1.0 is out</h2>
                    ) : (
                        <h2>
                            <time dateTime={new Date(LAUNCH_AT).toISOString()}>
                                {moment.month}{' '}
                                {moment.day === 11 ? <Fangs /> : moment.day},{' '}
                                {moment.year}
                            </time>
                        </h2>
                    )}
                    {launched && (
                        <p className="launch-local">
                            Released {moment.month} {moment.day}, {moment.year}
                        </p>
                    )}
                    {now !== null && !launched && (
                        <p className="launch-local">
                            Expected {moment.weekday} at {moment.time}, your
                            time
                        </p>
                    )}
                </div>

                {launched ? (
                    <div className="opened">
                        <p>
                            Wraeclast is open, out of Early Access and free to
                            play. Good luck out there, exile.
                        </p>
                        <a
                            className="cta cta-small"
                            href="https://pathofexile2.com"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Play free
                            <ExternalIcon />
                        </a>
                    </div>
                ) : (
                    <div
                        className="clock"
                        role="timer"
                        aria-live="off"
                        aria-label={
                            remaining
                                ? `${remaining.days} days, ${remaining.hours} hours, ${remaining.minutes} minutes until launch`
                                : 'Time until launch'
                        }
                    >
                        {UNITS.map((unit, index) => (
                            <Unit
                                key={unit.key}
                                label={unit.label}
                                value={remaining?.[unit.key]}
                                days={index === 0}
                            />
                        ))}
                    </div>
                )}
            </div>

            {!launched && (
                <Journey progress={now === null ? 0 : journeyProgress(now)} />
            )}
        </section>
    );
}

function Unit({
    label,
    value,
    days,
}: {
    label: string;
    value?: number;
    days: boolean;
}) {
    return (
        <>
            {/* the hours, minutes and seconds sit apart from the days */}
            {label === 'Hours' && <i className="sep" aria-hidden />}
            <div className={days ? 'unit days' : 'unit'}>
                <Tablet value={value} />
                <b>{label}</b>
            </div>
        </>
    );
}

/** A recessed stone tablet holding two digits, dashes until the clock runs; 11 shows as the fangs. */
function Tablet({ value }: { value?: number }) {
    const digits =
        value === undefined
            ? ['-', '-']
            : String(value).padStart(2, '0').split('');

    return (
        <span className="tablet">
            <span>
                {value === 11 ? (
                    <span className="tablet-fangs">
                        <Fangs />
                    </span>
                ) : (
                    // keyed by value too, so a changed digit remounts and drops in
                    digits.map((digit, position) => (
                        <i key={`${position}-${digit}`}>{digit}</i>
                    ))
                )}
            </span>
        </span>
    );
}

function Journey({ progress }: { progress: number }) {
    return (
        <div className="journey" aria-hidden>
            <div className="journey-track">
                <div
                    className="journey-fill"
                    style={
                        {
                            '--at': `${(progress * 100).toFixed(2)}%`,
                        } as CSSProperties
                    }
                />
            </div>
            <div className="journey-ends">
                <span>Revealed August 25</span>
                <span>Launch</span>
            </div>
        </div>
    );
}

const FANG_PATH =
    'M0 0 L100 0 Q72 16 70 96 L70 262 L50 330 L30 262 L30 96 Q28 16 0 0 Z';

const FANG_FACET_PATH = 'M0 0 L50 0 L50 330 L30 262 L30 96 Q28 16 0 0 Z';

const FANG_OFFSETS = [0, 124];

/** The "11" drawn as two blades, echoing the numeral in the game's logo, in ember orange. */
function Fangs() {
    const gradient = `${useId()}-fang`;

    return (
        <>
            <span className="sr-only">11</span>
            <svg aria-hidden className="fangs" viewBox="0 0 224 330">
                <defs>
                    <linearGradient id={gradient} x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0.05" stopColor="#ffba86" />
                        <stop offset="0.5" stopColor="#ff6a00" />
                        <stop offset="1" stopColor="#8f3606" />
                    </linearGradient>
                </defs>
                {FANG_OFFSETS.map((x) => (
                    <g key={x} transform={`translate(${x})`}>
                        <path d={FANG_PATH} fill={`url(#${gradient})`} />
                        <path d={FANG_FACET_PATH} fill="#000" opacity="0.2" />
                        <path
                            d="M50 24 L50 300"
                            stroke="#ffe8cf"
                            strokeOpacity="0.45"
                            strokeWidth="2.5"
                        />
                    </g>
                ))}
            </svg>
        </>
    );
}
