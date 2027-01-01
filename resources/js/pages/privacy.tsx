import { Link } from '@inertiajs/react';
import { CONTACT_EMAIL, useAppName } from '@/components/brand';
import { LegalPage, LegalSection } from '@/components/legal-page';
import { contact } from '@/routes';

export default function Privacy() {
    const appName = useAppName();

    return (
        <LegalPage backdrop title="Privacy Policy" updated="2026-12-31">
            <LegalSection heading="The short version">
                <p>
                    {appName} is a free, fan-made tool with no accounts. I
                    collect as little as possible, I don't sell your data, and I
                    don't run ads or third-party tracking - and my own analytics
                    never identifies you.
                </p>
            </LegalSection>

            <LegalSection heading="Who runs this site">
                <p>
                    I do: Vladislav Rajtmajer, a developer from the Czech
                    Republic. I'm the one responsible for your data here (the
                    controller, in GDPR terms), and you can reach me at{' '}
                    <a href={`mailto:${CONTACT_EMAIL}`} className="link">
                        {CONTACT_EMAIL}
                    </a>
                    .
                </p>
            </LegalSection>

            <LegalSection heading="What I collect">
                <p>
                    <strong>Trees and builds you save.</strong> When you save a
                    passive tree or a build plan, I store what you put in it -
                    the build, its title and your notes - under its own link.
                    Anyone with that link can view it; only the secret edit link
                    can change or delete it. I also keep the dates it was
                    created, last changed and last opened. There are no
                    accounts, so nothing ties it to you unless you write it in.
                </p>
                <p>
                    <strong>Builds you import.</strong> When you paste a Path of
                    Building code or a pobb.in link, I process it to fill in a
                    new build plan. Once you save the plan, I store the code
                    with it, so I can fill in what the import missed and look
                    into problems with the build. The code can hold more than
                    the site shows, such as your notes in Path of Building. I
                    never show it to anyone, and it is deleted with the build.
                    If you don't save the plan, the code is gone after a week.
                </p>
                <p>
                    <strong>Builds you export.</strong> When you export a build
                    or a tree to Path of Building, my server makes the code from
                    what is on your screen, unsaved changes too. It does not
                    save the build.
                </p>
                <p>
                    <strong>Patch webhook.</strong> If you subscribe a URL to
                    the patch webhook, I store that URL and its signing secret
                    so I can notify it when a new patch ships.
                </p>
                <p>
                    <strong>Messages you send me.</strong> When you use the
                    contact form, I get your message and, if you fill them in,
                    your email address and the link to where a bug happened. I
                    use them only to deal with your message and to reply. The
                    message waits encrypted in a queue on my server until it is
                    sent to my mailbox.
                </p>
                <p>
                    <strong>Basic logs.</strong> My server keeps standard
                    request logs (such as your IP address and browser) to keep
                    the site secure and prevent abuse.
                </p>
                <p>
                    <strong>Error reports.</strong> When something breaks, on my
                    server or in your browser while it draws a page, the error
                    is sent to my own error tracker so I can fix it. A report
                    from your browser says which page and which part of it
                    failed, on which game patch, and the browser you use. These
                    reports leave out personal data such as your IP address.
                </p>
            </LegalSection>

            <LegalSection heading="Cookies and browser storage">
                <p>
                    I only use the cookies needed to run the site. No
                    advertising or analytics cookies. Specifically: a session
                    cookie and a CSRF token to operate the site securely, plus a
                    small cookie that holds the light or dark appearance
                    setting.
                </p>
                <p>
                    The planners also save your work in progress in your
                    browser's local storage, so a refresh doesn't lose it, and
                    the appearance setting and the tooltip size you pick are
                    kept there too. The drafts stay on your device until you
                    save or export the build or tree. The one exception is a
                    draft from before I changed how builds are stored: when you
                    open it, my server converts it to the current form and sends
                    it back, without storing it. Once you close the notice about
                    a new feature, that is remembered there as well, so the
                    notice doesn't come back. Clearing the site's data in your
                    browser removes all of it.
                </p>
            </LegalSection>

            <LegalSection heading="Analytics">
                <p>
                    I run Umami, a privacy-friendly analytics tool, on my own
                    server - no third party, no cookies. It counts page views
                    and rough visitor numbers to see what's used, along with the
                    page you came from, your browser, operating system, device
                    type, screen size, language and approximate location
                    (country and city, looked up from your IP address). Your IP
                    address itself is never stored: it's turned into a salted
                    hash that changes every month and can't be reversed, so
                    visits can't be traced back to you. Query strings are
                    dropped from the recorded addresses. It also counts a few
                    actions - saving, unlocking or deleting a build or a tree,
                    importing from or exporting to Path of Building, downloading
                    a loot filter and following a link to another site (only
                    that site's name). It records that the action happened,
                    never what your build contains.
                </p>
            </LegalSection>

            <LegalSection heading="How long I keep it">
                <p>
                    <strong>Saved trees and builds</strong> stay until someone
                    with the edit link deletes them, or you ask me to.
                </p>
                <p>
                    <strong>Webhook subscriptions</strong> stay until you
                    unsubscribe. Ones that were never verified are removed after
                    7 days, and verified ones after five failed deliveries in a
                    row.
                </p>
                <p>
                    <strong>Messages from the contact form</strong> leave my
                    server once they are sent; one that cannot be delivered is
                    kept there for up to 30 days. Resend keeps the sent email
                    for 30 days. In my mailbox I delete them within 12 months of
                    the last message.
                </p>
                <p>
                    <strong>Request logs</strong> are limited by size, not by
                    date: new entries overwrite the oldest, usually within days,
                    and every update of the site clears them. The site's own log
                    of what went wrong is kept for 30 days.
                </p>
                <p>
                    <strong>Analytics</strong> are deleted after 12 months.
                </p>
                <p>
                    <strong>Error reports</strong> have no fixed end date, but
                    the number I store is capped, so old ones make room for new
                    ones.
                </p>
                <p>
                    <strong>Backups.</strong> The database is backed up every
                    day and each backup is kept for up to 90 days, so something
                    you delete can remain in a backup for that long. Before an
                    update that changes the database, I also keep a copy of it
                    on the server, for up to 30 days.
                </p>
            </LegalSection>

            <LegalSection heading="Who I share it with">
                <p>
                    I don't sell or rent your data. Leaseweb hosts the server,
                    in Amsterdam, and Cloudflare stores the database backups, in
                    the EU. When you import a build from a pobb.in link, my
                    server fetches that link to read the build.
                </p>
                <p>
                    A message from the contact form goes through three more
                    services: Resend (Plus Five Five, Inc., USA) sends it,
                    Cloudflare (USA) forwards it and Google (Gmail) holds my
                    mailbox. They may process it in the USA. The transfer is
                    covered by the standard contractual clauses approved by the
                    European Commission and by certification under the EU-U.S.
                    Data Privacy Framework.
                </p>
            </LegalSection>

            <LegalSection heading="Legal basis">
                <p>
                    Where the GDPR applies, I store the trees, builds and
                    webhooks you save because that's the service you asked for.
                    For messages, logs, error reports, backups and analytics I
                    rely on my legitimate interest in answering you, in keeping
                    the site secure and working, and in understanding, in
                    aggregate, how it's used. I don't process any of this for
                    advertising, and I don't sell it.
                </p>
            </LegalSection>

            <LegalSection heading="Your rights">
                <p>
                    You can delete a saved tree or build plan yourself with its
                    edit link. For anything else - say, a build whose edit link
                    you lost, or a webhook you want removed - email me and I'll
                    take care of it.
                </p>
                <p>
                    Under the GDPR you can also ask me for a copy of your data,
                    have it corrected, erased, restricted or moved elsewhere,
                    and object to processing based on my legitimate interest.
                    With no accounts, I may need the link to your build to find
                    it.
                </p>
                <p>
                    If you think I'm handling your data wrong, you can complain
                    to the data protection authority where you live. In the
                    Czech Republic that's the{' '}
                    <a
                        href="https://uoou.gov.cz"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        Office for Personal Data Protection
                    </a>
                    .
                </p>
            </LegalSection>

            <LegalSection heading="Changes">
                <p>
                    If this policy changes, I'll update the date above.
                    Continued use of the tool means you're okay with the current
                    version.
                </p>
            </LegalSection>

            <LegalSection heading="Contact">
                <p>
                    Questions about your privacy? Email me at{' '}
                    <a href={`mailto:${CONTACT_EMAIL}`} className="link">
                        {CONTACT_EMAIL}
                    </a>{' '}
                    or use the{' '}
                    <Link href={contact.url()} className="link">
                        contact form
                    </Link>
                    .
                </p>
            </LegalSection>
        </LegalPage>
    );
}
