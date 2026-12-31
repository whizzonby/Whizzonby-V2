import type { Metadata } from "next"
import { notFound } from "next/navigation"

import { AccentRule, Eyebrow, RuleList } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { NewsletterSignup } from "@/components/marketing/newsletter-signup"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { getArticles, getNewsletterTopics } from "@/lib/insights-data"
import { pageMetadata } from "@/lib/seo"

export const metadata: Metadata = pageMetadata({
  title: "Newsletter",
  description: "An occasional email when Whizzonby publishes new technical articles and guidance.",
  path: "/newsletter",
})

export default async function NewsletterPage() {
  // A content route: the newsletter announces articles, so it exists only once some are live.
  const [topics, { pagination }] = await Promise.all([getNewsletterTopics(), getArticles(1, 1)])
  if (pagination.total === 0) notFound()
  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16">
          <Breadcrumbs items={[{ label: "Insights", href: "/insights" }, { label: "Newsletter" }]} />
          <div className="flex flex-col gap-4"><Eyebrow>Newsletter</Eyebrow><h1 id="page-title" className="type-h1">New articles, by email.</h1></div>
          <AccentRule />
          <p className="type-lead text-muted-foreground">When we publish something new on engineering, cloud, security or data, we&apos;ll send you a short note. Choose the topics you care about, or receive everything.</p>
        </Container>
      </section>
      <Section aria-labelledby="newsletter-signup-title">
        <Container className="grid gap-12 lg:grid-cols-12">
          <div className="lg:col-span-7"><NewsletterSignup source="newsletter_page" topics={topics} /></div>
          <aside aria-labelledby="what-to-expect" className="flex flex-col gap-4 lg:col-span-4 lg:col-start-9">
            <h2 id="what-to-expect" className="type-h5">What to expect</h2>
            <RuleList items={[
              "You confirm your subscription by clicking a link we email you. Nothing is sent before that.",
              "Every email has a one-click unsubscribe link and a link to change your topics.",
              "We don't buy, rent or share mailing lists, and we don't use tracking pixels.",
              "Your address is used only for this newsletter, as described in our privacy notice.",
            ]} />
          </aside>
        </Container>
      </Section>
    </>
  )
}
