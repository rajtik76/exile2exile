import { Head } from '@inertiajs/react';
import { CONTACT_EMAIL } from '@/components/brand';
import { gameVersionLabel } from '@/components/build/GameVersion';
import { buttonClass } from '@/components/ui/button';
import { FormPage, FormText } from '@/components/ui/FormSheet';
import { tree } from '@/routes';
import planner from '@/routes/planner';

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
    const isTree = kind === 'tree';
    const noun = isTree ? 'tree' : 'build guide';
    const version = gameVersionLabel({ era: gameEra, name: eraName });

    return (
        <>
            <Head title={meta?.title ?? title} />
            <FormPage
                title={title}
                className={className}
                footer={
                    <a
                        href={isTree ? tree.url() : planner.create.url()}
                        className={buttonClass({
                            variant: 'outline',
                            size: 'tall',
                        })}
                    >
                        Open the {isTree ? 'tree' : 'build'} planner
                    </a>
                }
            >
                {version === null ? (
                    <>
                        <FormText>
                            <span className="text-blood-lit">
                                Something is wrong on my side: this {noun}{' '}
                                cannot be matched to a version of Path of Exile
                                2 (it was saved on game patch {gamePatch}), so
                                it cannot be shown.
                            </span>
                        </FormText>
                        <FormText>
                            Please get in touch at{' '}
                            <a
                                href={`mailto:${CONTACT_EMAIL}`}
                                className="link"
                            >
                                {CONTACT_EMAIL}
                            </a>{' '}
                            and include this page's link, so it can be put
                            right.
                        </FormText>
                    </>
                ) : (
                    <FormText>
                        Made on {version}. The game has moved on since, so it
                        can no longer be drawn over the current passive tree. It
                        is kept safe and read-only.
                    </FormText>
                )}
            </FormPage>
        </>
    );
}
