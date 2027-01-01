import { useState } from 'react';
import FilterPreview from '@/components/planner/FilterPreview';
import { MenuChecks, MenuSelect } from '@/components/planner/ui/Menu';
import { Panel } from '@/components/planner/ui/Panel';
import { buttonClass } from '@/components/ui/button';
import { track } from '@/lib/analytics';

export type FilterThemePayload = {
    value: string;
    label: string;
    swatch: string;
};

export type StrictnessPayload = {
    value: string;
    label: string;
    level: number;
};

export type FilterCategoryPayload = {
    value: string;
    label: string;
};

/**
 * Downloads an in-game loot filter for this build: the build-aware overlay (bases and mods
 * the build wants) on top of the economy value layer. The player picks a colour theme and
 * how strict to be, then downloads the `.filter` file (named after the build, phase, theme
 * and strictness by the server), or a ZIP of one file per strictness when several are ticked.
 */
export default function FilterPanel({
    themes,
    strictness,
    categories,
    buildSlug,
    phase,
    className,
}: {
    themes: FilterThemePayload[];
    strictness: StrictnessPayload[];
    /** Toggleable categories per strictness slug; stricter levels list fewer. */
    categories: Record<string, FilterCategoryPayload[]>;
    buildSlug: string;
    phase?: string | null;
    className?: string;
}) {
    const [theme, setTheme] = useState(themes[0]?.value ?? 'default');
    // In the order ticked: the preview shows the last one.
    const [levels, setLevels] = useState<string[]>([
        strictness[1]?.value ?? '1-regular',
    ]);
    const [hidden, setHidden] = useState<string[]>([]);

    const toggleCategory = (value: string) =>
        setHidden((current) =>
            current.includes(value)
                ? current.filter((item) => item !== value)
                : [...current, value],
        );

    // The last one stays ticked: there is always a filter to download.
    const toggleLevel = (value: string) =>
        setLevels((current) => {
            if (!current.includes(value)) {
                return [...current, value];
            }

            return current.length === 1
                ? current
                : current.filter((item) => item !== value);
        });

    const activeTheme =
        themes.find((item) => item.value === theme) ?? themes[0];
    const activeLevels = strictness.filter((item) =>
        levels.includes(item.value),
    );
    const previewLevel =
        strictness.find((item) => item.value === levels.at(-1)) ??
        activeLevels[0];

    if (!activeTheme || !previewLevel) {
        return null;
    }

    // Only the categories a ticked strictness can still toggle; picks for categories none of
    // them has are kept in state but dropped from the URL.
    const availableCategories = [
        ...new Map(
            activeLevels
                .flatMap((item) => categories[item.value] ?? [])
                .map((item) => [item.value, item]),
        ).values(),
    ];
    const off = hidden.filter((value) =>
        availableCategories.some((item) => item.value === value),
    );
    const levelSlugs = activeLevels.map((item) => item.value).join(',');
    const downloadUrl =
        `/filter/build/${buildSlug}?theme=${activeTheme.value}&strictness=${levelSlugs}` +
        (phase ? `&phase=${encodeURIComponent(phase)}` : '') +
        (off.length > 0 ? `&off=${encodeURIComponent(off.join(','))}` : '');

    return (
        <Panel
            section="filter"
            title="Loot filter"
            collapsible
            overflowVisible
            className={className}
            aside={
                <div className="flex flex-col max-lg:mt-3 lg:pt-1">
                    <p className="mb-6 text-[17px] leading-[1.45] text-[#d9cdbd]">
                        Highlights valuable drops by live prices, and the bases
                        and modifiers this build wants.
                    </p>
                    <div className="grid gap-x-8 gap-y-5 sm:max-lg:grid-cols-3">
                        <Field label="Theme">
                            <MenuSelect
                                label="Theme"
                                value={theme}
                                options={themes}
                                onChange={setTheme}
                            />
                        </Field>
                        <Field label="Strictness">
                            <MenuChecks
                                label="Strictness"
                                summary={
                                    activeLevels.length === 1
                                        ? previewLevel.label
                                        : `${activeLevels.length} levels`
                                }
                                options={strictness}
                                isOn={(value) => levels.includes(value)}
                                onToggle={toggleLevel}
                            />
                        </Field>
                        <Field label="Categories">
                            <MenuChecks
                                label="Categories"
                                summary={
                                    off.length === 0
                                        ? 'All shown'
                                        : `${off.length} hidden`
                                }
                                options={availableCategories}
                                isOn={(value) => !hidden.includes(value)}
                                onToggle={toggleCategory}
                            />
                        </Field>
                    </div>
                    <a
                        href={downloadUrl}
                        download
                        onClick={() =>
                            track('filter-download', {
                                theme: activeTheme.value,
                                strictness: levelSlugs,
                            })
                        }
                        className={buttonClass({
                            variant: 'primary',
                            size: 'tall',
                            className: 'mt-7',
                        })}
                    >
                        {activeLevels.length === 1
                            ? 'Download filter'
                            : `Download ${activeLevels.length} filters (ZIP)`}
                    </a>
                </div>
            }
        >
            {/* Real labels from the chosen NeverSink theme and the strictness ticked last. */}
            <FilterPreview
                theme={activeTheme.value}
                strictness={previewLevel.value}
                off={off}
            />
        </Panel>
    );
}

function Field({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="min-w-0">
            <p
                aria-hidden
                className="font-label text-[17px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase"
            >
                {label}
            </p>
            {children}
        </div>
    );
}
