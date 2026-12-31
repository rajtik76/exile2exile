import { useState } from 'react';
import { toast } from 'sonner';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import Button from '@/components/ui/button';
import { TextArea } from '@/components/ui/field';
import { xsrfToken } from '@/lib/csrf';
import { reportCaught } from '@/lib/errorReport';
import {
    itemProblems,
    problemMessages,
    socketFillings,
} from '@/lib/itemAssembly';
import type { ModMap } from '@/lib/modLines';
import type { ReferenceMap } from '@/lib/planReferences';
import {
    useBones,
    useQualityTypes,
    useStatDescriptions,
} from '@/lib/tooltipData';
import { itemReference } from '@/lib/uniqueItems';
import { paste } from '@/routes/planner/items';
import type { ItemPlan } from '@/types/planner';

/**
 * What the server reads of a pasted item: the item, the lines it matched no mod to, what it
 * names, and what its runes add, in how many sockets, with every augment to find them
 * among (none without).
 */
interface PastedItem {
    item: ItemPlan;
    dropped: string[];
    /** The name of its base, where several bases of that name fit its text. */
    unsureBase: string | null;
    /** Its enchantments' lines: one the data lacks stays on it as text. */
    enchantLines: string[];
    /** The lines of its unique the data has no mod of, as rolled: text on it too. */
    uniqueLines: string[];
    references: ReferenceMap;
    mods: ModMap;
    runeLines: string[];
    socketCount: number;
    runes: ReferenceMap;
}

/** A pasted item whose rune lines several sets of runes add: the author picks one. */
interface RuneChoice {
    pasted: PastedItem;
    fillings: (string | null)[][];
}

/**
 * Paste an item copied in the game (Ctrl+C on it) into the slot. The server reads the text
 * and matches its mods; the item goes in only where it is one the game can have
 * (poe2-toolkit's `assembleItem`, which must be able to check it) and every line of it was
 * read: otherwise it says what does not fit, and the slot keeps what it had. The game
 * names no rune in the text, only what the runes add: the runes that add it go in, and the
 * author picks among them where several sets do.
 */
export default function GameItemPaste({
    slotKey,
    onPasted,
    onClose,
}: {
    slotKey: string;
    onPasted: (item: ItemPlan) => void;
    onClose: () => void;
}) {
    const { map, addReference } = useReferences();
    const { map: mods, addMod } = useMods();
    const descriptions = useStatDescriptions();
    const bones = useBones();
    const qualityTypes = useQualityTypes();
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);
    const [runeChoice, setRuneChoice] = useState<RuneChoice | null>(null);

    /** Take the pasted item with its sockets filled so, where it is one the game can have. */
    function accept(
        pasted: PastedItem,
        filling: (string | null)[] | null,
    ): void {
        const item: ItemPlan = filling
            ? {
                  ...pasted.item,
                  sockets: filling.map((name) =>
                      name ? { type: 'rune', id: name } : null,
                  ),
              }
            : pasted.item;
        const runes = Object.fromEntries(
            (filling ?? []).flatMap((name) =>
                name && pasted.runes[`rune:${name}`]
                    ? [[`rune:${name}`, pasted.runes[`rune:${name}`]]]
                    : [],
            ),
        );

        Object.values(runes).forEach(addReference);

        const knownTexts = [...pasted.enchantLines, ...pasted.uniqueLines];
        const unread = [
            ...pasted.dropped,
            ...item.stats
                .filter(
                    (stat) =>
                        stat.modId === null && !knownTexts.includes(stat.text),
                )
                .map((stat) => stat.text),
        ];
        const allMods = { ...mods, ...pasted.mods };
        const problems = itemProblems(
            item,
            { ...map, ...pasted.references, ...runes },
            allMods,
            descriptions,
            bones,
            qualityTypes,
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
                ...itemReference(item, pasted.references)?.uniqueMods,
                ...allMods,
            }),
        ];

        if (messages.length > 0) {
            setErrors(messages);

            return;
        }

        if (pasted.unsureBase) {
            toast.info(
                `Several bases are named "${pasted.unsureBase}" and the text fits more than one. Check the base of the item.`,
            );
        }

        onPasted(item);
    }

    async function submit(): Promise<void> {
        setBusy(true);
        setErrors([]);
        setRuneChoice(null);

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

            if (pasted.runeLines.length === 0) {
                accept(pasted, null);

                return;
            }

            const fillings = socketFillings(
                {
                    ...pasted.item,
                    sockets: Array.from(
                        { length: pasted.socketCount },
                        () => null,
                    ),
                },
                { ...map, ...pasted.references },
                { ...mods, ...pasted.mods },
                descriptions,
                pasted.runes,
                pasted.runeLines,
            );

            if (fillings === null) {
                setErrors([
                    'The runes of this item cannot be read against the game data yet. Try again.',
                ]);
            } else if (fillings.length === 0) {
                setErrors([
                    `No runes this item can hold add "${pasted.runeLines.join('", "')}".`,
                ]);
            } else if (fillings.length === 1) {
                accept(pasted, fillings[0]);
            } else {
                setRuneChoice({ pasted, fillings });
            }
        } catch (error) {
            reportCaught('pasting an item', error);
            setErrors(['The server could not be reached. Try again.']);
        } finally {
            setBusy(false);
        }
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
            {runeChoice && (
                <div className="flex flex-col gap-1">
                    <p className="pl-text-xs">
                        The text names no rune, and these sets of runes all add
                        its rune lines. Pick the ones the item holds:
                    </p>
                    {runeChoice.fillings.map((filling, index) => (
                        <Button
                            key={index}
                            size="sm"
                            onClick={() => {
                                setRuneChoice(null);
                                accept(runeChoice.pasted, filling);
                            }}
                        >
                            {filling
                                .filter((name): name is string => name !== null)
                                .join(', ')}
                        </Button>
                    ))}
                </div>
            )}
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
                <Button size="sm" onClick={onClose}>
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
