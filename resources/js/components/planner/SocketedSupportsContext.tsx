import { createContext, useContext, useMemo } from 'react';
import { useReferences } from '@/components/planner/ReferencesContext';
import { socketedSupports } from '@/lib/supportSkills';
import type { SocketedGem } from '@/lib/supportSkills';
import type { GemGroup } from '@/types/planner';

const SocketedSupportsCtx = createContext<readonly SocketedGem[] | null>(null);

/**
 * The gems socketed in the shown phase's gem groups, for the brackets of a support's
 * "Support Requirements" row. Wraps the whole phase, so a support named in its text
 * counts too; outside a phase there are none and the row has no brackets.
 */
export function SocketedSupportsProvider({
    groups,
    children,
}: {
    groups: readonly GemGroup[];
    children: React.ReactNode;
}) {
    const { map } = useReferences();
    const socketed = useMemo(
        () => socketedSupports(groups, map),
        [groups, map],
    );

    return (
        <SocketedSupportsCtx.Provider value={socketed}>
            {children}
        </SocketedSupportsCtx.Provider>
    );
}

export function useSocketedSupports(): readonly SocketedGem[] | null {
    return useContext(SocketedSupportsCtx);
}
