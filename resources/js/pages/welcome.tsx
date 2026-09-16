import { Head, usePage } from '@inertiajs/react';
import { LandingExtensions } from '@/components/landing/landing-extensions';
import { type Faq, LandingFAQ } from '@/components/landing/landing-faq';
import { LandingFeatures } from '@/components/landing/landing-features';
import { LandingFooter } from '@/components/landing/landing-footer';
import { LandingHero } from '@/components/landing/landing-hero';
import { LandingNav } from '@/components/landing/landing-nav';
import { LandingOpenSource } from '@/components/landing/landing-open-source';
import { LandingPreview } from '@/components/landing/landing-preview';
import { LandingPricing } from '@/components/landing/landing-pricing';
import type { User } from '@/types';

interface PageProps {
    auth?: { user: User | null };
    [key: string]: unknown;
}

export default function Welcome({
    canRegister = true,
    faqs,
}: {
    canRegister?: boolean;
    faqs: Faq[];
}) {
    const { auth } = usePage<PageProps>().props;
    const user = auth?.user ?? null;

    return (
        <>
            {/* The title, description, canonical, og: and twitter: tags are rendered
                server-side from config('seo.defaults') — see App\Services\Seo\SeoTags.
                Repeating the description here would put two of it in the DOM after
                hydration, since Inertia's head manager does not own Blade's tags. */}
            <Head>
                <link
                    rel="icon"
                    type="image/svg+xml"
                    href="/linkerlee-mark.svg"
                />
                <link rel="preconnect" href="https://fonts.bunny.net" />
                <link
                    href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700"
                    rel="stylesheet"
                />
            </Head>

            <div className="min-h-screen bg-[#fff8ec] font-sans text-[#1a1410] antialiased dark:bg-[#0a0a0a] dark:text-white">
                <LandingNav user={user} canRegister={canRegister} />
                <main>
                    <LandingHero user={user} canRegister={canRegister} />
                    <LandingExtensions />
                    <LandingFeatures />
                    <LandingPreview />
                    <LandingPricing />
                    <LandingOpenSource />
                    <LandingFAQ faqs={faqs} />
                </main>
                <LandingFooter />
            </div>
        </>
    );
}
