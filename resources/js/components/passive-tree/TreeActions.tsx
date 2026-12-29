import { router } from '@inertiajs/react';
import { useState } from 'react';
import DeleteForm, { useDeleteForm } from '@/components/DeleteForm';
import ImportForm from '@/components/ImportForm';
import { MoreActions } from '@/components/planner/ui/Menu';
import SavedLinks, { LinksForm } from '@/components/SavedLinks';
import Button from '@/components/ui/button';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';
import type { PlannerState } from '@/lib/usePlannerState';
import { tree } from '@/routes';
import shared from '@/routes/shared';

/** What a tree not saved yet offers: a build to import and its first save. */
export function NewTreeActions({ planner }: { planner: PlannerState }) {
    const [isImporting, setIsImporting] = useState(false);

    return (
        <>
            <Button
                variant="primary"
                size="tall"
                onClick={planner.save}
                disabled={!planner.canSave || planner.saving}
                title="Save this tree and get its public link and edit token"
                className="flex-[1.4] @4xl:order-last @4xl:flex-none @4xl:px-3.5 @6xl:px-5"
            >
                {planner.saving ? 'Saving…' : 'Save & get link'}
            </Button>
            <Button
                variant="outline"
                size="tall"
                aria-label="Import from Path of Building"
                onClick={() => setIsImporting(true)}
                className="flex-1 px-2 @4xl:flex-none @4xl:px-3.5 @6xl:px-5"
            >
                <span>
                    Import<span className="hidden @6xl:inline"> from PoB</span>
                </span>
            </Button>
            {isImporting && (
                <ImportForm
                    code={planner.code}
                    onCode={planner.setCode}
                    error={planner.buildError}
                    isBusy={planner.loading}
                    onSubmit={() =>
                        planner.loadBuild(() => setIsImporting(false))
                    }
                    onClose={() => {
                        planner.cancelLoad();
                        setIsImporting(false);
                    }}
                >
                    {planner.allocation &&
                        'It replaces the tree you have open.'}
                </ImportForm>
            )}
        </>
    );
}

/**
 * What a saved tree offers: its changes to save, disabled while there are none, and the
 * rest under the three dots.
 */
export function SavedTreeActions({
    planner,
    slug,
    token,
}: {
    planner: PlannerState;
    slug: string;
    token: string;
}) {
    const publicUrl = shared.show.url({ sharedTree: slug });
    const [linkState, copyLink] = useCopy(useAbsoluteUrl(publicUrl));
    const [areLinksShown, setAreLinksShown] = useState(false);
    const [isDeleting, setIsDeleting] = useDeleteForm();
    const links = {
        noun: 'tree' as const,
        publicUrl,
        editUrl: shared.edit.url({ sharedTree: slug }),
        token,
    };

    return (
        <>
            <Button
                variant="primary"
                size="tall"
                onClick={planner.save}
                disabled={
                    planner.saving ||
                    !planner.canSave ||
                    (!planner.dirty && !planner.saveError)
                }
                className="flex-1 @4xl:flex-none"
            >
                {planner.saving
                    ? 'Saving…'
                    : planner.saved
                      ? 'Saved ✓'
                      : 'Save changes'}
            </Button>
            <MoreActions
                label="More for this tree"
                actions={[
                    {
                        label:
                            linkState === 'copied'
                                ? 'Link copied'
                                : linkState === 'failed'
                                  ? 'Copy failed'
                                  : 'Copy link',
                        run: copyLink,
                        // It says in its place how it went.
                        keepsOpen: true,
                    },
                    { label: 'Show token', run: () => setAreLinksShown(true) },
                    { label: 'New tree', run: () => router.visit(tree.url()) },
                    {
                        label: 'Delete tree',
                        run: () => setIsDeleting(true),
                        isDanger: true,
                    },
                ]}
            />
            <SavedLinks key={slug} {...links} />
            {areLinksShown && (
                <LinksForm
                    {...links}
                    title="Links and token"
                    onClose={() => setAreLinksShown(false)}
                />
            )}
            {isDeleting && (
                <DeleteForm
                    noun="tree"
                    destroyUrl={shared.destroy.url({ sharedTree: slug })}
                    onClose={() => setIsDeleting(false)}
                />
            )}
        </>
    );
}
