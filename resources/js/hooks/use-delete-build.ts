import { useForm, usePage } from '@inertiajs/react';
import { track } from '@/lib/analytics';

/**
 * Deletes a saved build or tree. The token is re-typed and travels only in the DELETE
 * request body - never a URL, so it cannot reach logs, history or referrers; a native
 * confirm is the final stop on top of it.
 */
export function useDeleteBuild(
    noun: 'build' | 'tree',
    destroyUrl: string,
    onDeleted?: () => void,
) {
    const form = useForm({ token: '' });
    // After a full reload the fresh form has no errors yet - fall back to the
    // page-level error the failed delete flashed.
    const pageErrors = usePage().props.errors as
        Record<string, string> | undefined;
    const isReady = !form.processing && form.data.token.trim() !== '';

    function submit(): void {
        if (
            !isReady ||
            !window.confirm(
                `Really delete this ${noun} for good? There is no undo.`,
            )
        ) {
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
        token: form.data.token,
        setToken: (token: string) => form.setData('token', token),
        error: form.errors.token ?? pageErrors?.token,
        isReady,
        isDeleting: form.processing,
        submit,
    };
}
