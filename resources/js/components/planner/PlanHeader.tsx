import type { ReactNode, Ref } from 'react';
import { PartBoundary } from '@/components/ErrorBoundary';
import Excerpt from '@/components/planner/Excerpt';
import MarkdownField from '@/components/planner/MarkdownField';
import RichText from '@/components/planner/RichText';
import { ascendancyTint } from '@/lib/ascendancyTint';
import { cn } from '@/lib/utils';

/** A name is anything up to 120 characters: the longer it is, the smaller it is set. */
function nameSize(name: string): string {
    if (name.length <= 26) {
        return 'text-[35px] sm:text-[46px] lg:text-[50px] xl:text-[58px]';
    }

    return name.length <= 52
        ? 'text-[31px] sm:text-[38px] xl:text-[46px]'
        : 'text-[25px] sm:text-[30px] xl:text-[34px]';
}

/** After the size, which would reset it. */
const LEADING = 'leading-[1.12]';

const NAME =
    'font-display text-[#fbe6cb] [text-shadow:0_2px_14px_#05080c] [overflow-wrap:anywhere]';

/**
 * The top of a build, over the picture of its class ({@link PortraitBackdrop}): its name,
 * whose it is and what it is about, a long description folded to its first lines. The editor
 * writes it in its place under the name.
 */
export default function PlanHeader({
    eyebrow,
    className,
    ascendancyName,
    name,
    description,
    onDescriptionChange,
    descriptionError,
    actions,
    tools,
    children,
}: {
    eyebrow: string;
    className: string | null;
    ascendancyName: string | null;
    /** The heading or, in the editor, its field ({@link PlanName}, {@link PlanNameField}). */
    name: ReactNode;
    description: string;
    /** Takes the edited description; read-only without it. */
    onDescriptionChange?: (description: string) => void;
    descriptionError?: string;
    actions?: ReactNode;
    /** A quiet row under the actions. */
    tools?: ReactNode;
    /** What goes right under the header. */
    children?: ReactNode;
}) {
    return (
        <>
            <header className="pt-[194px] pb-2 lg:min-h-[424px] lg:pt-8">
                <p className="font-label text-[16px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase lg:text-[20px]">
                    {eyebrow}
                </p>
                <div className="mt-3 lg:mt-4 lg:max-w-[min(640px,48vw)]">
                    {name}
                </div>
                {className && (
                    <p className="mt-2 font-display text-[20px] leading-tight text-bone lg:mt-3 lg:text-[24px]">
                        {className}
                        {ascendancyName && (
                            <>
                                <span className="px-2 text-pewter-700">/</span>
                                <span
                                    className="text-ember-300"
                                    style={{
                                        color: ascendancyTint(ascendancyName),
                                    }}
                                >
                                    {ascendancyName}
                                </span>
                            </>
                        )}
                    </p>
                )}
                {(onDescriptionChange || description.trim() !== '') && (
                    <div className="mt-4 text-[17px] leading-normal text-[#d9cdbd] lg:mt-5 lg:max-w-[min(590px,42vw)] lg:text-[18px]">
                        <PartBoundary
                            part="build description"
                            resetKey={description}
                        >
                            {onDescriptionChange ? (
                                <MarkdownField
                                    name="description"
                                    value={description}
                                    onChange={onDescriptionChange}
                                    placeholder="What is this build about? Playstyle, goals, who it's for…"
                                    maxLength={20000}
                                    error={descriptionError}
                                    excerpt
                                />
                            ) : (
                                <div className="refs-plain">
                                    <Excerpt>
                                        <RichText text={description} />
                                    </Excerpt>
                                </div>
                            )}
                        </PartBoundary>
                    </div>
                )}
                {actions && (
                    <div className="mt-5 flex flex-wrap gap-3 lg:mt-6 lg:max-w-[min(640px,48vw)]">
                        {actions}
                    </div>
                )}
                {tools}
            </header>

            {children}
        </>
    );
}

export function PlanName({ children }: { children: string }) {
    return (
        <h1 className={cn(NAME, nameSize(children), LEADING)}>{children}</h1>
    );
}

/** The name as it will read, typed right in its place; it wraps as the heading does. */
export function PlanNameField({
    ref,
    value,
    onChange,
    error,
}: {
    ref?: Ref<HTMLTextAreaElement>;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const text = cn(NAME, nameSize(value), LEADING, 'col-start-1 row-start-1');

    return (
        <>
            <div className="grid border-b border-transparent pb-1 transition-colors duration-[120ms] focus-within:border-ember-500 hover:border-pewter-500">
                {/* The name again, unseen: it gives the field its height. */}
                <span
                    aria-hidden
                    className={cn(text, 'invisible whitespace-pre-wrap')}
                >
                    {value || ' '}{' '}
                </span>
                <textarea
                    ref={ref}
                    aria-label="Build name"
                    rows={1}
                    value={value}
                    placeholder="Name your build…"
                    maxLength={120}
                    // One line of text on however many it takes.
                    onChange={(event) =>
                        onChange(event.target.value.replace(/\s*\n\s*/g, ' '))
                    }
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                        }
                    }}
                    className={cn(
                        text,
                        'w-full resize-none overflow-hidden bg-transparent outline-none placeholder:text-mist',
                    )}
                />
            </div>
            {error && (
                <p className="pl-text-sm mt-1 text-[var(--pl-danger-lit)]">
                    {error}
                </p>
            )}
        </>
    );
}
