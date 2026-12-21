import type { UniqueDefinition } from '@poe2-toolkit/item-core';
import { SelectInput } from '@/components/planner/ui/Field';
import { LABEL_CLASS } from '@/components/planner/ui/Text';
import { validPicks } from '@/lib/uniqueItems';
import type { ItemPlan } from '@/types/planner';

const SECTION_LABEL = `${LABEL_CLASS} mb-1`;

/**
 * The choices a unique's definition offers (its variants, its base, as poe2-toolkit's
 * `UniqueChoice`), one select each, each on the option picked or its first.
 */
export default function UniqueChoicePicker({
    definition,
    picks,
    onChange,
}: {
    definition: UniqueDefinition;
    picks: ItemPlan['picks'];
    onChange: (picks: Record<string, string>) => void;
}) {
    const current = validPicks(definition, picks);

    return (
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            {(definition.choices ?? []).map((choice) => (
                <label key={choice.id} className="flex min-w-0 flex-col">
                    <span className={SECTION_LABEL}>{choice.label}</span>
                    <SelectInput
                        value={
                            current[choice.id] ?? choice.options[0]?.id ?? ''
                        }
                        onChange={(event) =>
                            onChange({
                                ...current,
                                [choice.id]: event.target.value,
                            })
                        }
                    >
                        {choice.options.map((option) => (
                            <option key={option.id} value={option.id}>
                                {option.label}
                            </option>
                        ))}
                    </SelectInput>
                </label>
            ))}
        </div>
    );
}
