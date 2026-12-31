import { router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Button from '@/components/ui/button';
import { useHydrated } from '@/hooks/use-hydrated';
import { handOffPobCode, looksImportable } from '@/lib/pobCode';
import planner from '@/routes/planner';

/**
 * Takes a Path of Building code or pobb.in link and opens the build planner with
 * it. The planner does the import itself, so its errors show there.
 */
export default function PobImportBar() {
    const [code, setCode] = useState('');
    const [rejected, setRejected] = useState(false);
    // Until then the browser would submit the form itself and lose the code.
    const hydrated = useHydrated();

    function submit(event: FormEvent): void {
        event.preventDefault();

        if (!looksImportable(code)) {
            setRejected(true);

            return;
        }

        handOffPobCode(code);
        router.visit(planner.create.url());
    }

    return (
        <section className="import band" aria-labelledby="import-title">
            <div>
                <h2 id="import-title">
                    Bring your build from Path of Building
                </h2>
                <p>
                    Paste an export code or a pobb.in link and keep planning
                    here.
                </p>
            </div>
            <form onSubmit={submit} noValidate>
                <input
                    type="text"
                    name="pob"
                    value={code}
                    onChange={(event) => {
                        setCode(event.target.value);
                        setRejected(false);
                    }}
                    placeholder="https://pobb.in/… or an export code"
                    aria-label="Path of Building export code or pobb.in link"
                    aria-invalid={rejected}
                    aria-describedby={rejected ? 'import-error' : undefined}
                    autoComplete="off"
                    spellCheck={false}
                />
                <Button
                    type="submit"
                    variant="primary"
                    size="hero"
                    disabled={!hydrated}
                >
                    Import build
                </Button>
                {rejected && (
                    <p id="import-error" className="import-error" role="alert">
                        Paste a full export code or a pobb.in link.
                    </p>
                )}
            </form>
        </section>
    );
}
