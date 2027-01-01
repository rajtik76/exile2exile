import { Link, router, usePage } from '@inertiajs/react';
import { ArrowUpRight, ChevronDown } from 'lucide-react';
import { Fragment, useEffect, useMemo, useState } from 'react';
import { Logo, PAGE_BG } from '@/components/brand';
import { PageBoundary } from '@/components/ErrorBoundary';
import { BAR_GUTTER, ICON_STROKE } from '@/components/passive-tree/chrome';
import { PatchStatusWidget } from '@/components/patch-status';
import { useDismiss } from '@/hooks/use-dismiss';
import { reportedPage, ReportedPageContext } from '@/lib/errorReport';
import { atlas, contact, home, news } from '@/routes';
import planner from '@/routes/planner';
import makerWordmark from '../../images/brand/rajtmajer-wordmark-white.svg';
import darkTile from '../../images/landing/dark-tile.webp';

/**
 * Shared chrome for every public page: a dark masthead over a pewter rule and a
 * void footer wrap the landing, the planners and the build viewer, so the whole
 * thing reads as one hand - "Exile to Exile", one player to another.
 */
export default function PublicLayout({
    children,
}: {
    children: React.ReactNode;
}) {
    const landing = useIsLanding();
    const capped = !useIsFullWindow();
    const page = usePage();
    const reported = useMemo(() => reportedPage(page), [page]);

    return (
        <div
            className="flex min-h-screen flex-col overflow-x-clip font-body text-paper"
            style={{ background: PAGE_BG }}
        >
            <TopBar landing={landing} capped={capped} />
            <main className="flex-1">
                <ReportedPageContext value={reported}>
                    {/* Another page is drawn afresh. */}
                    <PageBoundary
                        resetKey={`${reported.component} ${reported.path}`}
                    >
                        {children}
                    </PageBoundary>
                </ReportedPageContext>
            </main>
            <Footer capped={capped} />
        </div>
    );
}

/**
 * True on the landing page: the only one with the painted texture behind the
 * masthead and its own copper button in the hero.
 */
function useIsLanding(): boolean {
    return usePage().url.split(/[?#]/)[0] === home.url();
}

/**
 * True on pages whose content spans the whole window (the passive tree canvas).
 * On every other page the masthead and footer keep to the width of the content.
 */
function useIsFullWindow(): boolean {
    return ['atlas', 'tree', 'tree/shared'].includes(usePage().component);
}

/** Caps the ground of the masthead and the footer at the page's width and fades its edges beyond. */
const WIDTH_CAP =
    'mx-auto w-full max-w-[1440px] min-[1441px]:[mask-image:linear-gradient(90deg,transparent,black_2.5%,black_97.5%,transparent)]';

/** The tool/section links shared by the desktop nav and the mobile menu. */
const NAV_LINKS: {
    href: string;
    label: string;
    pages: RegExp;
    isBeta?: boolean;
}[] = [
    { href: '/tree', label: 'Tree', pages: /^\/(tree|t)(\/|$)/ },
    {
        href: atlas.url(),
        label: 'Atlas',
        pages: /^\/atlas-tree$/,
        isBeta: true,
    },
    {
        href: planner.create.url(),
        label: 'Builds',
        pages: /^\/build-planner(\/|$)/,
    },
    { href: '/patch-webhook', label: 'Patches', pages: /^\/patch-webhook$/ },
];

/** Tells the link of the section the visitor is in. */
function useIsCurrent(): (pages: RegExp) => boolean {
    const path = usePage().url.split(/[?#]/)[0];

    return (pages) => pages.test(path);
}

/** The public repositories behind the project, listed in the GitHub menu. */
const GITHUB_LINKS: { href: string; label: string; kind: string }[] = [
    {
        href: 'https://github.com/rajtik76/exile2exile',
        label: 'Exile to Exile',
        kind: 'This whole site',
    },
    {
        href: 'https://github.com/rajtik76/poe2-toolkit',
        label: 'poe2-toolkit',
        kind: 'Passive-tree packages, also on npm',
    },
];

/** The public repositories as rows of a menu: each by name, over what it is. */
function RepositoryLinks({
    className,
    onFollow,
}: {
    className: string;
    onFollow: () => void;
}) {
    return GITHUB_LINKS.map((link) => (
        <a
            key={link.href}
            href={link.href}
            target="_blank"
            rel="noreferrer"
            onClick={onFollow}
            className={`group flex items-center gap-3.5 py-[11px] text-paper outline-none not-first:border-t not-first:border-pewter-900 hover:bg-linear-to-r hover:from-transparent hover:via-[#33200f]/70 hover:to-[#4a2c12]/80 hover:text-ember-400 focus-visible:bg-linear-to-r focus-visible:from-transparent focus-visible:via-[#33200f]/70 focus-visible:to-[#4a2c12]/80 focus-visible:text-ember-400 ${className}`}
        >
            <span className="flex-1">
                <span className="block text-[19px] leading-[1.2]">
                    {link.label}
                </span>
                <span className="mt-0.5 block text-[15px] leading-snug text-mist group-hover:text-[#d3a982] group-focus-visible:text-[#d3a982]">
                    {link.kind}
                </span>
            </span>
            <ArrowUpRight
                size={16}
                strokeWidth={ICON_STROKE}
                aria-hidden="true"
                className="shrink-0 opacity-80"
            />
        </a>
    ));
}

/** Desktop "GitHub" nav entry: a button over a menu of the public repositories. */
function GitHubMenu() {
    const [open, setOpen] = useState(false);
    const rootRef = useDismiss<HTMLDivElement>(open, () => setOpen(false));

    return (
        <div ref={rootRef} className="relative flex self-stretch">
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                aria-expanded={open}
                className="flex cursor-pointer items-center gap-[0.35em] transition-colors duration-[120ms] hover:text-ember-300 aria-expanded:text-ember-300"
            >
                GitHub
                <ChevronDown
                    aria-hidden
                    strokeWidth={2.5}
                    className={`size-4 text-ember-400 transition-transform duration-200 ${open ? 'rotate-180' : ''}`}
                />
            </button>

            {open && (
                <div className="sheet absolute top-full right-0 mt-2 w-[340px] py-1.5">
                    <RepositoryLinks
                        className="px-[18px]"
                        onFollow={() => setOpen(false)}
                    />
                </div>
            )}
        </div>
    );
}

/** Three-line hamburger / X toggle for the mobile menu. */
function MenuToggle({ open, onClick }: { open: boolean; onClick: () => void }) {
    const bar =
        'absolute left-1 h-px w-5 bg-current transition-transform duration-200';

    return (
        <button
            type="button"
            onClick={onClick}
            aria-label="Toggle menu"
            aria-expanded={open}
            className="relative ml-auto inline-flex size-9 items-center justify-center text-paper transition-colors duration-[120ms] hover:text-ember-300 sm:hidden"
        >
            <span className="relative block size-5">
                <span
                    className={`${bar} ${open ? 'top-1/2 rotate-45' : 'top-[5px]'}`}
                />
                <span
                    className={`${bar} top-1/2 ${open ? 'opacity-0' : 'opacity-100'}`}
                />
                <span
                    className={`${bar} ${open ? 'top-1/2 -rotate-45' : 'bottom-[5px]'}`}
                />
            </span>
        </button>
    );
}

/** Marks a section of the menu that is still being tried out. */
function BetaBadge({ className }: { className: string }) {
    return (
        <span
            className={`rounded-[3px] bg-ember-500 font-ui leading-none font-bold tracking-[0.05em] text-white ${className}`}
        >
            BETA
        </span>
    );
}

/** Hairline between two masthead nav entries. */
function NavDivider() {
    return (
        <span
            aria-hidden
            className="h-5 w-px bg-linear-to-b from-transparent via-[#82776c] to-transparent"
        />
    );
}

/** The pewter rule: a 2px metal line that fades out at both ends. */
function PewterRule({ className = '' }: { className?: string }) {
    return <div aria-hidden className={`h-0.5 rule-pewter ${className}`} />;
}

function TopBar({ landing, capped }: { landing: boolean; capped: boolean }) {
    const [menuOpen, setMenuOpen] = useState(false);
    const closeMenu = () => setMenuOpen(false);
    const rootRef = useDismiss<HTMLElement>(menuOpen, closeMenu);
    const isCurrent = useIsCurrent();

    // Close the mobile menu whenever a navigation starts (link followed).
    useEffect(() => router.on('start', () => setMenuOpen(false)), []);

    return (
        <header
            ref={rootRef}
            // An open menu goes over the notch of the page (z-41) too.
            className={`relative z-40 font-display text-paper has-[[aria-expanded=true]]:z-[42] ${capped ? 'mx-auto w-full max-w-[1440px]' : ''}`}
        >
            {/* A layer of its own: a mask on the header would cut its menus off. */}
            <div
                aria-hidden
                className={`absolute inset-0 -z-10 ${capped ? WIDTH_CAP : ''}`}
                style={{
                    background: landing
                        ? `linear-gradient(90deg, #060a0fbd, #0d1722c4), url('${darkTile}')`
                        : 'linear-gradient(90deg, #060a0f, #0d1722)',
                }}
            />
            <div
                className={`flex min-h-[var(--masthead-h)] items-center gap-4 ${capped ? 'page-width' : BAR_GUTTER}`}
            >
                <Link
                    href="/"
                    aria-label="Exile to Exile home"
                    className="text-[clamp(30px,2.9vw,50px)] transition-colors duration-[120ms] hover:text-ember-300"
                >
                    <Logo />
                </Link>

                {/* desktop nav: tool links from sm up */}
                <nav
                    aria-label="Main"
                    className="ml-auto hidden items-center gap-[1.15em] self-stretch text-[clamp(18px,1.52vw,22px)] sm:flex"
                >
                    {NAV_LINKS.map(({ href, label, pages, isBeta }) => (
                        <Fragment key={href}>
                            <Link
                                href={href}
                                aria-current={isCurrent(pages) || undefined}
                                className="nav-current relative flex items-center self-stretch transition-colors duration-[120ms] hover:text-ember-300 aria-[current]:text-ember-400"
                            >
                                <span className="relative">
                                    {label}
                                    {isBeta && (
                                        <BetaBadge className="absolute -top-[3px] -right-[17px] px-[3px] pt-[2px] pb-px text-[8px]" />
                                    )}
                                </span>
                            </Link>
                            <NavDivider />
                        </Fragment>
                    ))}
                    <GitHubMenu />
                </nav>

                {/* mobile: hamburger toggle only */}
                <MenuToggle
                    open={menuOpen}
                    onClick={() => setMenuOpen((open) => !open)}
                />
            </div>

            <PewterRule className="absolute inset-x-[1.5%] bottom-0" />

            {/* mobile menu panel over the page: the tools, then the two public repos */}
            {menuOpen && (
                <nav
                    aria-label="Main"
                    className="sheet absolute inset-x-0 top-full max-h-[calc(100dvh-var(--masthead-h))] overflow-y-auto pt-2 pb-5 sm:hidden"
                >
                    {NAV_LINKS.map(({ href, label, pages, isBeta }) => (
                        <Link
                            key={href}
                            href={href}
                            aria-current={isCurrent(pages) || undefined}
                            onClick={closeMenu}
                            className="mx-(--page-gutter) flex items-center border-b border-pewter-900 py-3 text-[22px] leading-snug transition-colors duration-[120ms] hover:text-ember-300 aria-[current]:mx-0 aria-[current]:bg-linear-to-r aria-[current]:from-transparent aria-[current]:via-[#33200f]/70 aria-[current]:to-[#4a2c12]/80 aria-[current]:px-(--page-gutter) aria-[current]:text-ember-400"
                        >
                            {label}
                            {isBeta && (
                                <BetaBadge className="ml-auto px-[6px] pt-[4px] pb-[3px] text-[12px]" />
                            )}
                        </Link>
                    ))}
                    <div className="px-(--page-gutter) pt-[22px]">
                        <RuledLabel>GitHub</RuledLabel>
                    </div>
                    <div>
                        <RepositoryLinks
                            className="px-(--page-gutter)"
                            onFollow={closeMenu}
                        />
                    </div>
                </nav>
            )}
        </header>
    );
}

/** The label of a group, over a line that fades out. */
function RuledLabel({ children }: { children: React.ReactNode }) {
    return (
        <h2 className="mb-3.5 flex items-center gap-3.5 font-label text-[17px] leading-none tracking-[0.16em] whitespace-nowrap text-[#f0d9b8] lowercase">
            {children}
            <span
                aria-hidden
                className="h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent"
            />
        </h2>
    );
}

/** Footer link with a single shared hover treatment. */
function FooterLink({
    href,
    external = false,
    spa = false,
    children,
}: {
    href: string;
    external?: boolean;
    spa?: boolean;
    children: string;
}) {
    const className =
        'text-[18px] leading-tight text-[#fbe6cb] transition-colors duration-[120ms] hover:text-ember-300';

    if (external) {
        return (
            <a
                href={href}
                target="_blank"
                rel="noreferrer"
                className={className}
            >
                {/* The arrow never stands on a line of its own. */}
                {children.replace(/\S+$/, '')}
                <span className="whitespace-nowrap">
                    {children.match(/\S+$/)?.[0]}{' '}
                    <ArrowUpRight
                        size={14}
                        strokeWidth={ICON_STROKE}
                        aria-hidden="true"
                        className="inline text-mist"
                    />
                </span>
            </a>
        );
    }

    if (spa) {
        return (
            <Link href={href} className={className}>
                {children}
            </Link>
        );
    }

    return (
        <a href={href} className={className}>
            {children}
        </a>
    );
}

/** A titled footer column of links. */
function FooterColumn({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <nav aria-label={title}>
            <RuledLabel>{title}</RuledLabel>
            <ul className="flex flex-col gap-2.5">{children}</ul>
        </nav>
    );
}

function Footer({ capped }: { capped: boolean }) {
    return (
        <>
            <PewterRule
                className={`relative z-10 ${capped ? 'mx-[max(1.5%,calc((100%_-_1396px)/2))]' : 'mx-[1.5%]'}`}
            />
            <footer
                className={`relative z-10 bg-void font-body text-base leading-normal text-slate ${capped ? WIDTH_CAP : ''}`}
            >
                <div
                    className={`pt-9 pb-[30px] min-[821px]:pt-[54px] ${capped ? 'page-width' : BAR_GUTTER}`}
                >
                    <div className="grid grid-cols-2 gap-x-7 gap-y-[30px] min-[821px]:grid-cols-[1.45fr_repeat(3,1fr)] lg:gap-x-[52px]">
                        <div className="relative col-span-2 min-[821px]:col-span-1 min-[821px]:pr-5">
                            <span
                                aria-hidden
                                className="absolute inset-y-0 -right-2 hidden w-px bg-linear-to-b from-transparent via-pewter-700 to-transparent min-[821px]:block"
                            />
                            <Link
                                href="/"
                                aria-label="Exile to Exile home"
                                className="text-[34px] text-paper transition-colors duration-[120ms] hover:text-ember-300"
                            >
                                <Logo />
                            </Link>
                            <p className="mt-3 mb-6 max-w-[21em] text-[17px] text-[#d9cdbd] min-[821px]:text-[18px]">
                                A few tools I made for Path of Exile&nbsp;2 and
                                put online for anyone to use.
                            </p>
                            <PatchStatusWidget />
                        </div>

                        <FooterColumn title="Tools">
                            <li>
                                <FooterLink href="/tree" spa>
                                    Tree planner
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href={atlas.url()} spa>
                                    Atlas tree planner
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href="/build-planner" spa>
                                    Build planner
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href="/patch-webhook" spa>
                                    Patch alerts
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href="/patches.rss">
                                    Patch RSS feed
                                </FooterLink>
                            </li>
                        </FooterColumn>

                        <FooterColumn title="Project">
                            <li>
                                <FooterLink
                                    href="https://github.com/rajtik76/exile2exile"
                                    external
                                >
                                    Source on GitHub
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink
                                    href="https://github.com/rajtik76/poe2-toolkit"
                                    external
                                >
                                    poe2-toolkit on GitHub
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href={news.url()} spa>
                                    What&apos;s new
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href="/#why" spa>
                                    Why this exists
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href={contact.url()} spa>
                                    Report a bug or contact
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href="/credits" spa>
                                    Credits and licenses
                                </FooterLink>
                            </li>
                        </FooterColumn>

                        <FooterColumn title="Legal">
                            <li>
                                <FooterLink href="/privacy" spa>
                                    Privacy Policy
                                </FooterLink>
                            </li>
                            <li>
                                <FooterLink href="/terms" spa>
                                    Terms of Service
                                </FooterLink>
                            </li>
                        </FooterColumn>
                    </div>

                    <div
                        aria-hidden
                        className="mt-[46px] h-px bg-linear-to-r from-transparent via-pewter-700 to-transparent"
                    />
                    <div className="flex flex-wrap items-center justify-between gap-x-10 gap-y-3.5 pt-5 text-[15px] text-mist">
                        <a
                            href="https://rajtik.com"
                            className="inline-flex items-center gap-2.5 text-base transition-colors duration-[120ms] hover:text-ember-300"
                        >
                            Made by
                            <img
                                src={makerWordmark}
                                alt="Vladislav Rajtmajer"
                                className="h-5 w-auto"
                            />
                        </a>
                        <p className="max-w-[44em]">
                            Not affiliated with Grinding Gear Games. Path of
                            Exile&nbsp;2 and all related assets are trademarks
                            of Grinding Gear Games, used here for identification
                            only.
                        </p>
                    </div>
                </div>
            </footer>
        </>
    );
}
