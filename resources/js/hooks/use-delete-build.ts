import { useForm, usePage } from '@inertiajs/react';
import { track } from '@/lib/analytics';

/**
 * Deletes a saved build or tree by the token its editor holds. It travels only in the
 * DELETE request body - never a URL, so it cannot reach logs, history or referrers.
 */
export function useDeleteBuild(
    noun: 'build' | 'tree',
    destroyUrl: string,
    token: string,
    onDeleted?: () => void,
) {
    const form = useForm({ token });
    // After a full reload the fresh form has no errors yet - fall back to the
    // page-level error the failed delete flashed.
    const pageErrors = usePage().props.errors as
        Record<string, string> | undefined;

    function submit(): void {
        if (form.processing) {
            return;
        }

        form.delete(destroyUrl, {
            preserveScroll: true,
            onSuccess: () => {
                track(noun === 'build' ? 'plan-delete' : 'tree-delete');
                onDeleted?.();
            },
        });
    }

    return {
        error: form.errors.token ?? pageErrors?.token,
        isDeleting: form.processing,
        submit,
    };
}
