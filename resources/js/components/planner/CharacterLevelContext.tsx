import { createContext, useContext } from 'react';

const CharacterLevelCtx = createContext<number | null>(null);

/**
 * The character level of the shown phase, null where the author gave none: what the defences
 * of a Martial Artist's Fists of Stone go by.
 */
export const CharacterLevelProvider = CharacterLevelCtx.Provider;

export function useCharacterLevel(): number | null {
    return useContext(CharacterLevelCtx);
}
