import { useState } from 'react';
import { INPUT_CLASS, SelectInput } from '@/components/ui/field';
import { limitsOf, withGemValues } from '@/lib/gemValues';
import type { GemValues } from '@/lib/gemValues';
import type { PlanReference } from '@/lib/planReferences';
import { cn } from '@/lib/utils';
import type { ItemSlot } from '@/types/planner';

const LABEL = 'block font-display text-[14px] leading-tight text-mist';
const FIELD = 'py-0.5 text-[19px]';

/** A whole number or nothing: unlike `NumberField`, a 0 is a value of its own. */
function OptionalNumber({
    label,
    value,
    onChange,
}: {
    label: string;
    value: number | undefined;
    onChange: (value: number | undefined) => void;
}) {
    return (
        <label className="w-[62px]">
            <span className={LABEL}>{label}</span>
            <input
                type="text"
                inputMode="numeric"
                value={value ?? ''}
                placeholder="Any"
                onChange={(event) => {
                    const digits = event.target.value.replace(/\D/g, '');
                    onChange(digits === '' ? undefined : Number(digits));
                }}
                className={cn(INPUT_CLASS, FIELD)}
            />
        </label>
    );
}

/**
 * The level, quality and corruption of a picked skill gem, each optional and held to what
 * the gem can have. Nothing for a support, which is always level 1 without quality.
 */
export default function GemValueFields({
    slot,
    reference,
    onChange,
}: {
    slot: ItemSlot;
    reference: PlanReference | undefined;
    onChange: (slot: ItemSlot) => void;
}) {
    // What corruption changes, remembered while the level it changes is being retyped.
    const [change, setChange] = useState(slot.levelFromCorruption);
    const limits = limitsOf(reference, true);

    if (limits === null || reference?.gem?.kind === 'support') {
        return null;
    }

    const set = (values: GemValues) =>
        onChange(withGemValues(slot, { ...slot, ...values }, reference));
    const { level, quality, corrupted, levelFromCorruption = 0 } = slot;
    const changes = Array.from(
        { length: limits.levelFromCorruption },
        (_, index) => index + 1,
    ).flatMap((by) => [by, -by]);

    return (
        <div className="flex items-end gap-4 xl:gap-5">
            <OptionalNumber
                label="Level"
                value={level}
                onChange={(next) =>
                    set({ level: next, levelFromCorruption: change })
                }
            />
            <OptionalNumber
                label="Quality"
                value={quality}
                onChange={(next) => set({ quality: next })}
            />
            <label>
                <span className={LABEL}>Corrupted</span>
                <SelectInput
                    className={cn(
                        FIELD,
                        'field-sizing-content w-auto min-w-[62px]',
                    )}
                    value={corrupted ? levelFromCorruption : ''}
                    onChange={({ target }) => {
                        setChange(Number(target.value));
                        set({
                            corrupted: target.value !== '' || undefined,
                            levelFromCorruption: Number(target.value),
                        });
                    }}
                >
                    <option value="">No</option>
                    <option value={0}>Yes</option>
                    {changes.map((by) => (
                        <option
                            key={by}
                            value={by}
                            // What it changes has to be known, and to stay a level.
                            disabled={level === undefined || level + by < 1}
                        >
                            Yes, {by > 0 ? `+${by}` : by} level
                        </option>
                    ))}
                </SelectInput>
            </label>
        </div>
    );
}
