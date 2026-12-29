import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import TokenField from '@/components/TokenField';
import Button, { buttonClass } from '@/components/ui/button';
import { FormError, FormPage, FormText } from '@/components/ui/FormSheet';

/**
 * The gate in front of a saved tree's or build's editor: its secret edit token
 * is entered here, in a POST form, and verified server-side - so it never
 * travels in a URL (and its logs, history or referrers). On success the session
 * is unlocked and the editor opens.
 */
export default function UnlockGate({
    className,
    ascendancy,
    action,
    onUnlocked,
    backUrl,
    backLabel,
    children,
}: {
    /** The class and ascendancy of what is locked, for its portrait. */
    className: string | null;
    ascendancy: string | null;
    /** URL the token is posted to. */
    action: string;
    onUnlocked: () => void;
    /** The public page of what is locked. */
    backUrl: string;
    backLabel: string;
    /** What is locked and which token opens it. */
    children: ReactNode;
}) {
    const form = useForm({ token: '' });
    const error = form.errors.token;
    const isReady = !form.processing && form.data.token.trim() !== '';

    function submit(): void {
        if (isReady) {
            form.post(action, { preserveScroll: true, onSuccess: onUnlocked });
        }
    }

    return (
        <FormPage
            title="Unlock to edit"
            className={className}
            ascendancy={ascendancy}
            footer={
                <>
                    <Button
                        variant="primary"
                        size="tall"
                        disabled={!isReady}
                        onClick={submit}
                    >
                        {form.processing ? 'Unlocking…' : 'Unlock'}
                    </Button>
                    <a
                        href={backUrl}
                        className={buttonClass({
                            size: 'tall',
                            className: 'px-1',
                        })}
                    >
                        {backLabel}
                    </a>
                </>
            }
        >
            <FormText>{children}</FormText>
            <TokenField
                name="token"
                value={form.data.token}
                onChange={(token) => form.setData('token', token)}
                onSubmit={submit}
                invalid={Boolean(error)}
            />
            {error && <FormError>{error}</FormError>}
        </FormPage>
    );
}
