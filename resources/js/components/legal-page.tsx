import { Head } from '@inertiajs/react';
import { DISPLAY, Eyebrow, Flourish } from '@/components/brand';
import scriptorium from '../../images/legal/scriptorium.webp';

/**
 * Shared chrome for the static document pages (privacy, terms, credits, what's new,
 * the patch-webhook dev docs) so they read as one set: same small-caps label,
 * Fontin title, pewter flourish, and prose rhythm. `backdrop` lays a dark
 * painted scriptorium behind the text, kept still while the page scrolls on
 * desktop and fading out before the footer. `eyebrow` defaults to "Legal", null
 * leaves it out; `updated` is the day the text last changed, as YYYY-MM-DD (dev docs carry none).
 * `intro` is a line under the title. `wide` gives pictures more room than prose needs.
 */
export function LegalPage({
    title,
    eyebrow = 'Legal',
    updated,
    intro,
    backdrop = false,
    wide = false,
    children,
}: {
    title: string;
    eyebrow?: string | null;
    updated?: string;
    intro?: string;
    backdrop?: boolean;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className="relative isolate">
            <Head title={title} />

            {backdrop && (
                <div
                    aria-hidden
                    className="legal-backdrop"
                    style={
                        {
                            '--legal-art': `url('${scriptorium}')`,
                        } as React.CSSProperties
                    }
                />
            )}

            <section
                className={`mx-auto px-4 py-16 sm:py-24 ${wide ? 'max-w-4xl' : 'max-w-2xl'}`}
            >
                <header className="text-center">
                    {eyebrow && <Eyebrow>{eyebrow}</Eyebrow>}
                    <h1
                        className="mt-3 text-[34px] leading-[1.1] text-paper sm:text-[44px]"
                        style={DISPLAY}
                    >
                        {title}
                    </h1>
                    {updated && (
                        <p className="mt-3 font-ui text-[13px] font-medium text-mist">
                            Last updated {longDate(updated)}
                        </p>
                    )}
                    {intro && (
                        <p className="mt-3 text-[17px] text-balance text-bone">
                            {intro}
                        </p>
                    )}
                    <Flourish className="mx-auto my-9 h-3 w-52 opacity-80" />
                </header>

                <div className="flex flex-col gap-8">{children}</div>
            </section>
        </div>
    );
}

/**
 * A YYYY-MM-DD day written out, e.g. "November 25, 2026". Formatted in UTC so
 * the server render and the browser agree.
 */
export function longDate(day: string): string {
    return new Date(day).toLocaleDateString('en-US', {
        timeZone: 'UTC',
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    });
}

/** One titled section of a legal document. */
export function LegalSection({
    heading,
    children,
}: {
    heading: string;
    children: React.ReactNode;
}) {
    return (
        <section className="flex flex-col gap-3">
            <h2 className="font-display text-[22px] leading-[1.2] text-paper">
                {heading}
            </h2>
            <div className="flex flex-col gap-3 font-body text-[17px] leading-[1.6] text-bone [&_strong]:font-normal [&_strong]:text-paper">
                {children}
            </div>
        </section>
    );
}
