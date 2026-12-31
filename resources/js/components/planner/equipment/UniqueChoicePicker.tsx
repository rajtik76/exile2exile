import type { UniqueDefinition } from '@poe2-toolkit/item-core';
import { LABEL_CLASS } from '@/components/planner/ui/Text';
import { SelectInput } from '@/components/ui/field';
import { validPicks } from '@/lib/uniqueItems';
import type { ItemPlan } from '@/types/planner';

/** The option of a choice that brings nothing (the server's VariableJewels), which any number may be on. */
const NONE = 'None';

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
    definition: UniqueDefinition & { distinct?: boolean };
    picks: ItemPlan['picks'];
    onChange: (picks: Record<string, string>) => void;
}) {
    const current = validPicks(definition, picks);
    const choices = definition.choices ?? [];
    const pickOf = (choice: (typeof choices)[number]): string =>
        current[choice.id] ?? choice.options[0]?.id ?? '';

    return (
        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            {choices.map((choice) => (
                <label key={choice.id} className="flex min-w-0 flex-col">
                    <span className={SECTION_LABEL}>{choice.label}</span>
                    <SelectInput
                        value={pickOf(choice)}
                        onChange={(event) =>
                            onChange({
                                ...current,
                                [choice.id]: event.target.value,
                            })
                        }
                    >
                        {choice.options.map((option) => (
                            <option
                                key={option.id}
                                value={option.id}
                                disabled={
                                    definition.distinct &&
                                    option.id !== NONE &&
                                    choices.some(
                                        (other) =>
                                            other !== choice &&
                                            pickOf(other) === option.id,
                                    )
                                }
                            >
                                {option.label}
                            </option>
                        ))}
                    </SelectInput>
                </label>
            ))}
        </div>
    );
}
