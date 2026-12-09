import { CONTACT_EMAIL, useAppName } from '@/components/brand';
import { LegalPage, LegalSection } from '@/components/legal-page';

export default function Privacy() {
    const appName = useAppName();

    return (
        <LegalPage backdrop title="Privacy Policy" dated>
            <LegalSection heading="The short version">
                <p>
                    {appName} is a free, fan-made tool. I collect as little as
                    possible, I don't sell your data, and I don't run ads or
                    third-party tracking - and my own analytics never identifies
                    you.
                </p>
            </LegalSection>

            <LegalSection heading="What I collect">
                <p>
                    <strong>Builds you import.</strong> When you paste a Path of
                    Building code or a build link, I process it to generate the
                    comparison. You don't need an account to do this.
                </p>
                <p>
                    <strong>Account details.</strong> If you choose to create an
                    account, I store your email address and a hashed password.
                    That's it.
                </p>
                <p>
                    <strong>Basic logs.</strong> My server keeps standard
                    request logs (such as your IP address and browser) to keep
                    the site secure and prevent abuse.
                </p>
            </LegalSection>

            <LegalSection heading="Cookies">
                <p>
                    I only use the cookies needed to run the site and keep you
                    signed in. No advertising or analytics cookies.
                    Specifically: a session cookie and a CSRF token to operate
                    the site securely, plus two small preference cookies that
                    remember your theme and sidebar choice.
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
                    dropped from the recorded addresses.
                </p>
            </LegalSection>

            <LegalSection heading="Who I share it with">
                <p>
                    I don't sell or rent your data. It's handled by the hosting
                    provider that runs the site for me. When you import a build
                    from a link, I fetch that URL to read the build.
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
                    You can access, export, or delete your data at any time. If
                    you have an account, you can delete it from your settings.
                    For anything else, reach out and I'll take care of it.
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
