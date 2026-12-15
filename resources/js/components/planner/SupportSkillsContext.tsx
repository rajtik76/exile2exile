import type { PanelSkill } from '@poe2-toolkit/gem-extractor/skill-types';
import { createContext, useContext } from 'react';

const SupportSkillsCtx = createContext<readonly PanelSkill[] | null>(null);

/**
 * The skills of the phase whose gems are shown, for the "Supportable Skills" and
 * "Unsupportable Skills" boxes under a support gem's tooltip. Outside it (a support
 * named in a phase's text) there are none, and the tooltip draws no boxes.
 */
export const SupportSkillsProvider = SupportSkillsCtx.Provider;

export function useSupportSkills(): readonly PanelSkill[] | null {
    return useContext(SupportSkillsCtx);
}
