import { usePage } from '@inertiajs/react';

export interface GameVersion {
    era: string | null;
    name: string | null;
}

export function useLiveGameVersion(): GameVersion {
    const { props } = usePage();

    return {
        era: typeof props.gameEra === 'string' ? props.gameEra : null,
        name: typeof props.gameEraName === 'string' ? props.gameEraName : null,
    };
}

export function gameVersionLabel({ era, name }: GameVersion): string | null {
    if (era === null) {
        return null;
    }

    return name ? `PoE2 ${era} · ${name}` : `PoE2 ${era}`;
}

/** The game version a tree is made for; the live one unless `version` is given. */
export function GameVersionBadge({
    version,
    className = '',
}: {
    version?: GameVersion;
    className?: string;
}) {
    const live = useLiveGameVersion();
    const label = gameVersionLabel(version ?? live);

    if (label === null) {
        return null;
    }

    return (
        <span
            className={`font-label text-[15px] tracking-[0.06em] whitespace-nowrap text-pewter-300 ${className}`}
        >
            {label}
        </span>
    );
}

/** The game version in the corner of a tree that fills the page. */
export function TreeVersion({ version }: { version?: GameVersion }) {
    return (
        <span className="pointer-events-none absolute bottom-3.5 left-4 z-10 flex lg:left-12">
            <GameVersionBadge version={version} />
        </span>
    );
}
