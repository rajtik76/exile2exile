import { useState } from 'react';
import AddButton from '@/components/planner/AddButton';
import Button from '@/components/planner/Button';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import { TextArea } from '@/components/planner/ui/Field';
import { xsrfToken } from '@/lib/csrf';
import { itemProblems, problemMessages } from '@/lib/itemAssembly';
import type { ModMap } from '@/lib/modLines';
import type { ReferenceMap } from '@/lib/planReferences';
import { useStatDescriptions } from '@/lib/tooltipData';
import { paste } from '@/routes/planner/items';
import type { ItemPlan } from '@/types/planner';

/** What the server reads of a pasted item: the item, the lines it matched no mod to, what it names. */
interface PastedItem {
    item: ItemPlan;
    dropped: string[];
    references: ReferenceMap;
    mods: ModMap;
}

/**
 * Paste an item copied in the game (Ctrl+C on it) into the slot. The server reads the text
 * and matches its mods; the item goes in only where it is one the game can have
 * (poe2-toolkit's `assembleItem`, which must be able to check it) and every line of it was
 * read: otherwise it says what does not fit, and the slot keeps what it had.
 */
export default function GameItemPaste({
    slotKey,
    onPasted,
}: {
    slotKey: string;
    onPasted: (item: ItemPlan) => void;
}) {
    const { map, addReference } = useReferences();
    const { map: mods, addMod } = useMods();
    const descriptions = useStatDescriptions();
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);

    async function submit(): Promise<void> {
        setBusy(true);
        setErrors([]);

        try {
            const response = await fetch(paste.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({ text, slot: slotKey }),
            });

            if (response.status === 422) {
                const body = await response.json().catch(() => ({}));

                setErrors([
                    body.errors?.text?.[0] ??
                        body.errors?.slot?.[0] ??
                        'This item could not be read.',
                ]);

                return;
            }

            if (!response.ok) {
                setErrors(['This item could not be read.']);

                return;
            }

            const pasted = (await response.json()) as PastedItem;

            Object.values(pasted.references).forEach(addReference);
            Object.values(pasted.mods).forEach(addMod);

            const unread = [
                ...pasted.dropped,
                ...pasted.item.stats
                    .filter((stat) => stat.modId === null)
                    .map((stat) => stat.text),
            ];
            const allMods = { ...mods, ...pasted.mods };
            const problems = itemProblems(
                pasted.item,
                { ...map, ...pasted.references },
                allMods,
                descriptions,
            );
            const messages = [
                ...unread.map(
                    (line) => `"${line}" is no modifier this item can have.`,
                ),
                // Not checked is not fit: an item the rules cannot be read for stays out.
                ...(problems === null
                    ? ['This item cannot be checked against the game data.']
                    : []),
                ...problemMessages(problems ?? [], {
                    ...Object.values(pasted.references)[0]?.uniqueMods,
                    ...allMods,
                }),
            ];

            if (messages.length > 0) {
                setErrors(messages);

                return;
            }

            onPasted(pasted.item);
            setOpen(false);
            setText('');
        } catch {
            setErrors(['The server could not be reached. Try again.']);
        } finally {
            setBusy(false);
        }
    }

    if (!open) {
        return (
            <AddButton leadingPlus onClick={() => setOpen(true)}>
                Paste from game
            </AddButton>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            <TextArea
                rows={8}
                value={text}
                autoFocus
                placeholder="Copy an item in the game (Ctrl+C on it) and paste it here…"
                onChange={(event) => setText(event.target.value)}
            />
            {errors.length > 0 && (
                <ul
                    role="alert"
                    className="pl-text-xs text-[var(--pl-danger-lit)]"
                >
                    {errors.map((message, index) => (
                        <li key={index}>{message}</li>
                    ))}
                </ul>
            )}
            <div className="flex justify-end gap-2">
                <Button
                    size="sm"
                    onClick={() => {
                        setOpen(false);
                        setErrors([]);
                    }}
                >
                    Cancel
                </Button>
                <Button
                    variant="primary"
                    size="sm"
                    disabled={busy || text.trim() === ''}
                    onClick={() => void submit()}
                >
                    Use this item
                </Button>
            </div>
        </div>
    );
}
