import { useContext, useEffect } from 'react';
import {
    reportCaught,
    reportError,
    ReportedPageContext,
} from '@/lib/errorReport';

/** What came of drawing parts together: the result, and the error of each part left out of it. */
export interface DrawnParts<T> {
    drawn: T;
    broken: ReadonlyMap<string, unknown>;
}

/**
 * Draws parts that only draw together (the items of a paper doll, the gems of a skills
 * window), leaving out those it fails with. `draw` gets the keys to leave out. Only once
 * drawing all of them has failed are they added one by one, so a fault of two parts
 * together costs the later one. Throws where it fails without any part.
 */
export function withoutBroken<T>(
    keys: readonly string[],
    draw: (leftOut: ReadonlySet<string>) => T,
): DrawnParts<T> {
    try {
        return { drawn: draw(new Set()), broken: new Map() };
    } catch {
        // Found out below, part by part.
    }

    const broken = new Map<string, unknown>();
    const leftOut = new Set(keys);
    let drawn = draw(new Set(leftOut));

    for (const key of keys) {
        leftOut.delete(key);

        try {
            drawn = draw(new Set(leftOut));
        } catch (error) {
            leftOut.add(key);
            broken.set(key, error);
        }
    }

    return { drawn, broken };
}

/** Reports the parts left out, each as `kind` and its key. */
export function useBrokenReport(
    kind: string,
    broken: ReadonlyMap<string, unknown>,
): void {
    const page = useContext(ReportedPageContext);

    useEffect(() => {
        for (const [key, error] of broken) {
            console.error(error);
            reportError(page, `${kind} ${key}`, error);
        }
    }, [page, kind, broken]);
}

/**
 * What `compute` gives, or `fallback` where it throws: for what a page works out of one
 * part for another (the charm slots a tree gives the gear), which must not take both down.
 */
export function attempt<T>(compute: () => T, fallback: T): T {
    try {
        return compute();
    } catch (error) {
        reportCaught('computed part', error);

        return fallback;
    }
}
