import type { ReactNode } from 'react';
import { LABEL } from '@/components/passive-tree/chrome';

/** A page that is one framed message: an emblem and a heading over its content. */
export default function StandaloneCard({
    emblem = null,
    eyebrow,
    title,
    children,
}: {
    /** Picture beside the heading, e.g. the class portrait. */
    emblem?: ReactNode;
    eyebrow: ReactNode;
    title: string;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto max-w-xl px-4 pt-[clamp(3rem,14vh,9rem)] pb-28 font-display">
            <div className="dialog bg-ink px-5 py-6 sm:px-8 sm:py-8">
                <header className="flex items-center gap-4">
                    {emblem}
                    <div className="min-w-0">
                        <p className={LABEL}>{eyebrow}</p>
                        <h1 className="mt-0.5 text-[34px] leading-[1.15] break-words text-paper">
                            {title}
                        </h1>
                    </div>
                </header>
                {children}
            </div>
        </div>
    );
}
