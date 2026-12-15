import type { Metadata } from "next"
import Link from "next/link"
import { notFound } from "next/navigation"

import { AccentRule, ConversionBand, Eyebrow } from "@/components/editorial"
import { Container, Section } from "@/components/layout"
import { Breadcrumbs } from "@/components/navigation/breadcrumbs"
import { PortfolioPicture } from "@/components/portfolio"
import { getProducts } from "@/lib/portfolio-data"
import { pageMetadata } from "@/lib/seo"

const DESCRIPTION = "Products that Whizzonby owns, operates or is authorised to present, each with its current availability stated plainly."

export const metadata: Metadata = pageMetadata({ title: "Products", description: DESCRIPTION, path: "/products" })

export default async function ProductsPage() {
  const products = await getProducts()
  if (products.length === 0) notFound()

  return (
    <>
      <section aria-labelledby="page-title" className="border-b border-border">
        <Container className="flex max-w-4xl flex-col gap-6 py-12 md:py-16 lg:py-20">
          <Breadcrumbs items={[{ label: "Products" }]} />
          <div className="flex flex-col gap-4">
            <Eyebrow>Products</Eyebrow>
            <h1 id="page-title" className="type-h1">Technology products built around real challenges.</h1>
          </div>
          <AccentRule />
          <p className="type-lead text-muted-foreground">{DESCRIPTION}</p>
        </Container>
      </section>

      <Section aria-labelledby="products-title">
        <Container>
          <h2 id="products-title" className="sr-only">All products</h2>
          <ul className="border-t border-foreground/15">
            {products.map((p) => (
              <li key={p.slug} className="border-b border-foreground/15">
                <Link href={p.href} className="group grid gap-x-8 gap-y-3 py-8 transition-colors hover:bg-foreground/[0.03] md:grid-cols-[4rem_minmax(0,1fr)_minmax(0,1.3fr)_auto] md:items-start">
                  {p.logo ? <PortfolioPicture image={p.logo} sizes="64px" aspect="size-16" /> : <span aria-hidden className="hidden md:block" />}
                  <div className="flex flex-col gap-1.5">
                    {p.category ? <span className="type-eyebrow text-accent-ink">{p.category}</span> : null}
                    <h3 className="type-h3 group-hover:underline group-hover:decoration-violet group-hover:decoration-2 group-hover:underline-offset-6">{p.name}</h3>
                  </div>
                  <div className="flex flex-col gap-2">
                    {p.summary ? <p className="type-body text-muted-foreground">{p.summary}</p> : null}
                    {p.audience ? <p className="type-small"><span className="font-semibold">For: </span>{p.audience}</p> : null}
                  </div>
                  <div className="flex flex-col items-start gap-2 md:items-end">
                    <span className="border border-foreground/25 px-2.5 py-1 type-small font-medium"><span className="sr-only">Availability: </span>{p.availability.label}</span>
                    {p.platforms.length > 0 ? <span className="type-small text-muted-foreground">{p.platforms.map((x) => x.label).join(" · ")}</span> : null}
                  </div>
                </Link>
              </li>
            ))}
          </ul>
        </Container>
      </Section>

      <ConversionBand
        id="products-cta-title"
        title="Need something built for your organisation?"
        body="We also design and build custom software. Tell us what you need."
        primary={{ label: "Start an enquiry", href: "/contact" }}
        secondary={{ label: "See our work", href: "/our-work" }}
      />
    </>
  )
}
