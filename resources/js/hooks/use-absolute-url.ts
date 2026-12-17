import { useHydrated } from '@/hooks/use-hydrated';

/**
 * A path as an absolute URL, so a copied link works pasted anywhere. The path as it is
 * on the server and during hydration: the server does not know the browser's origin,
 * and the first client render must match its HTML.
 */
export function useAbsoluteUrl(path: string): string {
    const hydrated = useHydrated();

    return hydrated ? new URL(path, window.location.origin).toString() : path;
}
