import { useCallback, useEffect, useMemo, useState } from 'react';
import type { DraftDecision } from '@/components/planner/DraftChoice';
import { draftStanding } from '@/lib/localDraft';
import {
    clearDraft,
    FIRST_DRAFT_VERSION,
    loadDraft,
    PLAN_SCHEMA_VERSION,
    saveDraft,
} from '@/lib/planner';
import type { PlanContent, PlanDraft } from '@/lib/planner';
import { samePlan } from '@/lib/samePlan';
import type { GivenSkills } from '@/lib/samePlan';
import { upgradedDraft } from '@/lib/upgradeDraft';
import type { PlanData } from '@/types/planner';

/**
 * The build editor's plan in progress and its draft in localStorage. The draft exists
 * only while the plan differs from its saved copy, and remembers which saved version it
 * was made from: where another one is saved by the time it is found, the author decides.
 */

type Update = (previous: PlanContent) => PlanContent;

function savedContent(plan: PlanData, title: string): PlanContent {
    return {
        title,
        description: plan.description,
        mode: plan.mode,
        build: plan.build,
        tabs: plan.tabs,
        sections: plan.sections,
    };
}

function draftContent(draft: PlanDraft): PlanContent {
    const schemaVersion = draft.schemaVersion ?? FIRST_DRAFT_VERSION;

    return {
        ...(schemaVersion < PLAN_SCHEMA_VERSION && { schemaVersion }),
        title: draft.title,
        description: draft.description,
        mode: draft.mode,
        build: draft.build,
        tabs: draft.tabs,
        sections: draft.sections,
        importId: draft.importId,
    };
}

/** Whether the draft of a new build is what was saved as `plan`. */
function isCopyOf(
    draft: PlanDraft,
    plan: PlanContent,
    givenSkills: GivenSkills | null,
): boolean {
    return (
        samePlan(
            { ...draftContent(draft), importId: undefined },
            { ...plan, importId: undefined },
            givenSkills,
        ) === true
    );
}

export function usePlanContent({
    plan,
    title,
    draftKey,
    savedVersion,
    gameEra,
    givenSkills,
}: {
    plan: PlanData;
    title: string;
    draftKey: string;
    /** The version of the saved copy in `plan`, null for a build not saved yet. */
    savedVersion: string | null;
    gameEra: string | null;
    /** Null while loading. Where the load failed, give one that returns no skills. */
    givenSkills: GivenSkills | null;
}): {
    content: PlanContent;
    change: (update: Update) => void;
    /** `content` is now the saved copy, as `version`. */
    markSaved: (content: PlanContent, version: string | null) => void;
    activeTabId: string;
    setActiveTabId: (id: string) => void;
    /**
     * An import replaces the whole build and stores GGG's internal ascendancy id, which
     * nothing on the client can name (`Mercenary2` is `Witchhunter`): the name its
     * response brings is kept here and in the draft.
     */
    ascendancyName: string | null;
    setAscendancyName: (name: string | null) => void;
    /**
     * Whether the author will have to choose is not known yet. Nothing may be edited
     * meanwhile: the draft, once chosen, would replace it.
     */
    isComparing: boolean;
    /** Set while the author has to choose between the draft and the saved copy. */
    decision: DraftDecision | null;
} {
    // The first render always matches the server copy: a draft lives in localStorage,
    // which the server render cannot see, so seeding from it here would break hydration.
    const [{ content, saved }, setState] = useState(() => {
        const initial = savedContent(plan, title);

        return { content: initial, saved: initial };
    });
    // The version the content on screen was made from. Not simply `savedVersion`: a
    // refused save brings the newest one in without changing what is on screen.
    const [basedOn, setBasedOn] = useState(savedVersion);
    const firstTabId = plan.tabs[0]?.id ?? 'act-1';
    const [activeTabId, setActiveTabId] = useState(firstTabId);
    const [ascendancyName, setAscendancyName] = useState<string | null>(null);
    const [undecided, setUndecided] = useState<PlanDraft | null>(null);
    const [openedKey, setOpenedKey] = useState<string | null>(null);
    const [isUpgrading, setIsUpgrading] = useState(false);

    const restore = (draft: PlanDraft): void => {
        setState((previous) => ({ ...previous, content: draftContent(draft) }));
        setActiveTabId(draft.activeTabId);
        setAscendancyName(draft.ascendancyName ?? null);
    };

    // An undecided draft may turn out to hold nothing but the skills the editor added
    // itself, which shows once they are loaded: until then nothing is asked.
    const isUndecidedSame = useMemo(
        () =>
            undecided === null
                ? false
                : samePlan(draftContent(undecided), saved, givenSkills),
        [undecided, saved, givenSkills],
    );

    if (isUndecidedSame === true) {
        setUndecided(null);
    }

    // Runs on mount and when Inertia reuses this page for another plan (a first save
    // leads from the create page to the editor without a remount).
    useEffect(() => {
        const copy = savedContent(plan, title);
        // Only a delete leads from a build's editor to a new build on the same page.
        const isAfterDelete = openedKey !== null && savedVersion === null;
        const open = (draft: PlanDraft | null): void => {
            const standing =
                draft === null ||
                (isAfterDelete && isCopyOf(draft, saved, givenSkills))
                    ? 'drop'
                    : isAfterDelete
                      ? 'ask'
                      : draftStanding(
                            draft.basedOn,
                            savedVersion,
                            samePlan(draftContent(draft), copy, givenSkills) ===
                                true,
                        );

            setState({ content: copy, saved: copy });
            setBasedOn(savedVersion);
            setActiveTabId(firstTabId);
            setAscendancyName(null);
            setUndecided(standing === 'ask' ? draft : null);
            setOpenedKey(draftKey);
            setIsUpgrading(false);

            if (draft !== null && standing === 'restore') {
                restore(draft);
            }
        };
        // Reading localStorage after hydration is the point here, not a render-time
        // decision, so the rule's usual objection doesn't apply.
        const draft = loadDraft(draftKey, gameEra);
        const version = draft?.schemaVersion ?? FIRST_DRAFT_VERSION;

        if (draft === null || version >= PLAN_SCHEMA_VERSION) {
            open(draft);

            return;
        }

        // Until it is in the current shape its items cannot be shown, nor compared.
        let isCurrent = true;
        setIsUpgrading(true);
        void upgradedDraft(draft, version).then((upgraded) => {
            if (isCurrent) {
                open(upgraded);
            }
        });

        return () => {
            isCurrent = false;
        };
        // Only another plan opens anew: a same-plan prop update (after a save) must not
        // clobber edits in progress.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [draftKey]);

    // Debounced: a draft serialises the whole plan (every phase's sections and
    // allocations), so doing it per keystroke stutters fast typing.
    useEffect(() => {
        if (openedKey !== draftKey || undecided !== null) {
            return;
        }

        const timer = window.setTimeout(() => {
            if (samePlan(content, saved, givenSkills) === true) {
                clearDraft(draftKey);

                return;
            }

            saveDraft(draftKey, {
                ...content,
                schemaVersion: content.schemaVersion ?? PLAN_SCHEMA_VERSION,
                activeTabId,
                ascendancyName,
                gameEra,
                basedOn,
            });
        }, 400);

        return () => window.clearTimeout(timer);
    }, [
        openedKey,
        undecided,
        draftKey,
        content,
        saved,
        activeTabId,
        ascendancyName,
        gameEra,
        basedOn,
        givenSkills,
    ]);

    const change = useCallback((update: Update): void => {
        setState((previous) => {
            const content = update(previous.content);

            return content === previous.content
                ? previous
                : { ...previous, content };
        });
    }, []);

    const markSaved = useCallback(
        (copy: PlanContent, version: string | null): void => {
            setState((previous) => ({ ...previous, saved: copy }));
            setBasedOn(version);
        },
        [],
    );

    return {
        content,
        change,
        markSaved,
        activeTabId,
        setActiveTabId,
        ascendancyName,
        setAscendancyName,
        isComparing: isUpgrading || isUndecidedSame === null,
        decision:
            undecided === null || isUndecidedSame !== false
                ? null
                : {
                      openDraft: () => {
                          restore(undecided);
                          setUndecided(null);
                      },
                      openSaved: () => setUndecided(null),
                      isUnsaved: basedOn === null,
                  },
    };
}
