import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Whether the props an editor opened with are the saved copy as it is now. The browser's
 * Back and Forward bring a page up with the props of the earlier visit, and another
 * version may have been saved since: an editor waits for the current one, or it would
 * judge its draft by the old copy and a save would replace the newer version.
 */
export type SavedCopy = 'current' | 'loading' | 'failed';

let isFromHistory = false;

/** Notes when a page comes from the browser's history. Started once, with the app. */
export function watchHistory(): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('popstate', () => {
        isFromHistory = true;
    });
    router.on('beforeUpdate', () => {
        isFromHistory = false;
    });
}

/** Asks the server for the saved copy where the page came from history. */
export function useSavedCopy(isSaved: boolean): SavedCopy {
    const [copy, setCopy] = useState<SavedCopy>(() =>
        isSaved && isFromHistory ? 'loading' : 'current',
    );

    // Back from another site loads the document anew, and Inertia puts the old props in
    // only after hydration.
    useEffect(
        () =>
            isSaved
                ? router.on('navigate', ({ detail }) => {
                      if (detail.type === 'history') {
                          setCopy('loading');
                      }
                  })
                : undefined,
        [isSaved],
    );

    useEffect(() => {
        if (copy !== 'loading') {
            return;
        }

        let isAnswered = false;
        let isLeft = false;
        let cancel: (() => void) | undefined;

        router.reload({
            onCancelToken: (token) => {
                cancel = token.cancel;
            },
            onSuccess: () => {
                isAnswered = true;
            },
            onError: () => {
                isAnswered = true;
            },
            onFinish: () => {
                if (!isLeft) {
                    setCopy(isAnswered ? 'current' : 'failed');
                }
            },
        });

        return () => {
            isLeft = true;
            cancel?.();
        };
    }, [copy]);

    return copy;
}
