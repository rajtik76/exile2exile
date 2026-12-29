import { Component } from 'react';
import type { ErrorInfo, ReactNode } from 'react';
import Button, { buttonClass } from '@/components/ui/button';
import { FormPage, FormText } from '@/components/ui/FormSheet';
import { reportError, ReportedPageContext } from '@/lib/errorReport';
import { cn } from '@/lib/utils';

interface ErrorBoundaryProps {
    /** What it holds, as the error report names it. */
    part: string;
    /** Drawn in place of the children once they fail; `retry` draws them again. */
    fallback: (retry: () => void) => ReactNode;
    /** What the children are drawn from: a new value draws them again. */
    resetKey?: unknown;
    children: ReactNode;
}

interface ErrorBoundaryState {
    failed: boolean;
    resetKey: unknown;
}

/**
 * Keeps an error thrown while its children are drawn from taking the rest of the page
 * down, and reports it. The server render knows no boundaries: there the whole page is
 * left for the browser to draw.
 */
export default class ErrorBoundary extends Component<
    ErrorBoundaryProps,
    ErrorBoundaryState
> {
    static contextType = ReportedPageContext;

    declare context: React.ContextType<typeof ReportedPageContext>;

    state: ErrorBoundaryState = {
        failed: false,
        resetKey: this.props.resetKey,
    };

    static getDerivedStateFromError(): Partial<ErrorBoundaryState> {
        return { failed: true };
    }

    static getDerivedStateFromProps(
        { resetKey }: ErrorBoundaryProps,
        state: ErrorBoundaryState,
    ): Partial<ErrorBoundaryState> | null {
        return resetKey === state.resetKey ? null : { failed: false, resetKey };
    }

    componentDidCatch(error: unknown, { componentStack }: ErrorInfo): void {
        reportError(this.context, this.props.part, error, componentStack);
    }

    retry = (): void => this.setState({ failed: false });

    render(): ReactNode {
        return this.state.failed
            ? this.props.fallback(this.retry)
            : this.props.children;
    }
}

/** One part of a page: a short message stands in its place once it fails. */
export function PartBoundary({
    part,
    resetKey,
    className,
    action,
    children,
}: {
    /** What the reader calls it, after "The": "passive tree". */
    part: string;
    resetKey?: unknown;
    /** For the message, to take the place of what failed. */
    className?: string;
    /** A way out beside the retry. */
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <ErrorBoundary
            part={part}
            resetKey={resetKey}
            fallback={(retry) => (
                <div
                    role="alert"
                    className={cn(
                        'notice notice-bad flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-[17px]',
                        className,
                    )}
                >
                    <p>
                        The {part} could not be drawn. The error has been sent
                        to me. Try again, or reload the page.
                    </p>
                    <Button size="sm" onClick={retry}>
                        Try again
                    </Button>
                    {action}
                </div>
            )}
        >
            {children}
        </ErrorBoundary>
    );
}

/** The last resort, around a whole page: a message and a reload instead of an empty window. */
export function PageBoundary({
    resetKey,
    children,
}: {
    resetKey?: unknown;
    children: ReactNode;
}) {
    return (
        <ErrorBoundary
            part="page"
            resetKey={resetKey}
            fallback={() => <PageProblem />}
        >
            {children}
        </ErrorBoundary>
    );
}

/** The same around the layout, whose dark background is gone with it. */
export function LayoutBoundary({ children }: { children: ReactNode }) {
    return (
        <ErrorBoundary
            part="layout"
            fallback={() => (
                <div className="min-h-screen bg-ink text-paper">
                    <PageProblem />
                </div>
            )}
        >
            {children}
        </ErrorBoundary>
    );
}

function PageProblem() {
    return (
        <FormPage
            title="This page could not be drawn"
            footer={
                <>
                    <Button
                        variant="primary"
                        size="tall"
                        onClick={() => window.location.reload()}
                    >
                        Reload the page
                    </Button>
                    {/* A full load: what broke may be what a visit would keep. */}
                    <a
                        href="/"
                        className={buttonClass({
                            size: 'tall',
                            className: 'px-1',
                        })}
                    >
                        Back to the start
                    </a>
                </>
            }
        >
            <div role="alert">
                <FormText>
                    Something in it broke, and the error has been sent to me.
                    Reload the page to try again.
                </FormText>
            </div>
        </FormPage>
    );
}
