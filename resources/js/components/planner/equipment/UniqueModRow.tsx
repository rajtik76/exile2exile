import { useEffect, useState } from 'react';
import type { FocusEvent } from 'react';
import { EDITOR_ROW, MOD_COLOR } from '@/components/planner/equipment/style';
import { INPUT_CLASS } from '@/components/ui/field';
import type { UniqueModLine } from '@/lib/planReferences';
import { uniqueModTokens } from '@/lib/uniqueModLines';
import { cn } from '@/lib/utils';

/**
 * A bounded value input for one rolled unique-mod value. Decimal-capable (unlike the
 * authored-affix {@link ModValueInput} in `ModRow.tsx`, kept integer-only there by design -
 * GGPK affix rolls always are, but PoB's own unique data carries genuinely fractional rolls,
 * e.g. "11.9 Life Regeneration per second").
 *
 * Free-typed via local state, not clamped as the author types - the field never rewrites
 * what was typed, it only judges it: out of range (or not a number at all) turns the field
 * red and shows the allowed range once they try to leave, not while the first digit of a good
 * number is typed, and until it is right. A bad
 * value never leaves this field at all: Tab is intercepted outright (its default action -
 * moving focus - is prevented before it happens, so there is no flicker to another field),
 * and a blur from anywhere else (a mouse click elsewhere) is refocused synchronously, inside
 * the same blur handler, before the browser paints the change - not deferred to a timeout,
 * which visibly flickers focus away and back. The author must fix it before doing anything
 * else - it can never reach the item's stored `uniqueMods`, let alone get saved. Only a
 * value that is actually in range is ever committed via `onChange`; the one the item came with
 * may be past it.
 */
function UniqueModValueInput({
    value,
    min,
    max,
    onChange,
    onValidityChange,
}: {
    /** Undefined while the item has none, which the field may stay without. */
    value: number | undefined;
    min: number;
    max: number;
    onChange: (value: number) => void;
    /** Lets the editor lock every other control (Done, sockets, Corrupted, the base picker's
     *  Change) from when the author tries to leave this field with a bad value until it is right. */
    onValidityChange: (invalid: boolean) => void;
}) {
    const [text, setText] = useState(String(value ?? ''));
    const [prevValue, setPrevValue] = useState(value);

    // Stay in sync when the value changes from outside this input (e.g. a fresh import, or
    // switching to a different unique) - but never while the field itself is being typed in.
    // A render-phase adjustment, not an effect: React re-renders immediately with the new
    // text, without first painting the stale one.
    if (value !== prevValue) {
        setPrevValue(value);
        setText(String(value ?? ''));
    }

    const parsed = text.trim() === '' ? NaN : Number(text);
    // The value the item came with stands, wherever it is: a real item's may be past the
    // range (rolled before a patch, changed by a corruption).
    const isUnset = value === undefined && text.trim() === '';
    const invalid =
        !isUnset &&
        (Number.isNaN(parsed) ||
            (parsed !== value && (parsed < min || parsed > max)));

    const [isJudged, setIsJudged] = useState(false);
    const isRefused = invalid && isJudged;

    if (isJudged && !invalid) {
        setIsJudged(false);
    }

    // Keyed on `isRefused` alone: `onValidityChange` is a fresh closure every parent
    // render, and including it would re-fire this on every keystroke elsewhere.
    useEffect(() => {
        onValidityChange(isRefused);

        return () => onValidityChange(false);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [isRefused]);

    function commit(event: FocusEvent<HTMLInputElement>): void {
        if (invalid) {
            setIsJudged(true);
            // Synchronous, inside the blur handler itself - the DOM allows refocusing
            // here before the browser commits the focus change, so it never paints the
            // intermediate "focus moved away" frame a deferred refocus would flicker.
            event.target.focus();

            return;
        }

        if (!isUnset && parsed !== value) {
            onChange(parsed);
        }
    }

    return (
        <span className="inline-flex items-center gap-1">
            <input
                type="text"
                inputMode="decimal"
                value={text}
                aria-invalid={isRefused}
                title={`Valid range: ${min}-${max}`}
                onChange={(event) =>
                    setText(event.target.value.replace(/[^0-9.-]/g, ''))
                }
                onBlur={commit}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.currentTarget.blur();
                    } else if (event.key === 'Tab' && invalid) {
                        // Stop focus from ever leaving in the first place - no blur/flicker
                        // at all for the most common way to move on (keyboard navigation).
                        event.preventDefault();
                        setIsJudged(true);
                    }
                }}
                className={cn(
                    INPUT_CLASS,
                    'inline-block w-12 border-ember-400 px-1 py-0 text-center text-[18px]',
                    isRefused && 'field-line-bad text-blood-lit',
                )}
            />
            <span
                className="pl-text-sm"
                style={{
                    color: isRefused
                        ? 'var(--pl-danger-lit)'
                        : 'var(--pl-faint)',
                }}
            >
                {min}–{max}
            </span>
        </span>
    );
}

/**
 * One of a unique's own (fixed) mod lines: plain text if it has no ranges, else the
 * template plus a value input per roll. Unlike {@link ModRow}, there is no way to change
 * or remove *which* mod this is - a unique's mods are fixed by the unique itself, only
 * their rolled values are ever author-editable.
 */
export default function UniqueModRow({
    id,
    line,
    values,
    onChange,
    onValidityChange,
}: {
    /** What the row's validity is reported under: its mod's id, or its text's. */
    id: string;
    line: UniqueModLine;
    /** One value per range of `line`, as it shows them; empty for one whose values are not known. */
    values: number[];
    onChange: (values: number[]) => void;
    /** Reported per roll (`${id}#${rollIndex}`) - see UniqueModValueInput. */
    onValidityChange: (id: string, invalid: boolean) => void;
}) {
    function setValue(rollIndex: number, value: number): void {
        const next = line.rolls.map((roll, index) => values[index] ?? roll.min);
        next[rollIndex] = value;
        onChange(next);
    }

    return (
        <div
            className={`flex flex-wrap items-center gap-x-1 gap-y-1 ${EDITOR_ROW}`}
        >
            {uniqueModTokens(line).map((token, tokenIndex) =>
                token.kind === 'text' ? (
                    <span
                        key={tokenIndex}
                        className="mod-line whitespace-pre-line"
                        style={{ color: MOD_COLOR }}
                    >
                        {token.text}
                    </span>
                ) : (
                    <UniqueModValueInput
                        key={tokenIndex}
                        value={
                            values.length === 0
                                ? undefined
                                : (values[token.rollIndex] ?? token.min)
                        }
                        min={token.min}
                        max={token.max}
                        onChange={(next) => setValue(token.rollIndex, next)}
                        onValidityChange={(invalid) =>
                            onValidityChange(
                                `${id}#${token.rollIndex}`,
                                invalid,
                            )
                        }
                    />
                ),
            )}
        </div>
    );
}
