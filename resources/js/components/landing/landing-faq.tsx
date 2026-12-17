export type Faq = {
    question: string;
    /** Rendered answer, may contain inline links. */
    answer_html: string;
};

/**
 * The questions come from `config('seo.faq')` as an Inertia prop rather than living
 * here, because the same array is also the source of the FAQPage JSON-LD that
 * App\Services\Seo\StructuredData renders server-side. Two copies of this copy — one in
 * TSX for the accordion and one in PHP for the structured data — would drift the first
 * time anyone reworded an answer, and Google would flag the mismatch.
 *
 * Link styling is applied by the container's `[&_a]:` selectors, so the config holds
 * plain anchors and no Tailwind classes.
 */
export function LandingFAQ({ faqs }: { faqs: Faq[] }) {
    return (
        <section id="faq" className="bg-[#fff8ec] py-20 dark:bg-[#0a0a0a]">
            <div className="mx-auto w-full max-w-3xl px-6">
                <div className="text-center">
                    <h2 className="text-3xl font-semibold tracking-tight text-balance text-[#1a1410] sm:text-4xl dark:text-white">
                        Questions, answered.
                    </h2>
                    <p className="mt-4 text-[#1a1410]/60 dark:text-white/60">
                        Still wondering about something? Email{' '}
                        <a
                            className="text-[#c97208] underline-offset-4 hover:underline dark:text-[#ffc266]"
                            href="mailto:linkerlee@neti.ro"
                        >
                            linkerlee@neti.ro
                        </a>
                        .
                    </p>
                </div>

                <div className="mt-12 divide-y divide-[#1a141015] overflow-hidden rounded-2xl border border-[#1a141015] bg-white dark:divide-white/10 dark:border-white/10 dark:bg-[#0f0f0f]">
                    {faqs.map((faq) => (
                        <details
                            key={faq.question}
                            className="group px-6 py-5 [&_summary::-webkit-details-marker]:hidden"
                        >
                            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 text-left">
                                <span className="text-sm font-medium text-[#1a1410] dark:text-white">
                                    {faq.question}
                                </span>
                                <svg
                                    className="size-4 shrink-0 text-[#1a1410]/40 transition group-open:rotate-180 dark:text-white/40"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                >
                                    <polyline points="6 9 12 15 18 9" />
                                </svg>
                            </summary>
                            <p
                                className="mt-3 text-sm leading-relaxed text-[#1a1410]/60 dark:text-white/60 [&_a]:text-[#c97208] [&_a]:underline-offset-4 hover:[&_a]:underline dark:[&_a]:text-[#ffc266]"
                                dangerouslySetInnerHTML={{
                                    __html: faq.answer_html,
                                }}
                            />
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
