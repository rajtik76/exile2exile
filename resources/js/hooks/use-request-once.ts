import { useCallback, useEffect, useRef, useState } from 'react';

/** How many times in a row a failed request is made again, and the wait before the first retry (doubling). */
const RETRIES = 5;
const RETRY_DELAY_MS = 2000;

/**
 * Asks for each key once, however often an effect asks for it: one the server does not
 * know is not asked for again. After a failed request `request` changes, so an effect
 * that depends on it runs again and asks for what it still lacks; `forget` lets every key
 * be asked for anew.
 */
export function useRequestOnce(): {
    /** `load` gets the keys not asked for yet, if any, and rejects when the request failed. */
    request: (
        keys: readonly string[],
        load: (keys: string[]) => Promise<void>,
    ) => void;
    forget: () => void;
} {
    const requested = useRef(new Set<string>());
    // What to ask for again once the wait is over, of every request that failed meanwhile.
    const failed = useRef(new Set<string>());
    const failures = useRef(0);
    const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => () => clearTimeout(timer.current), []);

    const request = useCallback(
        (
            keys: readonly string[],
            load: (keys: string[]) => Promise<void>,
        ): void => {
            const missing = [...new Set(keys)].filter(
                (key) => !requested.current.has(key),
            );

            if (missing.length === 0) {
                return;
            }

            missing.forEach((key) => requested.current.add(key));

            load(missing).then(
                () => {
                    failures.current = 0;
                },
                () => {
                    if (failures.current >= RETRIES) {
                        return;
                    }

                    const delay = RETRY_DELAY_MS * 2 ** failures.current;
                    failures.current += 1;
                    missing.forEach((key) => failed.current.add(key));
                    clearTimeout(timer.current);
                    timer.current = setTimeout(() => {
                        failed.current.forEach((key) =>
                            requested.current.delete(key),
                        );
                        failed.current.clear();
                        setAttempt((previous) => previous + 1);
                    }, delay);
                },
            );
        },
        // A new attempt is a new function: that is what runs the caller's effect again.
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [attempt],
    );

    const forget = useCallback((): void => {
        requested.current.clear();
        failures.current = 0;
    }, []);

    return { request, forget };
}
