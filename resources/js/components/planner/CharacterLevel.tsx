import { INPUT_CLASS, NumberField } from '@/components/ui/field';
import { cn } from '@/lib/utils';
import { MAX_CHARACTER_LEVEL } from '@/types/planner';

/** The level a phase is for, which the supports of its ascendancy skills go by. */
export default function CharacterLevel({
    level,
    onChange,
}: {
    level: number | null;
    onChange: (level: number | null) => void;
}) {
    return (
        <>
            <label>
                <span className="sr-only">Character level</span>
                <NumberField
                    value={level ?? 0}
                    onChange={(next) =>
                        onChange(
                            next === 0
                                ? null
                                : Math.min(MAX_CHARACTER_LEVEL, next),
                        )
                    }
                    placeholder="Any"
                    className={cn(INPUT_CLASS, 'w-24 text-[32px] leading-none')}
                />
            </label>
            <p className="mt-2 text-[16px] leading-snug text-slate">
                Optional. Sets how many supports your ascendancy skills take.
            </p>
        </>
    );
}
