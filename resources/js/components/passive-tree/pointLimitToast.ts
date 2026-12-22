import { toast } from 'sonner';
import { NOTICE_TOAST } from '@/lib/noticeToast';

/**
 * One toast for every passive-point cap (basic tree and each weapon set), so
 * the planner gives the same feedback whichever budget a click would overspend.
 * A fixed toast id means spamming clicks at the cap refreshes a single toast
 * instead of stacking a column of them.
 *
 * @param label  what is full, e.g. "Passive point" or "Weapon set I"
 * @param limit  the cap that was reached, shown to the player
 */
export function notifyPointLimit(label: string, limit: number): void {
    toast(`${label} limit reached (${limit})`, {
        id: 'point-limit',
        description: 'Deallocate elsewhere to free up points for this path.',
        ...NOTICE_TOAST,
    });
}
