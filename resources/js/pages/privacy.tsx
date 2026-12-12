import { CONTACT_EMAIL, useAppName } from '@/components/brand';
import { LegalPage, LegalSection } from '@/components/legal-page';

export default function Privacy() {
    const appName = useAppName();

    return (
        <LegalPage backdrop title="Privacy Policy" dated>
            <LegalSection heading="The short version">
                <p>
                    {appName} is a free, fan-made tool with no accounts. I
                    collect as little as possible, I don't sell your data, and I
                    don't run ads or third-party tracking - and my own analytics
                    never identifies you.
                </p>
            </LegalSection>

            <LegalSection heading="What I collect">
                <p>
                    <strong>Trees and builds you save.</strong> When you save a
                    passive tree or a build plan, I store what you put in it -
                    the build, its title and your notes - under its own link.
                    Anyone with that link can view it; only the secret edit link
                    can change or delete it. There are no accounts, so nothing
                    ties it to you.
                </p>
                <p>
                    <strong>Builds you import.</strong> When you paste a Path of
                    Building code or a pobb.in link, I process it to fill in a
                    new build plan. Nothing is stored until you save the plan.
                </p>
                <p>
                    <strong>Patch webhook.</strong> If you subscribe a URL to
                    the patch webhook, I store that URL and its signing secret
                    so I can notify it when a new patch ships.
                </p>
                <p>
                    <strong>Basic logs.</strong> My server keeps standard
                    request logs (such as your IP address and browser) to keep
                    the site secure and prevent abuse.
                </p>
                <p>
                    <strong>Error reports.</strong> When something breaks, the
                    error is sent to my own error tracker so I can fix it. These
                    reports leave out personal data such as your IP address.
                </p>
            </LegalSection>

            <LegalSection heading="Cookies">
                <p>
                    I only use the cookies needed to run the site. No
                    advertising or analytics cookies. Specifically: a session
                    cookie and a CSRF token to operate the site securely, plus
                    two small preference cookies that remember your theme and
                    sidebar choice.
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
                    actions - saving or unlocking a build, importing from Path
                    of Building, downloading a loot filter and following a link
                    to another site (only that site's name). It records that the
                    action happened, never what your build contains.
                </p>
            </LegalSection>

            <LegalSection heading="Who I share it with">
                <p>
                    I don't sell or rent your data. It's handled by the hosting
                    provider that runs the site for me. When you import a build
                    from a pobb.in link, I fetch that link to read the build.
                </p>
            </LegalSection>

            <LegalSection heading="Legal basis">
                <p>
                    Where the GDPR applies, I rely on my legitimate interest in
                    keeping the site secure and understanding, in aggregate, how
                    it's used. I don't process any of this for advertising, and
                    I don't sell it.
                </p>
            </LegalSection>

            <LegalSection heading="Your rights">
                <p>
                    You can delete a saved tree or build plan yourself with its
                    edit link. For anything else - say, a build whose edit link
                    you lost, or a webhook you want removed - email me and I'll
                    take care of it.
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
                    </a>
                    .
                </p>
            </LegalSection>
        </LegalPage>
    );
}
