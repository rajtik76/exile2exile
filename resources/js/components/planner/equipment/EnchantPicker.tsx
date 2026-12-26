import type { EnchantLimits } from '@poe2-toolkit/item-core';
import type { RollItem } from '@poe2-toolkit/mod-extractor/rolls';
import { matchesTerms } from '@/components/planner/ModPicker';
import SearchPicker from '@/components/planner/SearchPicker';
import { enchantOptions } from '@/lib/enchantOptions';
import type { EnchantOption } from '@/lib/enchantOptions';
import { loadCorruptions, loadInstilledPassives } from '@/lib/tooltipData';
import type { UniqueModValue } from '@/types/planner';

/** The picker of what goes on an item over its own mods: a corruption's enchantment, an instilled passive. */
export default function EnchantPicker({
    item,
    limits,
    taken,
    fits,
    onPick,
    onClose,
}: {
    item: RollItem;
    limits: EnchantLimits;
    taken: readonly UniqueModValue[];
    fits: (option: EnchantOption) => boolean;
    onPick: (option: EnchantOption) => void;
    onClose: () => void;
}) {
    async function search(query: string): Promise<EnchantOption[]> {
        const [corruptions, passives] = await Promise.all([
            loadCorruptions(),
            loadInstilledPassives(),
        ]);

        return enchantOptions({
            item,
            limits,
            taken,
            corruptions,
            passives,
            fits,
        }).filter((option) =>
            matchesTerms(`${option.text} ${option.detail ?? ''}`, query),
        );
    }

    return (
        <SearchPicker<EnchantOption>
            width={440}
            search={search}
            debounceMs={100}
            keyOf={(option) => option.key}
            onSelect={(option) => {
                onPick(option);
                onClose();
            }}
            onClose={onClose}
            placeholder="Search enchantments…"
            emptyText="No enchantment like this goes on the item."
            deps={[limits.instilled, limits.corruptions, taken, item.itemClass]}
            renderOption={(option) => (
                <span className="pl-text-xs min-w-0 flex-1 break-words text-[var(--pl-text)]">
                    {option.text}
                    {option.detail && (
                        <span className="block text-[var(--pl-muted)]">
                            {option.detail}
                        </span>
                    )}
                </span>
            )}
        />
    );
}
