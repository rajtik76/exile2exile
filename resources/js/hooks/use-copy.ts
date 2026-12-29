import { useState } from 'react';

export type CopyState = 'idle' | 'copied' | 'failed';

/**
 * Copies a text and tells for a moment how it went, with a hidden-textarea fallback for
 * contexts where the async clipboard API is unavailable.
 */
export function useCopy(text: string): [CopyState, () => void] {
    const [state, setState] = useState<CopyState>('idle');

    function flash(next: 'copied' | 'failed'): void {
        setState(next);
        window.setTimeout(() => setState('idle'), 1800);
    }

    function fallbackCopy(): void {
        const area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();

        try {
            flash(document.execCommand('copy') ? 'copied' : 'failed');
        } catch {
            flash('failed');
        } finally {
            area.remove();
        }
    }

    function copy(): void {
        if (!navigator.clipboard?.writeText) {
            fallbackCopy();

            return;
        }

        navigator.clipboard
            .writeText(text)
            .then(() => flash('copied'))
            .catch(fallbackCopy);
    }

    return [state, copy];
}
