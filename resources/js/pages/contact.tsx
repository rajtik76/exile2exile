import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Fold from '@/components/planner/Fold';
import PlanHeader, { PlanName } from '@/components/planner/PlanHeader';
import PortraitBackdrop from '@/components/planner/PortraitBackdrop';
import { Panel } from '@/components/planner/ui/Panel';
import Button, { SegmentedControl } from '@/components/ui/button';
import { TextArea, TextField } from '@/components/ui/field';
import { FormError } from '@/components/ui/FormSheet';
import { useHydrated } from '@/hooks/use-hydrated';
import { classPortraitUrl, useClassCatalog } from '@/lib/classCatalog';
import { store } from '@/routes/contact';

const MAX_LENGTH = 5000;

type Topic = 'bug' | 'message';

const TOPICS: { value: Topic; label: React.ReactNode }[] = [
    {
        value: 'bug',
        label: <span className="normal-case">Report a bug</span>,
    },
    {
        value: 'message',
        label: <span className="normal-case">Something else</span>,
    },
];

/** Reports a bug or writes to the author, on a page set as a build is. What was typed stays in the form until the message is accepted. */
export default function Contact() {
    const form = useForm({
        topic: 'bug' as Topic,
        message: '',
        link: '',
        email: '',
        contact_reference: '',
    });
    const [isSent, setIsSent] = useState(false);
    const [failed, setFailed] = useState(false);
    // Until then the browser would submit the form itself.
    const hydrated = useHydrated();
    const { errors } = form;
    const { classes } = useClassCatalog();
    // The one from the landing page.
    const portrait = classes && classPortraitUrl(classes, 'Ranger', 'Deadeye');
    const isBug = form.data.topic === 'bug';

    function submit(event: FormEvent): void {
        event.preventDefault();
        setFailed(false);

        // A link typed before switching away from a bug is hidden, so it is not sent.
        form.transform((data) => ({
            ...data,
            link: data.topic === 'bug' ? data.link : '',
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setIsSent(true);
            },
            onHttpException: () => {
                setFailed(true);

                return false;
            },
            onNetworkError: () => {
                setFailed(true);

                return false;
            },
        });
    }

    return (
        <div className="relative page-width pt-8 pb-28">
            <Head title="Bug reports and contact" />
            <PortraitBackdrop portrait={portrait} />

            <div className="planner-reading relative z-10">
                <PlanHeader
                    eyebrow="Contact"
                    className={null}
                    ascendancyName={null}
                    name={<PlanName>Bug reports and contact</PlanName>}
                    description="Something broken, a question or an idea? Write to me. I make this site alone, so every message comes straight to me."
                />

                <Panel
                    title="Your message"
                    className="max-lg:mt-8"
                    overflowVisible
                    aside={<Tips />}
                >
                    {isSent ? (
                        <div role="status" className="py-10 font-display">
                            <p className="text-[26px] leading-tight text-paper">
                                Thanks, it is on its way to me.
                            </p>
                            <p className="mt-2 text-[18px] text-bone">
                                If you left an email address, I can write back.
                            </p>
                            <Button
                                variant="outline"
                                size="tall"
                                className="mt-6"
                                onClick={() => setIsSent(false)}
                            >
                                Write another one
                            </Button>
                        </div>
                    ) : (
                        <form
                            onSubmit={submit}
                            noValidate
                            className="flex flex-col gap-6 font-display text-[18px] lg:max-w-none"
                        >
                            <SegmentedControl
                                options={TOPICS}
                                value={form.data.topic}
                                onChange={(topic) =>
                                    form.setData('topic', topic)
                                }
                                className="self-center"
                            />
                            <div>
                                <label htmlFor="message" className="text-paper">
                                    {isBug ? 'What went wrong?' : 'Message'}
                                </label>
                                <TextArea
                                    id="message"
                                    name="message"
                                    rows={8}
                                    maxLength={MAX_LENGTH}
                                    className="mt-2"
                                    value={form.data.message}
                                    onChange={(event) =>
                                        form.setData(
                                            'message',
                                            event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(errors.message)}
                                />
                                {errors.message && (
                                    <FormError>{errors.message}</FormError>
                                )}
                            </div>
                            {isBug && (
                                <div>
                                    <label
                                        htmlFor="link"
                                        className="text-paper"
                                    >
                                        Where did it happen?{' '}
                                        <span className="text-mist">
                                            (optional, a link to the build, tree
                                            or page)
                                        </span>
                                    </label>
                                    <TextField
                                        id="link"
                                        name="link"
                                        autoComplete="off"
                                        spellCheck={false}
                                        maxLength={500}
                                        className="mt-1"
                                        invalid={Boolean(errors.link)}
                                        value={form.data.link}
                                        onChange={(event) =>
                                            form.setData(
                                                'link',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    {errors.link && (
                                        <FormError>{errors.link}</FormError>
                                    )}
                                </div>
                            )}
                            <div>
                                <label htmlFor="email" className="text-paper">
                                    Your email{' '}
                                    <span className="text-mist">
                                        (optional, only for a reply)
                                    </span>
                                </label>
                                <TextField
                                    id="email"
                                    name="email"
                                    type="email"
                                    autoComplete="email"
                                    maxLength={254}
                                    className="mt-1"
                                    invalid={Boolean(errors.email)}
                                    value={form.data.email}
                                    onChange={(event) =>
                                        form.setData(
                                            'email',
                                            event.target.value,
                                        )
                                    }
                                />
                                {errors.email && (
                                    <FormError>{errors.email}</FormError>
                                )}
                            </div>
                            {/* For robots only: people neither see it nor reach it by keyboard. */}
                            <div
                                aria-hidden
                                className="absolute -left-[9999px]"
                            >
                                <input
                                    type="text"
                                    name="contact_reference"
                                    tabIndex={-1}
                                    autoComplete="off"
                                    value={form.data.contact_reference}
                                    onChange={(event) =>
                                        form.setData(
                                            'contact_reference',
                                            event.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div>
                                <Button
                                    type="submit"
                                    variant="primary"
                                    size="tall"
                                    disabled={!hydrated || form.processing}
                                >
                                    {form.processing
                                        ? 'Sending…'
                                        : isBug
                                          ? 'Send report'
                                          : 'Send message'}
                                </Button>
                                {(failed || errors.contact_reference) && (
                                    <FormError>
                                        The message could not be sent. Please
                                        try again.
                                    </FormError>
                                )}
                            </div>
                        </form>
                    )}
                </Panel>
            </div>
        </div>
    );
}

/** What stands beside the form, as the notes beside a build's section. */
function Tips() {
    return (
        <>
            <Fold title="What helps me" lead hint="For a bug report">
                <ul className="flex list-disc flex-col gap-2 pl-5 text-[17px] leading-snug text-bone marker:text-ember-500">
                    <li>What you did, and what happened instead</li>
                    <li>The link to your build or tree</li>
                    <li>If it came from Path of Building, the code or link</li>
                </ul>
            </Fold>
            <Fold title="Prefer GitHub?" hint="Open an issue">
                <p className="text-[17px] leading-snug text-bone">
                    You can{' '}
                    <a
                        href="https://github.com/rajtik76/exile2exile/issues"
                        target="_blank"
                        rel="noopener noreferrer"
                        className="link"
                    >
                        open an issue
                    </a>{' '}
                    there. It is public, unlike this form.
                </p>
            </Fold>
        </>
    );
}
