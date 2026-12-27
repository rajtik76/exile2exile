import { Head } from '@inertiajs/react';
import { CONTACT_EMAIL } from '@/components/brand';
import { MEDALLION } from '@/components/passive-tree/chrome';
import StandaloneCard from '@/components/StandaloneCard';

/**
 * The stand-in viewer for a saved tree or plan that is not of the live game era. Its
 * nodes, items and gems belong to another era's data, so it is not drawn over the
 * live tree: only what the saved row itself holds is shown, until older eras can be
 * rendered from their own frozen data.
 *
 * With no era at all (its patch fell out of the server's era map) it is an error on
 * our side, not an old build, so the page says so and asks the visitor to get in
 * touch.
 */
export default function ArchivedBuild({
    kind,
    title,
    className,
    gameEra,
    eraName,
    gamePatch,
    meta,
}: {
    kind: 'tree' | 'plan';
    title: string;
    className: string | null;
    gameEra: string | null;
    eraName: string | null;
    gamePatch: string;
    meta?: { title: string };
}) {
    const noun = kind === 'tree' ? 'tree' : 'build guide';
    const version =
        gameEra === null
            ? null
            : `Path of Exile 2 version ${gameEra}${eraName ? ` (${eraName})` : ''}`;

    return (
        <>
            <Head title={meta?.title ?? title} />
            <StandaloneCard
                emblem={
                    <span
                        className={`${MEDALLION} size-16 text-3xl text-paper`}
                    >
                        {(className ?? '?').charAt(0).toUpperCase()}
                    </span>
                }
                eyebrow={
                    <>
                        {kind === 'tree' ? 'Passive tree' : 'Build guide'}
                        {gameEra !== null && ` · PoE2 ${gameEra}`}
                        {eraName && ` · ${eraName}`}
                    </>
                }
                title={title}
            >
                {version === null ? (
                    <div className="notice notice-bad mt-5 px-4 py-3 text-lg">
                        <p className="text-blood-lit">
                            Something is wrong on my side: this {noun} cannot be
                            matched to a version of Path of Exile 2 (it was
                            saved on game patch {gamePatch}), so it cannot be
                            shown.
                        </p>
                        <p className="mt-3">
                            Please get in touch at{' '}
                            <a
                                href={`mailto:${CONTACT_EMAIL}`}
                                className="link"
                            >
                                {CONTACT_EMAIL}
                            </a>{' '}
                            and include this page's link, so it can be put
                            right.
                        </p>
                    </div>
                ) : (
                    <div className="mt-4 text-lg">
                        <p className="text-bone">
                            This {noun}
                            {className ? ` for the ${className}` : ''} was made
                            on {version}. The game has moved on since, so it can
                            no longer be drawn over the current passive tree.
                        </p>
                        <p className="mt-3 text-mist">
                            It is kept safe and read-only. Viewing builds from
                            older versions is on its way.
                        </p>
                    </div>
                )}
            </StandaloneCard>
        </>
    );
}
