import { useState } from 'react';
import { LABEL_CLASS } from '@/components/planner/ui/Text';
import { INPUT_CLASS, SelectInput } from '@/components/ui/field';
import { limitsOf, withGemValues } from '@/lib/gemValues';
import type { GemValues } from '@/lib/gemValues';
import type { PlanReference } from '@/lib/planReferences';
import { cn } from '@/lib/utils';
import type { ItemSlot } from '@/types/planner';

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
        <label className="flex items-center gap-2">
            <span className={LABEL_CLASS}>{label}</span>
            <input
                type="text"
                inputMode="numeric"
                value={value ?? ''}
                placeholder="Any"
                onChange={(event) => {
                    const digits = event.target.value.replace(/\D/g, '');
                    onChange(digits === '' ? undefined : Number(digits));
                }}
                className={cn(INPUT_CLASS, 'w-12')}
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
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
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
            <SelectInput
                aria-label="Corruption"
                className="w-auto"
                value={corrupted ? levelFromCorruption : ''}
                onChange={({ target }) => {
                    setChange(Number(target.value));
                    set({
                        corrupted: target.value !== '' || undefined,
                        levelFromCorruption: Number(target.value),
                    });
                }}
            >
                <option value="">Not corrupted</option>
                <option value={0}>Corrupted</option>
                {changes.map((by) => (
                    <option
                        key={by}
                        value={by}
                        // What it changes has to be known, and to stay a level.
                        disabled={level === undefined || level + by < 1}
                    >
                        Corrupted, {by > 0 ? `+${by}` : by} level
                    </option>
                ))}
            </SelectInput>
        </div>
    );
}
