import { Link } from '@inertiajs/react';
import { CONTACT_EMAIL, useAppName } from '@/components/brand';
import { LegalPage, LegalSection } from '@/components/legal-page';
import { contact } from '@/routes';

export default function Terms() {
    const appName = useAppName();

    return (
        <LegalPage backdrop title="Terms of Service" updated="2026-12-31">
            <LegalSection heading="The short version">
                <p>
                    {appName} is a free, fan-made tool offered as-is, run by me,
                    Vladislav Rajtmajer. Use it, enjoy it, don't abuse it. By
                    using it, you agree to the terms below.
                </p>
            </LegalSection>

            <LegalSection heading="No warranty">
                <p>
                    The tool is provided "as is," without any warranty. I do my
                    best to keep it accurate and online, but I can't guarantee
                    it's error-free or always available, and I'm not liable for
                    anything that comes from using it.
                </p>
            </LegalSection>

            <LegalSection heading="Not affiliated with Grinding Gear Games">
                <p>
                    {appName} is an independent community project. It is not
                    affiliated with, endorsed by, or sponsored by Grinding Gear
                    Games. Path of Exile 2 and all related assets are trademarks
                    of Grinding Gear Games, used here for identification only.
                </p>
            </LegalSection>

            <LegalSection heading="Fair use">
                <p>
                    Please don't try to break the site, overload it with
                    automated traffic, or use it for anything illegal. I may
                    suspend access if it's being abused.
                </p>
            </LegalSection>

            <LegalSection heading="Your content">
                <p>
                    The trees and builds you save stay yours - you just give me
                    permission to store them and show them to anyone with their
                    link. Keep the edit link safe: whoever has it can change or
                    delete the build.
                </p>
            </LegalSection>

            <LegalSection heading="Changes">
                <p>
                    These terms may change over time, and the tool itself may
                    change or shut down. I'll update the date above when the
                    terms change.
                </p>
            </LegalSection>

            <LegalSection heading="Governing law">
                <p>
                    These terms are governed by the laws of the Czech Republic.
                </p>
            </LegalSection>

            <LegalSection heading="Contact">
                <p>
                    Questions? Email me at{' '}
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
