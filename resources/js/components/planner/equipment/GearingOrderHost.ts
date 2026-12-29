import { createContext } from 'react';

/**
 * Where the equipment puts its gearing order: the element beside it that the section gives
 * it, null until that is on the page. Without a section around it (undefined) the order
 * stays under the paper doll.
 */
export const GearingOrderHost = createContext<HTMLElement | null | undefined>(
    undefined,
);
