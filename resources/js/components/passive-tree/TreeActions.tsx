import { router } from '@inertiajs/react';
import { useState } from 'react';
import ImportForm from '@/components/ImportForm';
import ManageForm, { useManageForm } from '@/components/ManageForm';
import { TREE_MENU } from '@/components/passive-tree/chrome';
import TooltipSizeItems from '@/components/passive-tree/TooltipSizeItems';
import { MoreActions } from '@/components/planner/ui/Menu';
import PobExportDialog from '@/components/PobExportDialog';
import SavedLinks from '@/components/SavedLinks';
import Button from '@/components/ui/button';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';
import { useCopy } from '@/hooks/use-copy';
import type { PlannerState } from '@/lib/usePlannerState';
import { tree } from '@/routes';
import shared from '@/routes/shared';
import { exportMethod as exportTree } from '@/routes/tree';

/** What a tree not saved yet offers: a build to import and its first save. */
export function NewTreeActions({ planner }: { planner: PlannerState }) {
    const [isImporting, setIsImporting] = useState(false);
    const [isExporting, setIsExporting] = useState(false);

    return (
        <>
            <Button
                variant="outline"
                size="tall"
                aria-label="Import from Path of Building"
                onClick={() => setIsImporting(true)}
                className="max-sm:hidden"
            >
                <span>
                    Import
                    <span className="hidden @[56rem]/tree:inline">
                        {' '}
                        from PoB
                    </span>
                </span>
            </Button>
            <Button
                variant="primary"
                size="tall"
                onClick={planner.save}
                disabled={!planner.canSave || planner.saving}
                title="Save this tree and get its public link and edit token"
                className="max-sm:hidden"
            >
                {planner.saving ? 'Saving…' : 'Save & get link'}
            </Button>
            <MoreActions
                label="More for this tree"
                className={TREE_MENU}
                actions={[
                    {
                        label: planner.saving ? 'Saving…' : 'Save & get link',
                        run: planner.save,
                        isDisabled: !planner.canSave || planner.saving,
                        isPhoneOnly: true,
                    },
                    {
                        label: 'Import from PoB',
                        run: () => setIsImporting(true),
                        isPhoneOnly: true,
                    },
                    {
                        label: 'PoB code',
                        run: () => setIsExporting(true),
                        isDisabled: !planner.snapshot,
                    },
                ]}
            >
                <TooltipSizeItems isParted />
            </MoreActions>
            <TreeExport
                planner={planner}
                isOpen={isExporting}
                onClose={() => setIsExporting(false)}
            />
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

/** The export of the tree on screen, its unsaved changes too. */
function TreeExport({
    planner: { snapshot },
    isOpen,
    onClose,
}: {
    planner: PlannerState;
    isOpen: boolean;
    onClose: () => void;
}) {
    return (
        isOpen &&
        snapshot && (
            <PobExportDialog
                noun="tree"
                source={{ url: exportTree.url(), body: snapshot }}
                onClose={onClose}
            />
        )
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
    const [isManaging, setIsManaging] = useManageForm();
    const [isExporting, setIsExporting] = useState(false);
    const hasChanges =
        !planner.saving &&
        planner.canSave &&
        (planner.dirty || Boolean(planner.saveError));
    const saveLabel = planner.saving
        ? 'Saving…'
        : planner.saved
          ? 'Saved ✓'
          : 'Save changes';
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
                disabled={!hasChanges}
                className="max-sm:hidden"
            >
                {saveLabel}
            </Button>
            <MoreActions
                label="More for this tree"
                className={TREE_MENU}
                actions={[
                    {
                        label: saveLabel,
                        run: planner.save,
                        isDisabled: !hasChanges,
                        isPhoneOnly: true,
                        // It says in its place how it went.
                        keepsOpen: true,
                    },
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
                    {
                        label: 'PoB code',
                        run: () => setIsExporting(true),
                        // None yet while the tree loads, nor of an empty one.
                        isDisabled: !planner.snapshot,
                    },
                    { label: 'Manage tree', run: () => setIsManaging(true) },
                    { label: 'New tree', run: () => router.visit(tree.url()) },
                ]}
            >
                <TooltipSizeItems isParted />
            </MoreActions>
            <TreeExport
                planner={planner}
                isOpen={isExporting}
                onClose={() => setIsExporting(false)}
            />
            <SavedLinks key={slug} {...links} />
            {isManaging && (
                <ManageForm
                    {...links}
                    onClose={() => setIsManaging(false)}
                    destroyUrl={shared.destroy.url({ sharedTree: slug })}
                />
            )}
        </>
    );
}
